<?php

declare(strict_types=1);

use Illuminate\Filesystem\FilesystemAdapter as LaravelDisk;
use Illuminate\Foundation\Auth\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use League\Flysystem\Config;
use League\Flysystem\FileAttributes;
use League\Flysystem\Filesystem;
use League\Flysystem\FilesystemAdapter;
use League\Flysystem\Local\LocalFilesystemAdapter;
use League\Flysystem\UnableToReadFile;
use League\Flysystem\UnableToRetrieveMetadata;
use League\Flysystem\UnableToWriteFile;
use Livewire\Livewire;
use NyonCode\WireModuleMedia\Actions\MakeThumbnail;
use NyonCode\WireModuleMedia\Actions\ReplaceOriginal;
use NyonCode\WireModuleMedia\Actions\StoreUpload;
use NyonCode\WireModuleMedia\Exceptions\MediaException;
use NyonCode\WireModuleMedia\Jobs\GenerateThumbnail;
use NyonCode\WireModuleMedia\Models\Media;
use NyonCode\WireModuleMedia\Pages\ViewMedia;
use NyonCode\WireModuleMedia\Support\DiskFiles;
use NyonCode\WireModuleMedia\Support\ResponsiveWidths;

/*
 * Responsive images, on any disk.
 *
 * Two things the library could not do: offer a page a `srcset` in widths
 * (`… 640w, … 1280w`) with a `sizes` to choose by, and make a single scaled
 * copy of a file that lives on S3. The disk here is an `s3` disk whose adapter
 * keeps no local files at all — `path()` throws — so every read and every write
 * that passes is one that went through the disk's own streams.
 */

/** The bucket: a local directory underneath, never reachable by path. */
class RiBucket implements FilesystemAdapter
{
    /** @var array<string, array<string, mixed>> What each write was told — content type, visibility. */
    public static array $writes = [];

    public static bool $refuseWrites = false;

    public static bool $refuseReads = false;

    public static bool $noVisibility = false;

    public function __construct(private readonly LocalFilesystemAdapter $local) {}

    public function fileExists(string $path): bool
    {
        return $this->local->fileExists($path);
    }

    public function directoryExists(string $path): bool
    {
        return $this->local->directoryExists($path);
    }

    public function write(string $path, string $contents, Config $config): void
    {
        $this->record($path, $config);
        $this->local->write($path, $contents, $config);
    }

    public function writeStream(string $path, $contents, Config $config): void
    {
        $this->record($path, $config);
        $this->local->writeStream($path, $contents, $config);
    }

    public function read(string $path): string
    {
        return $this->local->read($path);
    }

    public function readStream(string $path)
    {
        if (self::$refuseReads) {
            throw UnableToReadFile::fromLocation($path, 'the bucket timed out');
        }

        return $this->local->readStream($path);
    }

    public function delete(string $path): void
    {
        $this->local->delete($path);
    }

    public function deleteDirectory(string $path): void
    {
        $this->local->deleteDirectory($path);
    }

    public function createDirectory(string $path, Config $config): void
    {
        $this->local->createDirectory($path, $config);
    }

    public function setVisibility(string $path, string $visibility): void
    {
        $this->local->setVisibility($path, $visibility);
    }

    public function visibility(string $path): FileAttributes
    {
        if (self::$noVisibility) {
            throw UnableToRetrieveMetadata::visibility($path, 'ACLs are disabled on this bucket');
        }

        return $this->local->visibility($path);
    }

    public function mimeType(string $path): FileAttributes
    {
        return $this->local->mimeType($path);
    }

    public function lastModified(string $path): FileAttributes
    {
        return $this->local->lastModified($path);
    }

    public function fileSize(string $path): FileAttributes
    {
        return $this->local->fileSize($path);
    }

    public function listContents(string $path, bool $deep): iterable
    {
        return $this->local->listContents($path, $deep);
    }

    public function move(string $source, string $destination, Config $config): void
    {
        $this->local->move($source, $destination, $config);
    }

