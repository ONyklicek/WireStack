<?php

declare(strict_types=1);

use Livewire\Component;
use Livewire\Livewire;
use NyonCode\WireCore\Foundation\Schema\Grid;
use NyonCode\WireForms\Components\Block;
use NyonCode\WireForms\Components\Builder;
use NyonCode\WireForms\Components\Repeater;
use NyonCode\WireForms\Components\TextInput;
use NyonCode\WireForms\Forms\Form;
use NyonCode\WireForms\Forms\WithForms;

/*
 * A row key that is not one plain path segment ("a.b", "*") names a different
 * path in a rule than in the data, so a repeater refuses its rows outright.
 * Containers inside a builder block are validated by the builder's per-item
 * rule, not by the repeater's own row path, and have to be refused the same
 * way, at any depth.
 */

class BnrkHost extends Component
{
    use WithForms;

    /** @var array<string, mixed>|null */
    public static ?array $saved = null;

    /** @var array<string, mixed> */
    public array $data = ['content' => []];

    public function form(Form $form): Form
    {
        return $form
            ->statePath('data')
            ->using(fn (array $data): array => self::$saved = $data)
            ->schema([
                Builder::make('content')->blocks([
                    Block::make('list')->schema([
                        Grid::make()->schema([
                            Repeater::make('entries')->schema([
                                TextInput::make('label'),
                                Repeater::make('tags')->schema([TextInput::make('name')]),
                            ]),
                        ]),
                    ]),
                    Block::make('section')->schema([
                        Builder::make('inner')->blocks([
                            Block::make('note')->schema([TextInput::make('text')]),
                        ]),
                    ]),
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

beforeEach(function () {
    BnrkHost::$saved = null;
});

it('refuses rows of a repeater in a block under a key that is not a plain path segment', function (string $key) {
    Livewire::test(BnrkHost::class)
        ->set('data.content', [
            ['type' => 'list', 'data' => ['entries' => [$key => ['label' => 'x', 'tags' => []]]]],
        ])
        ->call('save')
        ->assertHasErrors(['data.content.0.data.entries']);

    expect(BnrkHost::$saved)->toBeNull();
})->with(['a.b', '*', '0.x']);

it('refuses rows of a repeater nested in a repeater row inside a block', function () {
    Livewire::test(BnrkHost::class)
        ->set('data.content', [
            ['type' => 'list', 'data' => ['entries' => [
                ['label' => 'x', 'tags' => ['a.b' => ['name' => 'forged']]],
            ]]],
        ])
        ->call('save')
        ->assertHasErrors(['data.content.0.data.entries.0.tags']);

    expect(BnrkHost::$saved)->toBeNull();
});

it('refuses items of a builder in a block under a key that is not a plain path segment', function (string $key) {
    Livewire::test(BnrkHost::class)
        ->set('data.content', [
            ['type' => 'section', 'data' => ['inner' => [$key => ['type' => 'note', 'data' => ['text' => 'x']]]]],
        ])
        ->call('save')
        ->assertHasErrors(['data.content.0.data.inner']);

    expect(BnrkHost::$saved)->toBeNull();
})->with(['a.b', '*', '0.x']);

it('saves nested rows and items under keys a repeater could have made', function () {
    $content = [
        ['type' => 'list', 'data' => ['entries' => [
            ['label' => 'one', 'tags' => [['name' => 'red']]],
            'row-uuid_1' => ['label' => 'two', 'tags' => ['tag-b' => ['name' => 'blue']]],
        ]]],
        ['type' => 'section', 'data' => ['inner' => [
            ['type' => 'note', 'data' => ['text' => 'hello']],
        ]]],
    ];

    Livewire::test(BnrkHost::class)
        ->set('data.content', $content)
        ->call('save')
        ->assertHasNoErrors();

    expect(BnrkHost::$saved['content'])->toBe($content);
});

it('passes an item whose nested containers hold no rows at all', function () {
    Livewire::test(BnrkHost::class)
        ->set('data.content', [
            ['type' => 'list', 'data' => []],
            ['type' => 'list', 'data' => ['entries' => [['label' => 'one', 'tags' => null]]]],
        ])
        ->call('save')
        ->assertHasNoErrors();

    expect(BnrkHost::$saved)->not->toBeNull();
});
