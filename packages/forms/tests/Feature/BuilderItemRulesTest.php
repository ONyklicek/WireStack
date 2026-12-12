<?php

declare(strict_types=1);

use Illuminate\Validation\NestedRules;
use Livewire\Component;
use Livewire\Livewire;
use NyonCode\WireForms\Components\Block;
use NyonCode\WireForms\Components\Builder;
use NyonCode\WireForms\Components\Repeater;
use NyonCode\WireForms\Components\Select;
use NyonCode\WireForms\Components\TextInput;
use NyonCode\WireForms\Forms\Form;
use NyonCode\WireForms\Forms\WithForms;

/*
 * Each builder item is validated by the block its type names, and by nothing
 * else. Two blocks may declare a field of the same name with different rules —
 * a required `text` on a heading beside an optional one on a section, a `style`
 * select with different options on a quote and a separator — and an item of
 * one must not be held to the other's.
 */

class BirHost extends Component
{
    use WithForms;

    /** @var array<string, mixed>|null */
    public static ?array $saved = null;

    /** @var array<string, mixed> */
    public array $data = [];

    public function form(Form $form): Form
    {
        return $form
            ->statePath('data')
            ->using(fn (array $data): array => self::$saved = $data)
            ->schema([
                Builder::make('content')->blocks(birBlocks()),
                Repeater::make('rows')->schema([
                    Builder::make('cells')->blocks(birBlocks()),
                ]),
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

/** @return array<int, Block> */
function birBlocks(): array
{
    return [
        Block::make('heading')->schema([TextInput::make('text')->rules(['required', 'max:20'])]),
        Block::make('section')->schema([
            TextInput::make('text'),
            Builder::make('inner')->blocks([
                Block::make('heading')->schema([TextInput::make('text')->required()]),
                Block::make('note')->schema([TextInput::make('text')]),
            ]),
        ]),
        Block::make('quote')->schema([
            Select::make('style')->options(['italic' => 'Italic', 'bold' => 'Bold']),
        ]),
        Block::make('separator')->schema([
            Select::make('style')->options(['dashed' => 'Dashed', 'dotted' => 'Dotted']),
        ]),
    ];
}

beforeEach(function () {
    BirHost::$saved = null;
});

it('holds an item only to the rules of its own block', function () {
    Livewire::test(BirHost::class)
        ->set('data.content', [
            ['type' => 'section', 'data' => ['text' => '']],
            ['type' => 'heading', 'data' => ['text' => '']],
        ])
        ->call('save')
        ->assertHasErrors(['data.content.1.data.text' => 'required'])
        ->assertHasNoErrors('data.content.0.data.text');
});

it('accepts an item that meets its own block, whatever another block requires', function () {
    Livewire::test(BirHost::class)
        ->set('data.content', [
            ['type' => 'section', 'data' => ['text' => str_repeat('x', 40)]],
            ['type' => 'heading', 'data' => ['text' => 'Short']],
        ])
        ->call('save')
        ->assertHasNoErrors();

    expect(BirHost::$saved['content'])->toBe([
        ['type' => 'section', 'data' => ['text' => str_repeat('x', 40)]],
        ['type' => 'heading', 'data' => ['text' => 'Short']],
    ]);
});

it('checks a select against the options of its own block', function () {
    Livewire::test(BirHost::class)
        ->set('data.content', [
            ['type' => 'quote', 'data' => ['style' => 'italic']],
            ['type' => 'separator', 'data' => ['style' => 'dashed']],
        ])
        ->call('save')
        ->assertHasNoErrors();

    Livewire::test(BirHost::class)
        ->set('data.content', [
            ['type' => 'quote', 'data' => ['style' => 'dashed']],
            ['type' => 'separator', 'data' => ['style' => 'italic']],
        ])
        ->call('save')
        ->assertHasErrors(['data.content.0.data.style' => 'in', 'data.content.1.data.style' => 'in']);
});

it('validates a nested builder item by its own block too', function () {
    Livewire::test(BirHost::class)
        ->set('data.content', [
            ['type' => 'section', 'data' => ['text' => '', 'inner' => [
                ['type' => 'note', 'data' => ['text' => '']],
                ['type' => 'heading', 'data' => ['text' => '']],
            ]]],
        ])
        ->call('save')
        ->assertHasErrors(['data.content.0.data.inner.1.data.text' => 'required'])
        ->assertHasNoErrors('data.content.0.data.inner.0.data.text');
});

it('validates a builder item inside a repeater row by its own block', function () {
    Livewire::test(BirHost::class)
        ->set('data.rows', [
            ['cells' => [
                ['type' => 'section', 'data' => ['text' => '']],
                ['type' => 'heading', 'data' => ['text' => '']],
            ]],
        ])
        ->call('save')
        ->assertHasErrors(['data.rows.0.cells.1.data.text' => 'required'])
        ->assertHasNoErrors('data.rows.0.cells.0.data.text');
});

it('fails an item of an unknown or missing type and validates none of its data', function () {
    Livewire::test(BirHost::class)
        ->set('data.content', [
            ['type' => 'made-up', 'data' => ['text' => '']],
            ['data' => ['text' => '']],
            'not an item',
        ])
        ->call('save')
        ->assertHasErrors([
            'data.content.0.type' => 'in',
            'data.content.1.type' => 'required',
            'data.content.2.type' => 'required',
        ])
        ->assertHasNoErrors(['data.content.0.data.text', 'data.content.1.data.text']);

    expect(BirHost::$saved)->toBeNull();
});

it('keeps validating every item of the same block the same way', function () {
    Livewire::test(BirHost::class)
        ->set('data.content', [
            ['type' => 'heading', 'data' => ['text' => 'One']],
            ['type' => 'heading', 'data' => ['text' => str_repeat('x', 21)]],
        ])
        ->call('save')
        ->assertHasErrors(['data.content.1.data.text' => 'max'])
        ->assertHasNoErrors('data.content.0.data.text');
});

it('mounts one rule per item that picks the rules of the block it names', function () {
    $builder = Builder::make('content')->blocks(birBlocks());

    $nested = $builder->getNestedValidationRules();

    expect(array_keys($nested))->toBe(['*'])
        ->and($nested['*'])->toBeInstanceOf(NestedRules::class);

    $heading = $builder->getItemValidationRulesFor(['type' => 'heading', 'data' => []]);
    $quote = $builder->getItemValidationRulesFor(['type' => 'quote', 'data' => []]);

    expect(array_keys($heading))->toBe(['type', 'data.text'])
        ->and($heading['data.text'])->toContain('required')
        ->and(array_keys($quote))->toBe(['type', 'data.style'])
        ->and(array_keys($builder->getItemValidationRulesFor(['type' => 'gone'])))->toBe(['type'])
        ->and(array_keys($builder->getItemValidationRulesFor(null)))->toBe(['type']);
});
