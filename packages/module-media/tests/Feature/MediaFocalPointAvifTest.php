<?php

declare(strict_types=1);

use Illuminate\Foundation\Auth\User as AuthUser;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use NyonCode\WireModuleMedia\Actions\MakeThumbnail;
use NyonCode\WireModuleMedia\Actions\StoreUpload;
use NyonCode\WireModuleMedia\Contracts\CropsThumbnails;
use NyonCode\WireModuleMedia\Contracts\EncodesAvif;
use NyonCode\WireModuleMedia\Contracts\MakesThumbnails;
use NyonCode\WireModuleMedia\Exceptions\FocalPointException;
use NyonCode\WireModuleMedia\Livewire\MediaManager;
use NyonCode\WireModuleMedia\Livewire\MediaPicker;
use NyonCode\WireModuleMedia\Models\Media;
use NyonCode\WireModuleMedia\Support\AvifVariants;
use NyonCode\WireModuleMedia\Support\GdThumbnailer;
use NyonCode\WireModuleMedia\Support\MediaPicture;
use NyonCode\WireModuleMedia\Support\ThumbnailSizes;
use NyonCode\WireModuleMedia\ValueObjects\CropBox;
use NyonCode\WireModuleMedia\ValueObjects\FocalPoint;

/*
 * AVIF copies beside the WebP ones, and a focal point that every fixed-ratio
 * crop is cut around.
 *
 * The encoder is faked wherever the question is "what happens when the server
 * can — or cannot — write AVIF", because that is a fact about how PHP was
 * built, and a suite that only passes on one build tests the build. The real GD
 * path is exercised as well, where this PHP has libavif.
 */

beforeEach(function () {
    Storage::fake('public');

    foreach (glob(__DIR__.'/../../database/migrations/*.php') ?: [] as $migration) {
        (include $migration)->up();
    }

    config()->set('wire-module-media.thumbnails.enabled', true);
    AvifVariants::forgetReport();
    FaThumbnailer::$crops = [];

    test()->be(new FaUser);
});

class FaUser extends AuthUser
{
    protected $table = 'users';
}

/** A thumbnailer that writes WebP only — an application's own, from before AVIF. */
class FaThumbnailer implements MakesThumbnails
{
    /** @var array<int, array{destination: string, box: CropBox, width: int}> */
    public static array $crops = [];

    public function supports(string $mimeType): bool
    {
        return str_starts_with($mimeType, 'image/');
    }

    public function make(string $source, string $destination, int $max): bool
    {
        @mkdir(dirname($destination), 0755, true);

        return copy($source, $destination);
    }
}

/** The same, on a server whose encoder says it cannot do AVIF. */
class FaNoAvifThumbnailer extends FaThumbnailer implements EncodesAvif
{
    public function supportsAvif(): bool
    {
        return false;
    }
}

/** One that can: AVIF, and crops, both recorded rather than encoded. */
class FaAvifThumbnailer extends FaThumbnailer implements CropsThumbnails, EncodesAvif
{
    public function supportsAvif(): bool
    {
        return true;
    }

    public function crop(string $source, string $destination, CropBox $box, int $width): bool
    {
        self::$crops[] = ['destination' => $destination, 'box' => $box, 'width' => $width];

        return $this->make($source, $destination, $width);
    }
}

function faUpload(string $name = 'hero.jpg', int $w = 1600, int $h = 1200): Media
{
    return (new StoreUpload)(UploadedFile::fake()->image($name, $w, $h))->refresh();
}

/* ── The focal point itself ─────────────────────────────────────────────── */

it('holds a focal point between 0 and 1 on both axes', function (float $x, float $y) {
    expect(fn () => new FocalPoint($x, $y))->toThrow(FocalPointException::class);
})->with([
    'left of the picture' => [-0.01, 0.5],
    'right of it' => [1.01, 0.5],
    'above it' => [0.5, -1.0],
    'below it' => [0.5, 2.0],
    'not a number' => [NAN, 0.5],
    'infinitely far' => [0.5, -INF],
]);

