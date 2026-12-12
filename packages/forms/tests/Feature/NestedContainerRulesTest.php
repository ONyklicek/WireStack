<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Livewire\Component;
use Livewire\Livewire;
use NyonCode\WireForms\Components\Block;
use NyonCode\WireForms\Components\Builder;
use NyonCode\WireForms\Components\Repeater;
use NyonCode\WireForms\Components\TextInput;
use NyonCode\WireForms\Forms\Form;
use NyonCode\WireForms\Forms\WithForms;

/*
 * A builder or a repeater placed inside a block, or a builder inside a repeater
 * row, however deep. Livewire's validate() hands the save only the keys that
 * have a rule, so a nested container whose items get no rules reaches the save
 * as nothing: an item without its `type`, a row without its fields.
 */

class NcrPage extends Model
{
    protected $table = 'ncr_pages';

    protected $guarded = [];

    protected $casts = ['content' => 'array'];

    public $timestamps = false;
}

class NcrHost extends Component
{
    use WithForms;

    /** @var Closure(): array<int, mixed> */
    public static Closure $schema;

    /** @var array<string, mixed>|null */
    public static ?array $saved = null;

    /** @var array<string, mixed> */
    public array $data = [];

    public function form(Form $form): Form
    {
        return $form
            ->statePath('data')
            ->using(fn (array $data): array => self::$saved = $data)
            ->schema((self::$schema)());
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

class NcrModelHost extends NcrHost
{
    public function form(Form $form): Form
    {
        return $form
            ->model(NcrPage::class)
            ->statePath('data')
            ->schema((self::$schema)());
    }
}

beforeEach(function () {
    NcrHost::$saved = null;

    Schema::dropIfExists('ncr_pages');
    Schema::create('ncr_pages', function (Blueprint $table): void {
        $table->id();
        $table->json('content')->nullable();
    });
});

function ncrSchema(Closure $schema): void
{
    NcrHost::$schema = $schema;
}

/** @return array<string, mixed> */
function ncrSave(array $data): array
{
    Livewire::test(NcrHost::class)
        ->set('data', $data)
        ->call('save')
        ->assertHasNoErrors();

    return NcrHost::$saved ?? [];
}

it('keeps a builder item inside a block through validation', function () {
    ncrSchema(fn () => [
        Builder::make('content')->blocks([
            Block::make('columns')->schema([
                TextInput::make('title'),
                Builder::make('inner')->blocks([
                    Block::make('heading')->schema([TextInput::make('text')]),
                ]),
            ]),
        ]),
    ]);

    $saved = ncrSave(['content' => [
        ['type' => 'columns', 'data' => ['title' => 'Top', 'inner' => [
            ['type' => 'heading', 'data' => ['text' => 'Nested']],
        ]]],
    ]]);

    expect($saved['content'][0]['data']['inner'][0])
        ->toBe(['type' => 'heading', 'data' => ['text' => 'Nested']]);
});

it('keeps a repeater row inside a block through validation', function () {
    ncrSchema(fn () => [
        Builder::make('content')->blocks([
            Block::make('list')->schema([
                Repeater::make('rows')->schema([TextInput::make('label')]),
            ]),
        ]),
    ]);

    $saved = ncrSave(['content' => [
        ['type' => 'list', 'data' => ['rows' => [['label' => 'One'], ['label' => 'Two']]]],
    ]]);

    expect($saved['content'][0]['data']['rows'])->toBe([['label' => 'One'], ['label' => 'Two']]);
});

it('keeps a builder item inside a repeater row through validation', function () {
    ncrSchema(fn () => [
        Repeater::make('sections')->schema([
            Builder::make('blocks')->blocks([
                Block::make('heading')->schema([TextInput::make('text')]),
            ]),
        ]),
    ]);

    $saved = ncrSave(['sections' => [
        ['blocks' => [['type' => 'heading', 'data' => ['text' => 'In a row']]]],
    ]]);

    expect($saved['sections'][0]['blocks'][0])->toBe(['type' => 'heading', 'data' => ['text' => 'In a row']]);
});

it('keeps items three containers deep through validation', function () {
    ncrSchema(fn () => [
        Builder::make('content')->blocks([
            Block::make('group')->schema([
                Repeater::make('rows')->schema([
                    Builder::make('cells')->blocks([
                        Block::make('text')->schema([TextInput::make('body')->required()]),
                    ]),
                ]),
            ]),
        ]),
    ]);

    $saved = ncrSave(['content' => [
        ['type' => 'group', 'data' => ['rows' => [
            ['cells' => [['type' => 'text', 'data' => ['body' => 'Deep']]]],
        ]]],
    ]]);

    expect($saved['content'][0]['data']['rows'][0]['cells'][0])
        ->toBe(['type' => 'text', 'data' => ['body' => 'Deep']]);
});

it('checks the rules of a field three containers deep', function () {
    ncrSchema(fn () => [
        Builder::make('content')->blocks([
            Block::make('group')->schema([
                Repeater::make('rows')->schema([
                    Builder::make('cells')->blocks([
                        Block::make('text')->schema([TextInput::make('body')->required()]),
                    ]),
                ]),
            ]),
        ]),
    ]);

    Livewire::test(NcrHost::class)
        ->set('data', ['content' => [
            ['type' => 'group', 'data' => ['rows' => [
                ['cells' => [['type' => 'text', 'data' => ['body' => '']]]],
            ]]],
        ]])
        ->call('save')
        ->assertHasErrors(['data.content.0.data.rows.0.cells.0.data.body' => 'required']);
});

it('refuses a nested builder item whose type names no declared block', function () {
    ncrSchema(fn () => [
        Builder::make('content')->blocks([
            Block::make('columns')->schema([
                Builder::make('inner')->blocks([
                    Block::make('heading')->schema([TextInput::make('text')]),
                ]),
            ]),
        ]),
    ]);

    Livewire::test(NcrHost::class)
        ->set('data', ['content' => [
            ['type' => 'columns', 'data' => ['inner' => [
                ['type' => 'made-up', 'data' => ['text' => 'x']],
            ]]],
        ]])
        ->call('save')
        ->assertHasErrors(['data.content.0.data.inner.0.type' => 'in']);

    expect(NcrHost::$saved)->toBeNull();
});

it('stores a builder inside a block, type and data, through a model save', function () {
    ncrSchema(fn () => [
        Builder::make('content')->blocks([
            Block::make('columns')->schema([
                Builder::make('inner')->blocks([
                    Block::make('heading')->schema([TextInput::make('text')]),
                ]),
                Repeater::make('rows')->schema([TextInput::make('label')]),
            ]),
        ]),
    ]);

    Livewire::test(NcrModelHost::class)
        ->set('data', ['content' => [
            ['type' => 'columns', 'data' => [
                'inner' => [['type' => 'heading', 'data' => ['text' => 'Stored']]],
                'rows' => [['label' => 'Row']],
            ]],
        ]])
        ->call('save')
        ->assertHasNoErrors();

    $item = NcrPage::query()->sole()->content[0];

    expect($item['type'])->toBe('columns')
        ->and($item['data']['inner'][0])->toEqual(['type' => 'heading', 'data' => ['text' => 'Stored']])
        ->and($item['data']['rows'][0])->toEqual(['label' => 'Row']);
});