    public function copy(string $source, string $destination, Config $config): void
    {
        $this->local->copy($source, $destination, $config);
    }

    private function record(string $path, Config $config): void
    {
        if (self::$refuseWrites && str_starts_with($path, 'thumbnails/')) {
            throw UnableToWriteFile::atLocation($path, 'the bucket refused');
        }

        self::$writes[$path] = ['mimetype' => $config->get('mimetype'), 'ContentType' => $config->get('ContentType'), 'visibility' => $config->get('visibility')];
    }
}

/** The same bucket, able to sign an address the way S3 does. */
class RiSigningBucket extends RiBucket
{
    /** @param  array<string, mixed>  $options */
    public function getTemporaryUrl(string $path, DateTimeInterface $expiration, array $options = []): string
    {
        return 'https://bucket.test/'.$path.'?expires='.$expiration->getTimestamp().'&'.http_build_query($options);
    }
}

/** What S3 looks like to Laravel: a disk whose paths are keys, not files. */
class RiPathlessDisk extends LaravelDisk
{
    public function path($path)
    {
        throw new LogicException("path() was asked of a disk with no local files: {$path}");
    }
}

class RiUser extends User
{
    protected $table = 'users';
}

function riMedia(int $width = 1000, int $height = 600, string $name = 'hero.jpg'): Media
{
    $media = app(StoreUpload::class)(UploadedFile::fake()->image($name, $width, $height));

    expect($media)->toBeInstanceOf(Media::class);

    return $media->refresh();
}

/** @return array{0: int, 1: int} */
function riPixels(string $path): array
{
    $size = getimagesizefromstring((string) Storage::disk('s3')->get($path));

    return [$size[0], $size[1]];
}

beforeEach(function () {
    foreach (glob(__DIR__.'/../../database/migrations/*.php') ?: [] as $migration) {
        (include $migration)->up();
    }

    RiBucket::$writes = [];
    RiBucket::$refuseWrites = false;
    RiBucket::$refuseReads = false;
    RiBucket::$noVisibility = false;

    $this->bucket = sys_get_temp_dir().'/wire-media-bucket-'.bin2hex(random_bytes(4));

    Storage::extend('s3', static function ($app, array $config): LaravelDisk {
        $adapter = ($config['sign'] ?? false)
            ? new RiSigningBucket(new LocalFilesystemAdapter($config['root']))
            : new RiBucket(new LocalFilesystemAdapter($config['root']));

        return new RiPathlessDisk(new Filesystem($adapter, $config), $adapter, $config);
    });

    config()->set('filesystems.disks.s3', ['driver' => 's3', 'root' => $this->bucket]);
    Storage::forgetDisk('s3');

    config()->set('wire-module-media.disk', 's3');
    config()->set('wire-module-media.thumbnails.enabled', true);
    config()->set('wire-module-media.thumbnails.responsive.widths', [320, 640, 1280, 1920]);

    $this->be(new RiUser);
});

afterEach(function () {
    Storage::disk('s3')->deleteDirectory('');
    @rmdir($this->bucket);
});

/* ── Making the copies on a disk with no local files ─────────────────────── */

it('makes the named sizes and the widths of an upload to S3, without one local path', function () {
    $media = riMedia();

    expect($media->thumb_path)->not->toBeNull()
        ->and(array_keys($media->thumb_variants))->toBe(['row', 'tile', 'preview'])
        ->and(array_keys($media->responsive_variants))->toBe([320, 640, 1000])
        // Read from the upload's own temporary file, so a bucket still gets
        // duplicate detection and a layout that does not reflow.
        ->and($media->checksum)->not->toBeNull()
        ->and([$media->width, $media->height])->toBe([1000, 600])
        ->and($media->placeholder)->toStartWith('#');

    foreach ([...$media->thumb_variants, ...$media->responsive_variants] as $path) {
        expect(Storage::disk('s3')->exists($path))->toBeTrue()
            // A bucket guesses a content type from nothing; it is told.
            ->and(RiBucket::$writes[$path]['mimetype'])->toBe('image/webp')
            ->and(RiBucket::$writes[$path]['ContentType'])->toBe('image/webp')
            // As private as the original.
            ->and(RiBucket::$writes[$path]['visibility'])->toBe(Storage::disk('s3')->getVisibility((string) $media->path));
    }
});