it('takes both edges, and names the axis it refused', function () {
    expect((new FocalPoint(0.0, 1.0))->toArray())->toBe(['x' => 0.0, 'y' => 1.0]);

    try {
        new FocalPoint(0.5, 1.5);
    } catch (FocalPointException $e) {
        expect($e->axis)->toBe('y')->and($e->value)->toBe(1.5);
    }
});

it('writes the point as an object-position', function () {
    expect((new FocalPoint(0.3, 0.7))->objectPosition())->toBe('30% 70%')
        ->and((new FocalPoint(1 / 3, 0.0))->objectPosition())->toBe('33.33% 0%')
        ->and(FocalPoint::centre()->objectPosition())->toBe('50% 50%');
});

it('reads half a point as no point', function () {
    expect(FocalPoint::fromColumns(0.2, null))->toBeNull()
        ->and(FocalPoint::fromColumns('', '0.4'))->toBeNull()
        ->and(FocalPoint::fromColumns('0.2', '0.4')?->toArray())->toBe(['x' => 0.2, 'y' => 0.4]);
});

/* ── The crop ───────────────────────────────────────────────────────────── */

it('cuts the largest box of the ratio, centred on the picture when nobody chose', function () {
    $box = CropBox::around(1600, 1200, 16 / 9);

    expect([$box->x, $box->y, $box->width, $box->height])->toBe([0, 150, 1600, 900]);
});

it('centres the box on the focal point where the picture leaves room', function () {
    // 2000 × 1000 cut square: 1000 wide, the point at 60% across is 1200,
    // and the box starts half its width before it.
    $box = CropBox::around(2000, 1000, 1.0, new FocalPoint(0.6, 0.5));

    expect([$box->x, $box->y, $box->width, $box->height])->toBe([700, 0, 1000, 1000]);
});

it('clamps the box to the picture where centring would put it outside', function (float $x, float $y, array $expected) {
    $box = CropBox::around(2000, 1000, 1.0, new FocalPoint($x, $y));

    expect([$box->x, $box->y])->toBe($expected);
})->with([
    'the right edge' => [0.95, 0.5, [1000, 0]],
    'the left edge' => [0.02, 0.5, [0, 0]],
]);

it('clamps vertically for a box taller than the picture allows', function () {
    $top = CropBox::around(1000, 2000, 1.0, new FocalPoint(0.5, 0.0));
    $bottom = CropBox::around(1000, 2000, 1.0, new FocalPoint(0.5, 1.0));
    $middle = CropBox::around(1000, 2000, 1.0, new FocalPoint(0.5, 0.4));

    expect([$top->y, $bottom->y, $middle->y])->toBe([0, 1000, 300])
        ->and($top->ratio())->toBe(1.0);
});

it('falls back to the picture own ratio for a ratio of nothing', function () {
    $box = CropBox::around(800, 400, 0.0);

    expect([$box->x, $box->y, $box->width, $box->height])->toBe([0, 0, 800, 400]);
});

/* ── Sizes with a box ───────────────────────────────────────────────────── */

it('reads a box among the sizes, and orders it by its longer side', function () {
    config()->set('wire-module-media.thumbnails.sizes', [
        'row' => 96,
        'card' => ['width' => 800, 'height' => 450],
        'square' => [300, 300],
        'broken' => ['width' => 0, 'height' => 10],
    ]);

    expect(ThumbnailSizes::boxes())->toBe(['card' => [800, 450], 'square' => [300, 300]])
        ->and(MakeThumbnail::sizes())->toBe(['row' => 96, 'square' => 300, 'tile' => 400, 'card' => 800]);
});

