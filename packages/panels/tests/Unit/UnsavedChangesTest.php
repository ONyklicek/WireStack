<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Auth\User;
use Illuminate\Support\Facades\Schema;
use Livewire\Livewire;
use NyonCode\WireCore\Core\Resources\Concerns\DescribesRecords;
use NyonCode\WireCore\Core\Resources\Contracts\DescribesResource;
use NyonCode\WireForms\Components\TextInput;
use NyonCode\WireForms\Contracts\ProvidesResourceForm;
use NyonCode\WireForms\Forms\Form;
use NyonCode\WirePanels\Resources\Pages\CreatePage;
use NyonCode\WirePanels\Resources\Pages\EditPage;

/*
 * The warning before a form page's unsaved input is left behind.
 *
 * The warning is the browser's (`wireUnsavedChanges`, driven by
 * verify-unsaved-changes.mjs); what PHP decides is whether a page asks for it,
 * and with which state path and save method — the two things the controller
 * cannot know and the page does.
 */
class UcNote extends Model
{
    protected $table = 'uc_notes';

    protected $guarded = [];

    public $timestamps = false;
}

class UcNoteResource implements DescribesResource, ProvidesResourceForm
{
    use DescribesRecords;

    public static function modelClass(): ?string
    {
        return UcNote::class;
    }

    public function form(Form $form): Form
    {
        return $form->schema([TextInput::make('body')]);
    }
}

class UcCreateNote extends CreatePage
{
    protected static ?string $resource = UcNoteResource::class;
}

class UcEditNote extends EditPage
{
    protected static ?string $resource = UcNoteResource::class;
}

class UcQuietEditNote extends EditPage
{
    protected static ?string $resource = UcNoteResource::class;

    protected function warnsAboutUnsavedChanges(): bool
    {
        return false;
    }
}

beforeEach(function () {
    Schema::create('uc_notes', function (Blueprint $table) {
        $table->id();
        $table->string('body')->nullable();
    });
});

it('arms the warning on a create page', function () {
    $html = Livewire::test(UcCreateNote::class)->html();

    preg_match('/x-data="wireUnsavedChanges\(([^"]*)\)"/', $html, $match);

    expect($match)->not->toBeEmpty()
        ->and(html_entity_decode($match[1]))->toContain('data')->toContain('save');
});

it('arms the warning on an edit page', function () {
    $note = UcNote::query()->create(['body' => 'Draft']);

    expect(Livewire::test(UcEditNote::class, ['record' => $note->getKey()])->html())
        ->toContain('x-data="wireUnsavedChanges(');
});

it('carries the message in the application locale', function () {
    app()->setLocale('cs');

    // Read off the page rather than the markup: `@js` encodes non-ASCII
    // differently from one Laravel version to the next, and what is under test
    // is the message the controller is handed, not how it is escaped.
    $page = Livewire::test(UcCreateNote::class)->instance();
    $config = (fn () => $this->unsavedChangesConfig())->call($page);

    expect($config['message'])->toContain('neuložené změny');
});

it('lets a page turn the warning off', function () {
    $note = UcNote::query()->create(['body' => 'Draft']);

    expect(Livewire::test(UcQuietEditNote::class, ['record' => $note->getKey()])->html())
        ->not->toContain('wireUnsavedChanges');
});

class UcDraftEditNote extends EditPage
{
    protected static ?string $resource = UcNoteResource::class;

    protected function remembersDraft(): bool
    {
        return true;
    }
}

class UcDraftCreateNote extends CreatePage
{
    protected static ?string $resource = UcNoteResource::class;

    protected function remembersDraft(): bool
    {
        return true;
    }
}

it('keeps no draft unless the page asks for one', function () {
    $note = UcNote::query()->create(['body' => 'Draft']);

    $config = (fn () => $this->unsavedChangesConfig())->call(Livewire::test(UcEditNote::class, ['record' => $note->getKey()])->instance());

    expect($config)->not->toHaveKey('draftKey')
        ->and(Livewire::test(UcEditNote::class, ['record' => $note->getKey()])->html())->not->toContain('form-draft-banner');
});

it('keys a draft by page, record and user, and offers it back', function () {
    $note = UcNote::query()->create(['body' => 'Draft']);
    $this->be(tap(new User)->forceFill(['id' => 7]));

    $edit = Livewire::test(UcDraftEditNote::class, ['record' => $note->getKey()]);
    $config = (fn () => $this->unsavedChangesConfig())->call($edit->instance());
    $create = (fn () => $this->unsavedChangesConfig())->call(Livewire::test(UcDraftCreateNote::class)->instance());

    expect($config['draftKey'])->toBe('wire-draft:'.UcDraftEditNote::class.':'.$note->getKey().':7')
        ->and($create['draftKey'])->toBe('wire-draft:'.UcDraftCreateNote::class.':new:7')
        ->and($edit->html())->toContain('data-testid="form-draft-banner"')
        ->and($edit->html())->toContain('restoreDraft()');
});

it('draws the draft banner in the warning role', function () {
    $note = UcNote::query()->create(['body' => 'Draft']);
    $this->be(tap(new User)->forceFill(['id' => 7]));

    config()->set('wire-core.colors.warning', 'violet');

    expect(Livewire::test(UcDraftEditNote::class, ['record' => $note->getKey()])->html())
        ->toContain('bg-violet-50 text-violet-900')
        ->toContain('bg-violet-400 text-gray-950')
        ->toContain('text-violet-900 hover:bg-violet-100')
        ->not->toContain('amber-');
});

/*
 * Restore is a $wire.$set: the inputs show the draft at once, the server has it
 * a roundtrip later, and its answer is written over the form. Typing in between
 * was lost, and a save sent in between wrote the draft. The form is inert while
 * `restoring` (unsaved-changes.js); the browser half, with every answer held
 * 800ms and the typing done through the keyboard, is
 * workbench/scripts/verify-draft-restore-race.mjs.
 */
it('holds the form inert while a draft is being restored', function () {
    $note = UcNote::query()->create(['body' => 'Draft']);

    $pattern = '/<form[^>]*x-data="wireUnsavedChanges\([^"]*\)" x-bind:inert="restoring" x-bind:aria-busy="restoring"/';

    expect(Livewire::test(UcEditNote::class, ['record' => $note->getKey()])->html())->toMatch($pattern)
        ->and(Livewire::test(UcCreateNote::class)->html())->toMatch($pattern);
});

it('lifts the hold only once the restore has been answered', function () {
    $source = file_get_contents(__DIR__.'/../../../forms/resources/js/unsaved-changes.js');
    $bundle = file_get_contents(__DIR__.'/../../../forms/dist/wire-forms-fields.js');

    expect($source)->toContain("this.restoring = true\n        Promise.resolve(this.\$wire.\$set(this.path, JSON.parse(stored)))")
        ->and($bundle)->toMatch('/restoring=!0,Promise\.resolve\(this\.\$wire\.\$set\(this\.path,JSON\.parse\((\w)\)\)\)\.catch\(\(\)=>\{\}\)\.finally\(\(\)=>\{this\.restoring=!1\}\)/');
});
