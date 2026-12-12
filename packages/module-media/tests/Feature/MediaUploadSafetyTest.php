<?php

declare(strict_types=1);

use Illuminate\Foundation\Auth\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use NyonCode\WireModuleMedia\Actions\StoreUpload;
use NyonCode\WireModuleMedia\Models\Media;
use NyonCode\WireModuleMedia\Pages\CreateMedia;

/*
 * What the library will not keep, and what it will not hand back.
 *
 * The default disk is `public`: a stored file is served by the web server,
 * from the application's own origin, with whatever type its extension says. An
 * HTML page or an SVG with a script in it is therefore not a file but a page of
 * the application, run with the session of whoever opens its URL. So a type a
 * browser runs is refused on the way in, unless the application says otherwise.
 */

beforeEach(function () {
    Storage::fake('public');

    foreach (glob(__DIR__.'/../../database/migrations/*.php') ?: [] as $migration) {
        (include $migration)->up();
    }
});

function msRefusal(UploadedFile $upload): ?string
{
    try {
        (new StoreUpload)($upload);
    } catch (ValidationException $e) {
        return (string) collect($e->errors())->flatten()->first();
    }

    return null;
}

it('refuses a file a browser would run', function (string $name, string $content) {
    expect(msRefusal(UploadedFile::fake()->createWithContent($name, $content)))->not->toBeNull()
        ->and(Media::count())->toBe(0)
        ->and(Storage::disk('public')->allFiles())->toBe([]);
})->with([
    'html' => ['page.html', '<html><script>alert(1)</script></html>'],
    'svg' => ['logo.svg', '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>'],
    'xhtml' => ['page.xhtml', '<html xmlns="http://www.w3.org/1999/xhtml"><script>alert(1)</script></html>'],
    'javascript' => ['app.js', 'alert(1)'],
    // The name is a claim; the bytes are what the disk stores it as.
    'html named as a picture' => ['photo.png', '<!DOCTYPE html><html><body><script>alert(1)</script></body></html>'],
]);

it('keeps taking the files a library is for', function () {
    $media = (new StoreUpload)(UploadedFile::fake()->image('photo.png', 8, 8));

    expect($media)->not->toBeNull()
        ->and((new StoreUpload)(UploadedFile::fake()->create('contract.pdf', 4, 'application/pdf')))->not->toBeNull();
});

it('takes a refused type once the application loosens the list', function () {
    config()->set('wire-module-media.refuses', []);

    expect((new StoreUpload)(UploadedFile::fake()->createWithContent('logo.svg', '<svg xmlns="http://www.w3.org/2000/svg"/>')))
        ->not->toBeNull();
});

it('refuses a refused type the create page already stored, and removes it', function () {
    Storage::disk('public')->put('media/page.html', '<html><script>alert(1)</script></html>');

    // Removed only when the caller says it stored the file itself: a path that
    // arrived as data is refused and left alone, whatever it names.
    expect(fn () => (new StoreUpload)->record('public', 'media/page.html', 'page.html'))->toThrow(ValidationException::class)
        ->and(Storage::disk('public')->exists('media/page.html'))->toBeTrue()
        ->and(fn () => (new StoreUpload)->record('public', 'media/page.html', 'page.html', owned: true))->toThrow(ValidationException::class)
        ->and(Storage::disk('public')->exists('media/page.html'))->toBeFalse()
        ->and(Media::count())->toBe(0);
});

it('removes the stored file when the row cannot be written', function () {
    Media::creating(fn () => throw new RuntimeException('database went away'));

    try {
        (new StoreUpload)(UploadedFile::fake()->image('photo.png', 8, 8));
    } catch (RuntimeException) {
    }

    expect(Storage::disk('public')->allFiles())->toBe([])
        ->and(Media::count())->toBe(0);
});

/* ── The same bytes again ─────────────────────────────────────────────────── */

it('does not hand back a copy the user may not see', function () {
    $photo = UploadedFile::fake()->image('photo.png', 8, 8);
    $bytes = (string) file_get_contents($photo->getRealPath());
    $hidden = (new StoreUpload)($photo);

    Gate::policy(Media::class, get_class(new class
    {
        public static ?int $hidden = null;

        public function view(mixed $user, Media $media): bool
        {
            return $media->getKey() !== self::$hidden;
        }
    }));
    Gate::getPolicyFor(Media::class)::$hidden = $hidden->getKey();
    $this->be((new User)->forceFill(['id' => 1]));

    $mine = (new StoreUpload)(UploadedFile::fake()->createWithContent('photo.png', $bytes), null, $duplicate);

    expect($duplicate)->toBeFalse()
        ->and($mine->getKey())->not->toBe($hidden->getKey());
});

it('refuses a refused type from the create page with a message on its field', function () {
    config()->set('wire-module-media.route.enabled', false);

    Livewire::test(CreateMedia::class)
        ->set('data.path', [UploadedFile::fake()->createWithContent('page.html', '<html><script>alert(1)</script></html>')])
        ->call('save')
        ->assertHasErrors();

    // Its own fresh upload, so the copy the field wrote is taken back off the disk.
    expect(Media::count())->toBe(0)
        ->and(Storage::disk('public')->allFiles())->toBe([]);
});