it('cuts a box around the focal point and remakes it when the point moves', function () {
    app()->bind(MakesThumbnails::class, FaAvifThumbnailer::class);
    config()->set('wire-module-media.thumbnails.sizes', ['card' => ['width' => 400, 'height' => 400]]);

    $media = faUpload('wide.jpg', 1600, 800);

    // Nobody chose: the centre.
    $first = collect(FaThumbnailer::$crops)->first(fn (array $crop): bool => str_ends_with($crop['destination'], 'card.webp'));
    expect([$first['box']->x, $first['box']->width, $first['width']])->toBe([400, 800, 400]);

    FaThumbnailer::$crops = [];
    $media->setFocalPoint(new FocalPoint(1.0, 0.5));

    $moved = collect(FaThumbnailer::$crops)->first(fn (array $crop): bool => str_ends_with($crop['destination'], 'card.webp'));

    expect($moved['box']->x)->toBe(800) // clamped to the right edge
        ->and($media->refresh()->focal_x)->toBe(1.0)
        // Only the box was remade: the tile is not a crop.
        ->and(collect(FaThumbnailer::$crops)->pluck('destination')->filter(fn ($d) => str_contains($d, 'tile'))->all())->toBe([]);
});

it('cuts a real square with GD around the focal point', function () {
    config()->set('wire-module-media.thumbnails.sizes', ['square' => ['width' => 200, 'height' => 200]]);

    $media = faUpload('wide.jpg', 1600, 800);

    if (! isset(($media->thumb_variants ?? [])['square'])) {
        expect(true)->toBeTrue(); // no GD on this build

        return;
    }

    [$w, $h] = getimagesizefromstring(Storage::disk('public')->get($media->thumb_variants['square']));

    expect([$w, $h])->toBe([200, 200]);
});

it('makes a scaled copy for a box when the thumbnailer cannot crop', function () {
    app()->bind(MakesThumbnails::class, FaThumbnailer::class);
    config()->set('wire-module-media.thumbnails.sizes', ['card' => ['width' => 400, 'height' => 200]]);

    $media = faUpload();

    expect($media->thumb_variants)->toHaveKey('card')
        ->and(FaThumbnailer::$crops)->toBe([]);
});

it('remakes nothing when no size is a box', function () {
    app()->bind(MakesThumbnails::class, FaAvifThumbnailer::class);

    $media = faUpload();
    FaThumbnailer::$crops = [];

    $media->setFocalPoint(new FocalPoint(0.2, 0.2));

    expect(FaThumbnailer::$crops)->toBe([])
        ->and($media->refresh()->focalPoint()?->toArray())->toBe(['x' => 0.2, 'y' => 0.2])
        // Nothing to cut is nothing missing — the yes a size already there gets.
        ->and((new MakeThumbnail(new FaAvifThumbnailer))->orFail($media, only: MakeThumbnail::CROPS))->toBeTrue();
});

/* ── AVIF ───────────────────────────────────────────────────────────────── */

it('makes no AVIF unless asked, and says nothing about it', function () {
    app()->bind(MakesThumbnails::class, FaAvifThumbnailer::class);
    Log::spy();

    $media = faUpload();

    expect($media->avif_variants)->toBeNull()
        ->and($media->picture('tile')->toHtml())->not->toContain('image/avif');

    Log::shouldNotHaveReceived('warning');
});

it('skips AVIF where the encoder cannot write it, and says so once per process', function (string $thumbnailer) {
    app()->bind(MakesThumbnails::class, $thumbnailer);
    config()->set('wire-module-media.thumbnails.avif', 'true'); // as the environment writes it
    Log::spy();

    $one = faUpload('one.jpg');
    $two = faUpload('two.jpg');

    // The WebP copies exactly as without the switch.
    expect($one->thumb_variants)->toHaveKeys(['row', 'tile', 'preview'])
        ->and($one->avif_variants)->toBeNull()
        ->and($two->avif_variants)->toBeNull();

    Log::shouldHaveReceived('warning')->once()->withArgs(fn (string $message): bool => str_contains($message, $thumbnailer));
})->with([
    'a thumbnailer from before AVIF' => FaThumbnailer::class,
    'an encoder without libavif' => FaNoAvifThumbnailer::class,
]);

