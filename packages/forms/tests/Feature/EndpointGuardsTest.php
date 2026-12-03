<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Livewire\Component;
use Livewire\Livewire;
use NyonCode\WireCore\Actions\Action;
use NyonCode\WireCore\Foundation\Contracts\ActionContract;
use NyonCode\WireCore\Foundation\Schema\Section;
use NyonCode\WireForms\Components\Block;
use NyonCode\WireForms\Components\Builder;
use NyonCode\WireForms\Components\Button;
use NyonCode\WireForms\Components\FileUpload;
use NyonCode\WireForms\Components\Mention;
use NyonCode\WireForms\Components\Mention\Source;
use NyonCode\WireForms\Components\Repeater;
use NyonCode\WireForms\Components\Select;
use NyonCode\WireForms\Components\TextInput;
use NyonCode\WireForms\Components\TiptapEditor;
use NyonCode\WireForms\Forms\Form;
use NyonCode\WireForms\Forms\WithForms;

/*
 * Every endpoint a form host exposes is callable from the browser with any
 * arguments, whatever the markup offers. A state path must resolve to a field
 * of the form the user can see, and the endpoint must do no more than that
 * field's own controls allow: no action that is hidden, disabled or not
 * authorised, no row added to a repeater that takes none, no file deleted that
 * the record never held.
 */

class EgDocument extends Model
{
    protected $table = 'eg_documents';

    protected $guarded = [];

    protected $casts = ['files' => 'array'];

    public $timestamps = false;
}

class EgUser extends Model
{
    protected $table = 'eg_users';

    protected $guarded = [];

    public $timestamps = false;
}

class EgHost extends Component
{
    use WithForms;

    /** @var Closure(): array<int, mixed> */
    public static Closure $schema;

    public static int $ran = 0;

    public ?int $documentId = null;

    /** @var array<string, mixed> */
    public array $data = [];

    public function form(Form $form): Form
    {
        return $form
            ->model(EgDocument::find($this->documentId) ?? EgDocument::class)
            ->statePath('data')
            ->schema((self::$schema)());
    }

    public function mount(): void
    {
        $this->form->fill(EgDocument::find($this->documentId)?->attributesToArray() ?? []);
    }

    public function render(): string
    {
        return '<div></div>';
    }
}

function egAction(): Action
{
    return Action::make('run')->action(function (): void {
        EgHost::$ran++;
    });
}

beforeEach(function () {
    EgHost::$ran = 0;

    Schema::create('eg_documents', function (Blueprint $t) {
        $t->id();
        $t->string('title')->nullable();
        $t->json('files')->nullable();
    });
    Schema::create('eg_users', function (Blueprint $t) {
        $t->id();
        $t->string('name');
    });
});

afterEach(function () {
    Schema::dropIfExists('eg_users');
    Schema::dropIfExists('eg_documents');
});

// ─── Field actions ────────────────────────────────────────────────

it('runs a field action of a shown field', function () {
    EgHost::$schema = fn (): array => [TextInput::make('title')->suffixAction(egAction())];

    Livewire::test(EgHost::class)->call('callFieldAction', 'data.title', 'run');

    expect(EgHost::$ran)->toBe(1);
});

it('still runs an affix action of a disabled field, which renders it enabled', function () {
    EgHost::$schema = fn (): array => [TextInput::make('title')->disabled()->suffixAction(egAction())];

    Livewire::test(EgHost::class)->call('callFieldAction', 'data.title', 'run');

    expect(EgHost::$ran)->toBe(1);
});

it('refuses a field action the user was not offered', function (Closure $schema) {
    EgHost::$schema = $schema;

    Livewire::test(EgHost::class)->call('callFieldAction', 'data.title', 'run');

    expect(EgHost::$ran)->toBe(0);
})->with([
    'hidden field' => fn (): array => [TextInput::make('title')->hidden()->suffixAction(egAction())],
    'field in a hidden section' => fn (): array => [
        Section::make('S')->visible(false)->schema([TextInput::make('title')->suffixAction(egAction())]),
    ],
    'hidden action' => fn (): array => [TextInput::make('title')->suffixAction(egAction()->hidden())],
    'disabled action' => fn (): array => [TextInput::make('title')->suffixAction(egAction()->disabled())],
    'unauthorised action' => fn (): array => [
        TextInput::make('title')->suffixAction(egAction()->authorizeUsing(fn (): bool => false)),
    ],
]);

