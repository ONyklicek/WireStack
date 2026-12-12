<?php

declare(strict_types=1);

use Livewire\Component;
use Livewire\Livewire;
use NyonCode\WireForms\Components\Block;
use NyonCode\WireForms\Components\Builder;
use NyonCode\WireForms\Components\Repeater;
use NyonCode\WireForms\Components\TextInput;
use NyonCode\WireForms\Forms\Form;
use NyonCode\WireForms\Forms\WithForms;

/*
 * A builder reaches the form through the repeater's row path: the row-key check
 * first, then the builder's template rules. Those rules have to carry the one
 * per-item rule that resolves each item against its own block. With only the
 * shared `type` rule mounted, every item's `data` is left out of the validated
 * data, and the save writes the types and nothing else.
 */

class BtrHost extends Component
{
    use WithForms;

    /** @var array<string, mixed>|null */
    public static ?array $saved = null;

    /** @var array<string, mixed> */
    public array $data = ['content' => [], 'rows' => []];

    /** @var array<string, mixed>|null */
    public ?array $validated = null;

    public function form(Form $form): Form
    {
        return $form
            ->statePath('data')
            ->using(fn (array $data): array => self::$saved = $data)
            ->schema([
                Builder::make('content')->blocks(btrBlocks()),
                Repeater::make('rows')->schema([
                    TextInput::make('title')->required(),
                    Builder::make('cells')->blocks(btrBlocks()),
                ]),
            ]);
    }

    public function submit(): void
    {
        $this->validated = $this->form->validate();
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

/** @return array<int, Block> */
function btrBlocks(): array
{
    return [
        Block::make('heading')->schema([TextInput::make('text')->required()]),
        Block::make('section')->schema([TextInput::make('text'), TextInput::make('note')]),
    ];
}

beforeEach(function () {
    BtrHost::$saved = null;
});

it('keeps a top-level builder\'s block data in the validated data and the save', function () {
    $items = [
        ['type' => 'heading', 'data' => ['text' => 'Title']],
        ['type' => 'section', 'data' => ['text' => 'Body', 'note' => 'Aside']],
    ];

    $page = Livewire::test(BtrHost::class)
        ->set('data.content', $items)
        ->call('submit')
        ->assertHasNoErrors();

    expect($page->get('validated')['data']['content'])->toBe($items);

    Livewire::test(BtrHost::class)
        ->set('data.content', $items)
        ->call('save')
        ->assertHasNoErrors();

    expect(BtrHost::$saved['content'])->toBe($items);
});

it('keeps a builder\'s block data inside a repeater row, with the row\'s own rules applied', function () {
    $cells = [
        ['type' => 'heading', 'data' => ['text' => 'Cell']],
        ['type' => 'section', 'data' => ['text' => '', 'note' => 'Aside']],
    ];

    Livewire::test(BtrHost::class)
        ->set('data.rows', [['title' => 'Row', 'cells' => $cells]])
        ->call('save')
        ->assertHasNoErrors();

    expect(BtrHost::$saved['rows'])->toBe([['title' => 'Row', 'cells' => $cells]]);

    // The row's own field is still checked at the row's own path.
    BtrHost::$saved = null;

    Livewire::test(BtrHost::class)
        ->set('data.rows', [['title' => '', 'cells' => $cells]])
        ->call('save')
        ->assertHasErrors(['data.rows.0.title' => 'required']);

    expect(BtrHost::$saved)->toBeNull();
});

it('still refuses builder rows under a key that is not a plain path segment', function (string $field) {
    $item = ['type' => 'heading', 'data' => ['text' => 'Hi']];
    $value = $field === 'content'
        ? ['a.b' => $item]
        : [['title' => 'Row', 'cells' => ['a.b' => $item]]];
    $error = $field === 'content' ? 'data.content' : 'data.rows.0.cells';

    Livewire::test(BtrHost::class)
        ->set("data.{$field}", $value)
        ->call('save')
        ->assertHasErrors([$error]);

    expect(BtrHost::$saved)->toBeNull();
})->with(['top level' => 'content', 'in a repeater row' => 'rows']);

it('holds each item to its own block\'s rules', function () {
    // A required heading text does not make a section's text required.
    Livewire::test(BtrHost::class)
        ->set('data.content', [
            ['type' => 'section', 'data' => ['text' => '', 'note' => '']],
            ['type' => 'heading', 'data' => ['text' => '']],
        ])
        ->call('save')
        ->assertHasErrors(['data.content.1.data.text' => 'required'])
        ->assertHasNoErrors('data.content.0.data.text');

    Livewire::test(BtrHost::class)
        ->set('data.rows', [['title' => 'Row', 'cells' => [
            ['type' => 'section', 'data' => ['text' => '', 'note' => '']],
            ['type' => 'heading', 'data' => ['text' => '']],
        ]]])
        ->call('save')
        ->assertHasErrors(['data.rows.0.cells.1.data.text' => 'required'])
        ->assertHasNoErrors('data.rows.0.cells.0.data.text');
});

it('mounts the per-item rule under the builder\'s own path, and only nullable when hidden', function () {
    $builder = Builder::make('content')->blocks(btrBlocks());

    expect(array_keys($builder->getTemplateValidationRules()))->toBe(['content.*'])
        ->and(array_keys($builder->getTemplateValidationRules(false)))->toBe(['content.*']);

    $hidden = $builder->getTemplateValidationRules(false)['content.*']
        ->compile('content.0', ['type' => 'heading', 'data' => ['text' => '']], [])
        ->rules;

    expect($hidden)->toBe(['content.0.type' => ['nullable'], 'content.0.data.text' => ['nullable']]);
});