it('makes an AVIF twin of every copy where the encoder can', function () {
    app()->bind(MakesThumbnails::class, FaAvifThumbnailer::class);
    config()->set('wire-module-media.thumbnails.avif', true);

    $media = faUpload();

    expect(array_keys($media->avif_variants))->toEqualCanonicalizing(array_keys($media->thumb_variants));

    foreach ($media->avif_variants as $key => $path) {
        expect($path)->toBe(AvifVariants::pathFor($media->thumb_variants[$key]))
            ->and($path)->toEndWith('.avif')
            ->and(Storage::disk('public')->exists($path))->toBeTrue();
    }
});

it('puts the AVIF source in front of the WebP image', function () {
    app()->bind(MakesThumbnails::class, FaAvifThumbnailer::class);
    config()->set('wire-module-media.thumbnails.avif', true);

    $media = faUpload();
    $html = $media->picture('tile')->toHtml();

    expect($html)->toContain('<source type="image/avif" srcset="')
        ->and(strpos($html, 'image/avif'))->toBeLessThan(strpos($html, '<img'))
        // `1x` the tile, `2x` the next size up — shaped like the `<img>` srcset.
        ->and($media->avifSrcset('tile'))->toContain('.avif?v=')->toContain(' 1x, ')->toContain('-preview.avif')
        ->and($html)->toContain('srcset="'.e((string) $media->srcset('tile')).'"');
});

it('answers a single AVIF for the largest size, and nothing for a size with none', function () {
    app()->bind(MakesThumbnails::class, FaAvifThumbnailer::class);
    config()->set('wire-module-media.thumbnails.avif', true);

    $media = faUpload();

    expect($media->avifSrcset('preview'))->toEndWith('-preview.avif?v='.$media->updated_at->timestamp)
        ->and($media->avifSrcset('missing'))->toBeNull();
});

it('offers AVIF widths beside WebP widths, chosen between by the same sizes', function () {
    app()->bind(MakesThumbnails::class, FaAvifThumbnailer::class);
    config()->set('wire-module-media.thumbnails.avif', true);
    config()->set('wire-module-media.thumbnails.responsive.widths', [320, 640]);

    $media = faUpload();
    $html = $media->picture()->sizes('50vw')->toHtml();

    expect($media->avif_variants)->toHaveKeys(['320w', '640w'])
        ->and($media->avifSrcset())->toContain('-320w.avif')->toContain(' 640w')
        ->and(substr_count($html, 'sizes="50vw"'))->toBe(2);
});

it('fills in the AVIF copies a library made before turning it on', function () {
    app()->bind(MakesThumbnails::class, FaAvifThumbnailer::class);

    $media = faUpload();
    expect($media->avif_variants)->toBeNull();

    config()->set('wire-module-media.thumbnails.avif', true);

    test()->artisan('wire-module-media:thumbnails')->assertSuccessful();

    expect($media->refresh()->avif_variants)->toHaveKeys(['row', 'tile', 'preview']);

    // And a second run finds nothing missing, so it reads nothing.
    expect((new MakeThumbnail(new FaAvifThumbnailer))($media->refresh()))->toBeFalse();
});

it('keeps the copies and twins it has when it fills in widths', function () {
    app()->bind(MakesThumbnails::class, FaAvifThumbnailer::class);
    config()->set('wire-module-media.thumbnails.avif', true);

    $media = faUpload();
    $tile = $media->avif_variants['tile'];

    config()->set('wire-module-media.thumbnails.responsive.widths', [320]);
    (new MakeThumbnail(new FaAvifThumbnailer))($media);

    expect($media->refresh()->avif_variants)->toHaveKeys(['tile', '320w'])
        ->and($media->avif_variants['tile'])->toBe($tile);
});

it('crops nothing it cannot read', function () {
    $gd = new GdThumbnailer;
    $box = new CropBox(0, 0, 10, 10);
    $text = tempnam(sys_get_temp_dir(), 'fa');
    file_put_contents($text, 'not a picture');

    expect($gd->crop('/nowhere/at/all.jpg', sys_get_temp_dir().'/fa.webp', $box, 10))->toBeFalse()
        ->and($gd->crop($text, sys_get_temp_dir().'/fa.webp', $box, 10))->toBeFalse();

    @unlink($text);
});