it('runs an action of another kind only while it is not hidden', function (bool $hidden) {
    $action = new class($hidden) implements ActionContract
    {
        public function __construct(private bool $hidden) {}

        public function getName(): string
        {
            return 'run';
        }

        public function isHidden(): bool
        {
            return $this->hidden;
        }

        public function getActionCallback(): Closure
        {
            return function (): void {
                EgHost::$ran++;
            };
        }
    };

    EgHost::$schema = fn (): array => [TextInput::make('title')->suffixAction($action)];

    Livewire::test(EgHost::class)->call('callFieldAction', 'data.title', 'run');

    expect(EgHost::$ran)->toBe($hidden ? 0 : 1);
})->with(['shown' => false, 'hidden' => true]);

it('runs a button only while it renders enabled', function (bool $disabled) {
    EgHost::$schema = fn (): array => [
        Button::make('go')->action(function (): void {
            EgHost::$ran++;
        })->disabled($disabled),
    ];

    Livewire::test(EgHost::class)->call('callFieldAction', 'data.go', 'go');

    expect(EgHost::$ran)->toBe($disabled ? 0 : 1);
})->with(['enabled' => false, 'disabled' => true]);

it('serves no remote search for a hidden or a disabled select', function (bool $disabled) {
    EgUser::create(['name' => 'Ann']);

    EgHost::$schema = fn (): array => [
        Select::make('title')
            ->searchable()
            ->getSearchResultsUsing(fn (string $search): array => EgUser::where('name', 'like', "%{$search}%")->pluck('name', 'id')->all())
            ->visible($disabled)
            ->disabled($disabled),
    ];

    $component = Livewire::test(EgHost::class);

    expect($component->instance()->searchSelectOptions('data.title', 'An'))->toBe([]);
})->with(['hidden' => false, 'disabled' => true]);

it('serves no mention search for a hidden editor', function () {
    EgUser::create(['name' => 'Ann']);

    EgHost::$schema = fn (): array => [
        TiptapEditor::make('title')->hidden()->mentions(
            Mention::make('@')->source(Source::make(EgUser::class)->titleAttribute('name')),
        ),
    ];

    expect(Livewire::test(EgHost::class)->instance()->searchEditorMentions('data.title', '@', 'An'))->toBe([]);
});

// ─── Repeater endpoints ───────────────────────────────────────────

it('changes no state through a path that is not a repeater of the form', function () {
    EgHost::$schema = fn (): array => [TextInput::make('title')];

    Livewire::test(EgHost::class)
        ->set('data.title', 'kept')
        ->call('addRepeaterItem', 'data.title')
        ->call('addRepeaterItem', 'documentId')
        ->call('removeRepeaterItem', 'data', 0)
        ->assertSet('data.title', 'kept')
        ->assertSet('documentId', null);
});

it('refuses what a repeater does not offer', function (Closure $repeater, string $method, array $arguments) {
    EgHost::$schema = fn (): array => [$repeater()];

    $rows = [['title' => 'a'], ['title' => 'b']];

    Livewire::test(EgHost::class)
        ->set('data.rows', $rows)
        ->call($method, 'data.rows', ...$arguments)
        ->assertSet('data.rows', $rows);
})->with([
    'add to a non-addable' => [fn () => Repeater::make('rows')->addable(false)->schema([TextInput::make('title')]), 'addRepeaterItem', []],
    'add past maxItems' => [fn () => Repeater::make('rows')->maxItems(2)->schema([TextInput::make('title')]), 'addRepeaterItem', []],
    'remove from a non-deletable' => [fn () => Repeater::make('rows')->deletable(false)->schema([TextInput::make('title')]), 'removeRepeaterItem', [0]],
    'move in a non-reorderable' => [fn () => Repeater::make('rows')->schema([TextInput::make('title')]), 'moveRepeaterItem', [0, 1]],
    'reorder a non-reorderable' => [fn () => Repeater::make('rows')->schema([TextInput::make('title')]), 'reorderRepeaterItems', [[1, 0]]],
    'clone in a non-cloneable' => [fn () => Repeater::make('rows')->schema([TextInput::make('title')]), 'cloneRepeaterItem', [0]],
    'remove from a disabled' => [fn () => Repeater::make('rows')->disabled()->schema([TextInput::make('title')]), 'removeRepeaterItem', [0]],
    'add to a hidden' => [fn () => Repeater::make('rows')->hidden()->schema([TextInput::make('title')]), 'addRepeaterItem', []],
]);

