<?php

declare(strict_types=1);

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\FileUploadConfiguration;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\Livewire;
use NyonCode\WireForms\Components\FileUpload;
use NyonCode\WireForms\Forms\Form;
use NyonCode\WireForms\Forms\WithForms;

/*
 * A FileUpload's state comes back from the browser. A string in it is either a
 * reference the field stored earlier (disk-relative path or URL) or — when the
 * state was serialised — Livewire's own signed temporary-upload reference.
 * Anything else, an absolute path above all, is a forgery: reading it would
 * copy any file the PHP process can see (`.env`, `/etc/passwd`) onto the disk.
 */

class FufpHost extends Component
{
    use WithForms;

    /** @var array<string, mixed> */
    public array $data = [];

    /** @var array<string, mixed>|null */
    public ?array $saved = null;

    public function form(Form $form): Form
    {
        return $form
            ->statePath('data')
            ->using(fn (array $data): array => $this->saved = $data)
            ->schema([
                FileUpload::make('avatar')->disk('public')->directory('avatars'),
                FileUpload::make('gallery')->multiple()->disk('public')->directory('gallery'),
            ]);
    }

    public function save(): void
    {
        $this->form->save();
    }

    public function render(): string
    {
        return '<div></div>';
    }
}

it('never reads a file named by an absolute path forged into the state', function () {
    Storage::fake('public');

    $secret = tempnam(sys_get_temp_dir(), 'env');
    file_put_contents($secret, 'APP_KEY=topsecret');

    $component = Livewire::test(FufpHost::class)
        ->set('data.avatar', $secret)
        ->set('data.gallery', ['gallery/kept.png', $secret])
        ->call('save')
        ->assertHasNoErrors();

    expect($component->get('saved')['avatar'])->toBeNull()
        ->and($component->get('saved')['gallery'])->toBe(['gallery/kept.png'])
        ->and(Storage::disk('public')->allFiles())->toBeEmpty();

    @unlink($secret);
});

it('stores a real upload made through the request', function () {
    Storage::fake('public');

    $component = Livewire::test(FufpHost::class)
        ->set('data.avatar', UploadedFile::fake()->image('me.png'))
        ->call('save')
        ->assertHasNoErrors();

    $stored = $component->get('saved')['avatar'];

    expect($stored)->toStartWith('avatars/');
    Storage::disk('public')->assertExists($stored);
});

it('resolves a signed Livewire temporary-upload reference through Livewire, and refuses a forged signature', function () {
    Storage::fake('public');

    $field = FileUpload::make('avatar')->disk('public')->directory('avatars');

    // A pending upload as Livewire keeps it: a file in its temporary directory,
    // referenced by an HMAC-signed name.
    $name = Str::random(30).'-meta'.base64_encode('me.png').'-.png';
    FileUploadConfiguration::storage()->put(FileUploadConfiguration::path($name, false), 'png-bytes');
    $reference = 'livewire-file:'.TemporaryUploadedFile::signPath($name);

    $stored = $field->dehydrateState($reference);

    expect($stored)->toStartWith('avatars/');
    Storage::disk('public')->assertExists($stored);

    $forged = 'livewire-file:deadbeef:'.$name;

    expect($field->dehydrateState($forged))->toBeNull();
});