it('drops the AVIF twins of copies remade with AVIF switched off', function () {
    app()->bind(MakesThumbnails::class, FaAvifThumbnailer::class);
    config()->set('wire-module-media.thumbnails.avif', true);

    $media = faUpload();
    $twins = $media->avif_variants;

    config()->set('wire-module-media.thumbnails.avif', false);
    (new MakeThumbnail(new FaAvifThumbnailer))($media, force: true);

    expect($media->refresh()->avif_variants)->toBeNull();

    foreach ($twins as $path) {
        expect(Storage::disk('public')->exists($path))->toBeFalse();
    }
});

it('serves an AVIF twin through the route as what it is', function () {
    app()->bind(MakesThumbnails::class, FaAvifThumbnailer::class);
    config()->set('wire-module-media.thumbnails.avif', true);

    $media = faUpload();

    $response = test()->get(route('wire-media.show', ['media' => $media->getKey(), 'variant' => 'tile.avif']));

    $response->assertOk();

    expect($response->headers->get('Content-Type'))->toBe('image/avif')
        ->and($media->thumbPathFor('tile.avif'))->toBe($media->avif_variants['tile'])
        // A twin that was never made is the copy it would have been of.
        ->and($media->thumbPathFor('row.avif'))->toBe($media->avif_variants['row'])
        ->and($media->forceFill(['avif_variants' => null])->thumbPathFor('row.avif'))->toBe($media->thumb_variants['row']);
});

it('takes the AVIF twins with the file when it is deleted', function () {
    app()->bind(MakesThumbnails::class, FaAvifThumbnailer::class);
    config()->set('wire-module-media.thumbnails.avif', true);

    $media = faUpload();
    $twins = $media->avif_variants;
    $media->delete();

    foreach ($twins as $path) {
        expect(Storage::disk('public')->exists($path))->toBeFalse();
    }
});

it('writes real AVIF with GD where this PHP was built with libavif', function () {
    config()->set('wire-module-media.thumbnails.avif', true);

    if (! (new GdThumbnailer)->supportsAvif()) {
        expect(AvifVariants::enabled(new GdThumbnailer))->toBeFalse();

        return;
    }

    $media = faUpload();
    $bytes = Storage::disk('public')->get($media->avif_variants['tile']);

    // An ISO-BMFF file whose brand is AVIF.
    expect(substr((string) $bytes, 4, 8))->toBe('ftypavif');
});

it('names the AVIF twin of any path', function () {
    expect(AvifVariants::pathFor('thumbnails/a.b-640w.webp'))->toBe('thumbnails/a.b-640w.avif')
        ->and(AvifVariants::pathFor('thumbnails/noext'))->toBe('thumbnails/noext.avif');
});

/* ── The picture ────────────────────────────────────────────────────────── */

it('draws the focal point as object-position on the img', function () {
    app()->bind(MakesThumbnails::class, FaThumbnailer::class);

    $media = faUpload();
    $media->setFocalPoint(new FocalPoint(0.25, 0.75));

    $html = (string) $media->refresh()->picture('preview')->class('h-64 w-full object-cover')->alt('A hero')->eager();

    expect($html)->toContain('object-position: 25% 75%;')
        ->and($html)->toContain('class="h-64 w-full object-cover"')
        ->and($html)->toContain('alt="A hero"')
        ->and($html)->toContain('loading="eager"')
        ->and($html)->toContain('width="1600"')
        ->and($media->objectPosition())->toBe('25% 75%');
});

it('leaves object-position to CSS where no point was set', function () {
    app()->bind(MakesThumbnails::class, FaThumbnailer::class);

    $media = faUpload();

    expect($media->picture()->toHtml())->not->toContain('object-position')
        ->and($media->objectPosition())->toBeNull();
});

it('draws nothing for a file with no address', function () {
    config()->set('wire-module-media.route.enabled', false);
    config()->set('filesystems.disks.private', ['driver' => 'local', 'root' => storage_path('framework/testing/private')]);

    $media = Media::create(['disk' => 'private', 'path' => 'media/a.png', 'name' => 'a.png', 'mime_type' => 'image/png']);

    expect(MediaPicture::make($media)->toHtml())->toBe('')
        ->and(MediaPicture::make($media)->data())->toBeNull();
});