it('adds no block a builder does not declare', function () {
    EgHost::$schema = fn (): array => [
        Builder::make('rows')->blocks([Block::make('text')->schema([TextInput::make('title')])]),
    ];

    Livewire::test(EgHost::class)
        ->call('addBuilderItem', 'data.rows', 'forged')
        ->assertSet('data.rows', [])
        ->call('addBuilderItem', 'data.rows', 'text')
        ->assertCount('data.rows', 1);
});

it('still does what a repeater offers', function () {
    EgHost::$schema = fn (): array => [
        Repeater::make('rows')->reorderable()->cloneable()->schema([TextInput::make('title')]),
    ];

    Livewire::test(EgHost::class)
        ->set('data.rows', [['title' => 'a'], ['title' => 'b']])
        ->call('moveRepeaterItem', 'data.rows', 0, 1)
        ->assertSet('data.rows', [['title' => 'b'], ['title' => 'a']])
        ->call('reorderRepeaterItems', 'data.rows', [1, 0])
        ->assertSet('data.rows', [['title' => 'a'], ['title' => 'b']])
        ->call('cloneRepeaterItem', 'data.rows', 0)
        ->assertCount('data.rows', 3)
        ->call('removeRepeaterItem', 'data.rows', 2)
        ->call('addRepeaterItem', 'data.rows')
        ->assertCount('data.rows', 3);
});

// ─── File removal ─────────────────────────────────────────────────

it('deletes only a file the record held, and clears no other state', function () {
    Storage::fake('public');
    Storage::disk('public')->put('docs/mine.pdf', 'mine');
    Storage::disk('public')->put('docs/someone-elses.pdf', 'theirs');

    $document = EgDocument::create(['files' => ['docs/mine.pdf']]);

    EgHost::$schema = fn (): array => [
        TextInput::make('title'),
        FileUpload::make('files')->multiple()->disk('public')->deletesFromDisk(),
    ];

    Livewire::test(EgHost::class, ['documentId' => $document->id])
        ->set('data.title', 'kept')
        ->call('removeUploadedFile', 'data.title', 0)
        ->assertSet('data.title', 'kept')
        ->set('data.files', ['docs/mine.pdf', 'docs/someone-elses.pdf'])
        ->call('removeUploadedFile', 'data.files', 1)
        ->assertSet('data.files', ['docs/mine.pdf'])
        ->call('removeUploadedFile', 'data.files', 0)
        ->assertSet('data.files', []);

    Storage::disk('public')->assertExists('docs/someone-elses.pdf');
    Storage::disk('public')->assertMissing('docs/mine.pdf');
});

it('removes nothing from a disabled or a non-deletable upload', function (Closure $field) {
    Storage::fake('public');
    Storage::disk('public')->put('docs/mine.pdf', 'mine');

    $document = EgDocument::create(['files' => ['docs/mine.pdf']]);

    EgHost::$schema = fn (): array => [$field()];

    Livewire::test(EgHost::class, ['documentId' => $document->id])
        ->call('removeUploadedFile', 'data.files', 0)
        ->assertSet('data.files', ['docs/mine.pdf']);

    Storage::disk('public')->assertExists('docs/mine.pdf');
})->with([
    'disabled' => fn () => FileUpload::make('files')->multiple()->disk('public')->deletesFromDisk()->disabled(),
    'not deletable' => fn () => FileUpload::make('files')->multiple()->disk('public')->deletesFromDisk()->deletable(false),
]);