it('never enlarges: a width the picture does not have is capped to its own', function () {
    $media = riMedia(1000, 600);

    // 1280 and 1920 were asked for; the picture is 1000 wide, so its widest
    // copy is 1000 — every pixel there is, and none invented.
    expect(riPixels($media->responsive_variants[1000]))->toBe([1000, 600])
        ->and(riPixels($media->responsive_variants[640]))->toBe([640, 384])
        ->and(ResponsiveWidths::capped([320, 640, 1280, 1920], 1000))->toBe([320, 640, 1000])
        ->and(ResponsiveWidths::capped([320], 0))->toBe([]);
});

it('measures a portrait picture by its width, not its longest edge', function () {
    $media = riMedia(600, 900);

    // A `640w` candidate that is 427 pixels wide would be a lie the browser
    // believes; the descriptor is the copy's real width.
    expect(array_keys($media->responsive_variants))->toBe([320, 600])
        ->and(riPixels($media->responsive_variants[320]))->toBe([320, 480]);
});

it('takes the visibility from config, or the disk default where the bucket keeps none', function () {
    RiBucket::$noVisibility = true;

    $media = riMedia();

    expect(RiBucket::$writes[$media->thumb_path]['visibility'])->toBeNull();

    config()->set('wire-module-media.thumbnails.visibility', 'public');

    app(MakeThumbnail::class)($media, force: true);

    expect(RiBucket::$writes[$media->fresh()->thumb_path]['visibility'])->toBe('public');
});

it('fills in the width and height of a file stored before they were read through the stream', function () {
    $media = riMedia();
    $media->update(['width' => null, 'height' => null, 'responsive_variants' => null]);

    // Missing widths are a reason to look, even with a tile already there.
    expect(app(MakeThumbnail::class)($media->fresh()))->toBeTrue()
        ->and([$media->fresh()->width, $media->fresh()->height])->toBe([1000, 600]);
});

it('hashes a file the create page stored on S3 by reading it through the stream', function () {
    Storage::disk('s3')->put('media/stored.jpg', (string) UploadedFile::fake()->image('x.jpg', 50, 40)->getContent());

    $media = app(StoreUpload::class)->record('s3', 'media/stored.jpg', 'stored.jpg');

    expect($media->checksum)->toBe(hash('sha256', (string) Storage::disk('s3')->get('media/stored.jpg')))
        ->and([$media->width, $media->height])->toBe([50, 40]);
});

it('stores a file whose bytes the bucket will not hand back, without its facts', function () {
    Storage::disk('s3')->put('media/stored.jpg', 'bytes');
    RiBucket::$refuseReads = true;

    $media = app(StoreUpload::class)->record('s3', 'media/stored.jpg', 'stored.jpg');

    expect($media->exists)->toBeTrue()
        ->and($media->checksum)->toBeNull()
        ->and($media->thumb_path)->toBeNull();
});

it('replaces an original on S3 and remakes its copies from the new bytes', function () {
    $media = riMedia(1000, 600);

    expect(app(ReplaceOriginal::class)($media, UploadedFile::fake()->image('new.jpg', 500, 500)))->toBeTrue();

    $media->refresh();

    expect([$media->width, $media->height])->toBe([500, 500])
        ->and(riPixels($media->thumb_variants['tile']))->toBe([400, 400]);
});

it('takes every width with the file when it is deleted', function () {
    $media = riMedia();
    $widths = $media->responsive_variants;

    $media->delete();

    foreach ($widths as $path) {
        expect(Storage::disk('s3')->exists($path))->toBeFalse();
    }
});

/* ── A disk that fails ───────────────────────────────────────────────────── */