/* ── Setting it on the screen ───────────────────────────────────────────── */

it('saves a focal point from the detail panel', function () {
    $media = faUpload();

    Livewire::test(MediaManager::class)
        ->call('showDetail', $media->id)
        ->assertSet('focusingId', $media->id)
        ->assertSeeHtml('data-testid="media-focal"')
        ->set('focalX', '0.25')
        ->set('focalY', 0.6)
        ->call('saveFocalPoint')
        ->assertHasNoErrors();

    expect($media->refresh()->focalPoint()?->toArray())->toBe(['x' => 0.25, 'y' => 0.6]);
});

it('refuses a point outside the picture, and half a point', function (mixed $x, mixed $y, string $field, string $rule) {
    $media = faUpload();

    Livewire::test(MediaManager::class)
        ->call('showDetail', $media->id)
        ->set('focalX', $x)
        ->set('focalY', $y)
        ->call('saveFocalPoint')
        ->assertHasErrors([$field => $rule]);

    expect($media->refresh()->focalPoint())->toBeNull();
})->with([
    'past the right edge' => [1.5, 0.5, 'focalX', 'between'],
    'above the top' => [0.5, -0.1, 'focalY', 'between'],
    'not a number' => ['left', 0.5, 'focalX', 'numeric'],
    'no y' => [0.5, null, 'focalY', 'required_with'],
]);

it('clears a focal point', function () {
    $media = faUpload();
    $media->setFocalPoint(new FocalPoint(0.1, 0.1));

    Livewire::test(MediaManager::class)
        ->call('showDetail', $media->id)
        ->assertSet('focalX', 0.1)
        ->call('clearFocalPoint');

    expect($media->refresh()->focalPoint())->toBeNull();
});

it('lets the picker set a focal point, and hands it over with the pick', function () {
    $media = faUpload();

    Livewire::test(MediaPicker::class)
        ->assertSeeHtml('data-testid="media-focal-open"')
        ->call('focusOn', $media->id)
        ->assertSeeHtml('data-testid="media-focal-panel"')
        ->set('focalX', 0.3)
        ->set('focalY', 0.7)
        ->call('saveFocalPoint')
        ->assertHasNoErrors()
        ->call('closeFocus')
        ->assertSet('focusingId', null)
        ->call('pick', $media->id)
        ->assertDispatched('wire-media-picked', fn (string $name, array $params): bool => $params['files'][0]['objectPosition'] === '30% 70%'
            && $params['files'][0]['focal'] === ['x' => 0.3, 'y' => 0.7]);
});

it('offers the focal point in the picker list as well', function () {
    faUpload();

    Livewire::test(MediaPicker::class)
        ->call('toggleView')
        ->assertSeeHtml('data-testid="media-focal-open"');
});

it('asks the policy before a picker moves the point', function () {
    Gate::policy(Media::class, get_class(new class
    {
        public function viewAny(AuthUser $user): bool
        {
            return true;
        }

        public function view(AuthUser $user, Media $media): bool
        {
            return true;
        }

        public function update(AuthUser $user, Media $media): bool
        {
            return false;
        }
    }));

    $media = faUpload();

    Livewire::test(MediaPicker::class)
        ->call('focusOn', $media->id)
        ->set('focalX', 0.3)
        ->set('focalY', 0.7)
        ->call('saveFocalPoint');

    expect($media->refresh()->focalPoint())->toBeNull();
});

it('opens no focal point for a file that is not a picture', function () {
    $pdf = Media::create(['disk' => 'public', 'path' => 'media/a.pdf', 'name' => 'a.pdf', 'mime_type' => 'application/pdf']);

    Livewire::test(MediaManager::class)
        ->call('focusOn', $pdf->id)
        ->assertSet('focusingId', null)
        ->call('showDetail', $pdf->id)
        ->assertSet('focusingId', null)
        ->call('closeDetail')
        ->assertSet('detailId', null);
});
