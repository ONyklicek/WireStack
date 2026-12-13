<?php

declare(strict_types=1);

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
 * A field inside a Builder's block is reached by the server the way any
 * field is — by its state path. The block that holds it is named by the row's
 * stored `type`, so every endpoint that walks into a row (a select's search, a
 * field action, an afterStateUpdated, a nested Builder's add/clone/move/remove)
 * has to read that type first; without it the walk found an empty schema and
 * the buttons rendered and did nothing.
 */

class BuilderItemEndpointsHost extends Component
{
    use WithForms;

    /** @var array<string, mixed> */
    public array $data = [
        'blocks' => [
            ['type' => 'button', 'data' => ['label' => 'Go', 'document' => null]],
            ['type' => 'group', 'data' => ['_children' => [
                ['type' => 'text', 'data' => ['body' => 'A']],
                ['type' => 'text', 'data' => ['body' => 'B']],
            ]]],
        ],
    ];

    public function form(Form $form): Form
    {
        return $form
            ->statePath('data')
            ->schema([
                Builder::make('blocks')
                    ->reorderable()
                    ->cloneable()
                    ->blocks([
                        Block::make('button')->schema([
                            TextInput::make('label')->default('Click'),
                            Select::make('document')
                                ->searchable()
                                ->getSearchResultsUsing(fn (string $search): array => ['01hx' => "Document {$search}"]),
                        ]),
                        Block::make('group')->schema([
                            Builder::make('_children')
                                ->reorderable()
                                ->cloneable()
                                ->blocks([
                                    Block::make('text')->schema([
                                        TextInput::make('body')->default('Fresh'),
                                    ]),
                                ]),
                        ]),
                    ]),
            ]);
    }

    public function render(): string
    {
        return '<div>{{ $this->form }}</div>';
    }
}

/** @return list<string> */
function childBodies(mixed $page): array
{
    return array_map(
        fn (array $item): string => (string) ($item['data']['body'] ?? ''),
        $page->get('data.blocks.1.data._children'),
    );
}

it('searches a select inside a block', function () {
    $page = Livewire::test(BuilderItemEndpointsHost::class);

    expect($page->instance()->searchSelectOptions('data.blocks.0.data.document', 'Q'))
        ->toBe(['01hx' => 'Document Q']);
});

it('finds the field of a block by its path', function () {
    $form = Livewire::test(BuilderItemEndpointsHost::class)->instance()->form;

    expect($form->findShownComponentByStatePath('data.blocks.0.data.document'))->toBeInstanceOf(Select::class)
        ->and($form->findShownComponentByStatePath('data.blocks.1.data._children.0.data.body'))->toBeInstanceOf(TextInput::class);
});

it('adds, clones, moves and removes rows of a Builder nested in a block', function () {
    $page = Livewire::test(BuilderItemEndpointsHost::class)
        ->call('addBuilderItem', 'data.blocks.1.data._children', 'text');

    expect(childBodies($page))->toBe(['A', 'B', 'Fresh']);

    $page->call('cloneRepeaterItem', 'data.blocks.1.data._children', 0);
    expect(childBodies($page))->toBe(['A', 'A', 'B', 'Fresh']);

    $page->call('moveRepeaterItem', 'data.blocks.1.data._children', 3, 0);
    expect(childBodies($page))->toBe(['Fresh', 'A', 'A', 'B']);

    $page->call('removeRepeaterItem', 'data.blocks.1.data._children', 1);
    expect(childBodies($page))->toBe(['Fresh', 'A', 'B']);
});

it('starts a new block from that block\'s declared defaults', function () {
    $page = Livewire::test(BuilderItemEndpointsHost::class)
        ->call('addBuilderItem', 'data.blocks', 'button');

    expect($page->get('data.blocks.2'))->toMatchArray(['type' => 'button'])
        ->and($page->get('data.blocks.2.data.label'))->toBe('Click');
});

it('reaches nothing through a row whose type no block declares', function () {
    $page = Livewire::test(BuilderItemEndpointsHost::class)
        ->set('data.blocks.0.type', 'forged');

    expect($page->instance()->searchSelectOptions('data.blocks.0.data.document', 'Q'))->toBe([])
        ->and($page->instance()->form->findShownComponentByStatePath('data.blocks.0.data.document'))->toBeNull();

    // A nested Builder behind a forged type is no Builder either.
    $page->set('data.blocks.1.type', 'button')
        ->call('addBuilderItem', 'data.blocks.1.data._children', 'text');

    expect($page->get('data.blocks.1.data._children'))->toHaveCount(2);
});

it('still gives every row of a plain repeater the one schema', function () {
    $repeater = Repeater::make('rows')->schema([TextInput::make('title')]);
    $repeater->statePath('data');

    expect($repeater->getItemSchemaFor(3, null))->toHaveCount(1)
        ->and($repeater->getItemSchemaFor(3, null)[0]->getStatePath())->toBe('data.rows.3.title');
});