it('answers false and leaves the row alone when the bucket refuses a copy', function () {
    RiBucket::$refuseWrites = true;

    $media = riMedia();

    expect($media->thumb_path)->toBeNull()
        ->and($media->responsive_variants)->toBeNull()
        // The upload itself went through: a thumbnail is a convenience.
        ->and(Storage::disk('s3')->exists((string) $media->path))->toBeTrue();

    // Through orFail the same failure is an exception — "try again", not
    // "this file cannot have one".
    expect(fn () => app(MakeThumbnail::class)->orFail($media))->toThrow(MediaException::class);
});

it('says so when the bucket will not hand the original over', function () {
    $media = riMedia();
    RiBucket::$refuseReads = true;

    expect(fn () => app(MakeThumbnail::class)->orFail($media, force: true))->toThrow(MediaException::class, 'could not be read');
});

it('gives up on a copy it cannot open, rather than writing nothing', function () {
    expect(fn () => (new DiskFiles)->put(Storage::disk('s3'), 'thumbnails/x.webp', '/no/such/file', 'image/webp', null))
        ->toThrow(MediaException::class, 'could not be written');
});

it('retries a failing disk on a worker, and gives up quietly inline', function () {
    $media = riMedia();
    RiBucket::$refuseReads = true;

    $job = (new GenerateThumbnail($media, force: true))->withFakeQueueInteractions();
    $job->handle(app(MakeThumbnail::class));
    $job->assertReleased(30);

    // Out of attempts — or `sync`, where there is no worker to release to —
    // it is reported and the row stays as it was.
    $last = (new GenerateThumbnail($media, force: true))->withFakeQueueInteractions();
    $last->tries = 1;
    $last->handle(app(MakeThumbnail::class));
    $last->assertNotReleased();

    $inline = new GenerateThumbnail($media, force: true);
    $inline->handle(app(MakeThumbnail::class));

    expect($media->fresh()->thumb_path)->toBe($media->thumb_path);
});

/* ── The regenerate command ──────────────────────────────────────────────── */

it('fills in the widths for files made before they were configured, and only those', function () {
    config()->set('wire-module-media.thumbnails.responsive.widths', []);

    $media = riMedia();

    expect($media->responsive_variants)->toBeNull();

    config()->set('wire-module-media.thumbnails.responsive.widths', [320, 640]);
    RiBucket::$writes = [];

    $this->artisan('wire-module-media:thumbnails', ['--widths' => true])->assertSuccessful();

    expect(array_keys($media->fresh()->responsive_variants))->toBe([320, 640])
        // The named sizes were not touched.
        ->and(array_keys(RiBucket::$writes))->each->toEndWith('w.webp');

    // Again: nothing is missing, so nothing is written — safe to re-run.
    RiBucket::$writes = [];

    $this->artisan('wire-module-media:thumbnails', ['--widths' => true])
        ->expectsOutputToContain('Made 1 thumbnail(s) out of 1 file(s)')
        ->assertSuccessful();

    expect(RiBucket::$writes)->toBe([]);
});

it('adds a width to the list without remaking the widths already there', function () {
    config()->set('wire-module-media.thumbnails.responsive.widths', [320]);
    $media = riMedia();
    config()->set('wire-module-media.thumbnails.responsive.widths', [320, 640]);
    RiBucket::$writes = [];

    $this->artisan('wire-module-media:thumbnails', ['--widths' => true])->assertSuccessful();

    expect(array_keys($media->fresh()->responsive_variants))->toBe([320, 640])
        ->and(array_keys(RiBucket::$writes))->toBe([MakeThumbnail::pathForWidth($media, 640)]);
});

it('picks up the missing widths on a plain run, too', function () {
    config()->set('wire-module-media.thumbnails.responsive.widths', []);
    $media = riMedia();
    config()->set('wire-module-media.thumbnails.responsive.widths', [320]);

    $this->artisan('wire-module-media:thumbnails')->assertSuccessful();

    expect(array_keys($media->fresh()->responsive_variants))->toBe([320]);
});

