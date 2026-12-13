<?php

declare(strict_types=1);

use Livewire\Component;
use Livewire\Livewire;
use NyonCode\WireForms\Components\Block;
use NyonCode\WireForms\Components\Builder;
use NyonCode\WireForms\Components\TextInput;
use NyonCode\WireForms\Forms\Form;
use NyonCode\WireForms\Forms\WithForms;

/*
 * A block a Builder reads but nobody may add: stored items of the type render
 * and stay editable, and the add picker does not offer it — nor does the
 * server accept it from a request that names it anyway.
 */

class AddableBlockHost extends Component
{
    use WithForms;

    public bool $onlyLocked = false;

    /** @var array<string, mixed> */
    public array $data = [
        'blocks' => [
            ['type' => 'locked', 'data' => ['note' => 'Kept']],
        ],
    ];

    public function form(Form $form): Form
    {
        $blocks = [Block::make('locked')->addable(false)->schema([TextInput::make('note')])];

        if (! $this->onlyLocked) {
            $blocks[] = Block::make('text')->schema([TextInput::make('body')]);
        }

        return $form
            ->statePath('data')
            ->schema([Builder::make('blocks')->blocks($blocks)]);
    }

    public function render(): string
    {
        return '<div>{{ $this->form }}</div>';
    }
}

it('leaves an unaddable block out of the picker and still renders its items', function () {
    $html = Livewire::test(AddableBlockHost::class)->html();

    expect($html)->toContain('data-testid="form-builder-data.blocks-add-text"')
        ->and($html)->not->toContain('data-testid="form-builder-data.blocks-add-locked"')
        ->and($html)->toContain('data.blocks.0.data.note');
});

it('refuses to add an unaddable block on the server', function () {
    Livewire::test(AddableBlockHost::class)
        ->call('addBuilderItem', 'data.blocks', 'locked')
        ->assertSet('data.blocks', [['type' => 'locked', 'data' => ['note' => 'Kept']]])
        ->call('addBuilderItem', 'data.blocks', 'text')
        ->assertCount('data.blocks', 2);
});

it('shows no add button when no block can be added', function () {
    $html = Livewire::test(AddableBlockHost::class, ['onlyLocked' => true])->html();

    expect($html)->not->toContain('data-testid="form-builder-data.blocks-add"');
});

it('offers every block by default', function () {
    $builder = Builder::make('blocks')->blocks([Block::make('a'), Block::make('b')->addable(false), Block::make('c')]);

    expect(array_map(fn (Block $block): string => $block->getName(), $builder->getAddableBlocks()))->toBe(['a', 'c'])
        ->and(Block::make('d')->isAddable())->toBeTrue();
});