it('removes the widths nobody asks for any more when regenerating', function () {
    $media = riMedia();
    $old = $media->responsive_variants[1000];

    config()->set('wire-module-media.thumbnails.responsive.widths', [480]);

    $this->artisan('wire-module-media:thumbnails', ['--force' => true])->assertSuccessful();

    expect(array_keys($media->fresh()->responsive_variants))->toBe([480])
        ->and(Storage::disk('s3')->exists($old))->toBeFalse();
});

it('clears the widths when none are configured any more', function () {
    $media = riMedia();
    $old = $media->responsive_variants[320];

    config()->set('wire-module-media.thumbnails.responsive.widths', []);

    $this->artisan('wire-module-media:thumbnails', ['--force' => true])->assertSuccessful();

    expect($media->fresh()->responsive_variants)->toBeNull()
        ->and(Storage::disk('s3')->exists($old))->toBeFalse();
});

it('refuses --widths when none are configured', function () {
    config()->set('wire-module-media.thumbnails.responsive.widths', []);

    $this->artisan('wire-module-media:thumbnails', ['--widths' => true])
        ->expectsOutputToContain('No widths are configured')
        ->assertFailed();
});

it('fails, and finishes on the next run, when the disk fails part-way', function () {
    config()->set('wire-module-media.thumbnails.responsive.widths', []);
    $media = riMedia();
    config()->set('wire-module-media.thumbnails.responsive.widths', [320]);

    RiBucket::$refuseWrites = true;

    $this->artisan('wire-module-media:thumbnails', ['--widths' => true])
        ->expectsOutputToContain('Run the command again')
        ->assertFailed();

    expect($media->fresh()->responsive_variants)->toBeNull();

    RiBucket::$refuseWrites = false;

    $this->artisan('wire-module-media:thumbnails', ['--widths' => true])->assertSuccessful();

    expect(array_keys($media->fresh()->responsive_variants))->toBe([320]);
});

it('queues every file with --queue instead of resizing here', function () {
    $media = riMedia();

    Queue::fake();
    config()->set('wire-module-media.thumbnails.queue', 'media');

    $this->artisan('wire-module-media:thumbnails', ['--widths' => true, '--queue' => true])
        ->expectsOutputToContain('Queued 1 file(s)')
        ->assertSuccessful();

    Queue::assertPushedOn('media', GenerateThumbnail::class, fn (GenerateThumbnail $job): bool => $job->media->is($media) && $job->only === MakeThumbnail::WIDTHS);
});

/* ── The srcset ──────────────────────────────────────────────────────────── */

it('offers the widths in w descriptors, each through the route on a private disk', function () {
    $media = riMedia();
    $srcset = (string) $media->widthSrcset();

    expect($srcset)->toContain('variant=320w')
        ->and($srcset)->toMatch('/variant=320w[^ ]* 320w, .*variant=640w[^ ]* 640w, .*variant=1000w[^ ]* 1000w$/')
        ->not->toContain('1280w');

    // And each address serves that copy.
    preg_match('/(\S+variant=640w\S*) 640w/', $srcset, $match);
    $response = $this->get($match[1]);

    $response->assertOk();

    expect(getimagesizefromstring($response->streamedContent())[0])->toBe(640)
        ->and($response->headers->get('Content-Type'))->toBe('image/webp');
});

it('offers one size its own list of widths', function () {
    config()->set('wire-module-media.thumbnails.responsive.conversions', ['preview' => [640]]);

    $media = riMedia();

    expect($media->widthSrcset('preview'))->toEndWith(' 640w')->not->toContain('320w')
        // Every list is made, so the global one is still there.
        ->and($media->widthSrcset())->toContain(' 320w');
});

it('reads a list of widths the way the environment writes it', function () {
    config()->set('wire-module-media.thumbnails.responsive.widths', '640, 320,320,nonsense');

    expect(ResponsiveWidths::all())->toBe([320, 640]);

    config()->set('wire-module-media.thumbnails.responsive.widths', null);

    expect(ResponsiveWidths::all())->toBe([]);
});

it('offers nothing in widths until some are made, leaving the 1x/2x srcset as it was', function () {
    config()->set('wire-module-media.thumbnails.responsive.widths', []);

    $media = riMedia();

    expect($media->widthSrcset())->toBeNull()
        ->and($media->srcset('row'))->toContain(' 1x, ');
});

it('uses a published disk-s own addresses for the widths', function () {
    config()->set('filesystems.disks.public-bucket', ['driver' => 'local', 'root' => $this->bucket.'-public', 'url' => 'https://cdn.test']);
    config()->set('wire-module-media.disk', 'public-bucket');

    $media = riMedia();

    expect($media->widthSrcset())->toContain('https://cdn.test/thumbnails/')
        ->and($media->widthSrcset())->toContain('-640w.webp?v=');

    Storage::disk('public-bucket')->deleteDirectory('');
});

it('draws the widths on the file-s page with the size it is drawn at', function () {
    $media = riMedia();

    $html = Livewire::test(ViewMedia::class, ['record' => $media->id])->html();

    expect($html)->toContain('srcset="')
        ->and($html)->toContain(' 640w')
        ->and($html)->toContain('sizes="240px"');
});

/* ── Addresses of private files ──────────────────────────────────────────── */

it('hands out a signed address where the disk can sign one and it is switched on', function () {
    config()->set('filesystems.disks.s3.sign', true);
    Storage::forgetDisk('s3');

    $media = riMedia();

    expect($media->url())->toContain('wire-media');

    config()->set('wire-module-media.urls.temporary', true);
    config()->set('wire-module-media.urls.expiry', 10);

    $this->travelTo(now()->setTimestamp(intdiv(now()->getTimestamp(), 600) * 600 + 5));
    $first = $media->url();

    expect($first)->toStartWith('https://bucket.test/media/')
        // The bucket answers with the browser's cache instructions.
        ->and($first)->toContain('ResponseCacheControl='.urlencode('private, max-age=600'))
        ->and($media->widthSrcset())->toContain('https://bucket.test/thumbnails/');

    // The same address within the window, so a browser can cache the picture.
    $this->travel(4)->minutes();

    expect($media->url())->toBe($first);

    $this->travel(10)->minutes();

    expect($media->url())->not->toBe($first);
});

it('falls back to the route where the disk cannot sign, or the policy refuses', function () {
    config()->set('wire-module-media.urls.temporary', true);

    $media = riMedia();

    expect($media->url())->toContain('wire-media');

    config()->set('filesystems.disks.s3.sign', true);
    Storage::forgetDisk('s3');

    Gate::policy(Media::class, RiDenyingPolicy::class);

    expect($media->url())->toContain('wire-media')->not->toContain('bucket.test');
});

class RiDenyingPolicy
{
    public function view(): bool
    {
        return false;
    }
}

/* ── Caching the route ───────────────────────────────────────────────────── */

it('lets a browser keep a versioned address for good, and revalidates the rest', function () {
    $media = riMedia();
    $url = (string) $media->previewUrl('tile');

    $fresh = $this->get($url);

    $fresh->assertOk();

    expect($fresh->headers->get('Cache-Control'))->toContain('immutable')
        ->and($fresh->headers->get('ETag'))->not->toBeNull()
        ->and($fresh->headers->get('Last-Modified'))->not->toBeNull();

    // Without the version, an hour, as it always was.
    $unversioned = $this->get(route('wire-media.show', ['media' => $media->id]));

    expect($unversioned->headers->get('Cache-Control'))->toBe('max-age=3600, private');

    // A browser holding the copy is told so, and nothing is read from the disk.
    RiBucket::$refuseReads = true;

    $again = $this->get($url, ['If-None-Match' => $fresh->headers->get('ETag')]);

    $again->assertStatus(304);

    expect($again->headers->get('Cache-Control'))->toContain('immutable');
});
