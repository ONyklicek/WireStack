<?php

declare(strict_types=1);

use Illuminate\Support\Str;
use Livewire\Component;
use Livewire\Livewire;
use NyonCode\WireCore\Foundation\Schema\Section;
use NyonCode\WireForms\Components\Block;
use NyonCode\WireForms\Components\Builder;
use NyonCode\WireForms\Components\Hidden;
use NyonCode\WireForms\Components\Repeater;
use NyonCode\WireForms\Components\TextInput;
use NyonCode\WireForms\Exceptions\FormConfigurationException;
use NyonCode\WireForms\Forms\Form;
use NyonCode\WireForms\Forms\WithForms;
use NyonCode\WireForms\Support\RepeaterItemCloner;

/**
 * What a duplicated item does not share with its original: the fields its
 * container resets, what its `cloneUsing()` rewrites, and its stable key — on
 * the copied item and on every row nested in it, each by its own container's
 * rules.
 */
class CloneResetsHost extends Component
{
    use WithForms;

    /** @var array<string, mixed> */
    public array $data = [];

    /** @var array<string, mixed> */
    public array $validated = [];

    /** @var Closure(): array<int, mixed> */
    public static Closure $schema;

    public function form(Form $form): Form
    {
        return $form->statePath('data')->schema((self::$schema)());
    }

    public function submit(): void
    {
        $this->validated = $this->form->validate();
    }

    public function render(): string
    {
        return '<div>{{ $this->form }}</div>';
    }
}

/**
 * @param  Closure(): array<int, mixed>  $schema
 * @param  array<string, mixed>  $data
 */
function cloneHost(Closure $schema, array $data): mixed
{
    CloneResetsHost::$schema = $schema;

    return Livewire::test(CloneResetsHost::class, ['data' => $data]);
}

// ─── cloneResets() ──────────────────────────────────────────────────

it('clears a reset field on the copy and leaves the original alone', function () {
    cloneHost(fn () => [
        Repeater::make('lines')->cloneable()->cloneResets(['_id'])->schema([
            Hidden::make('_id'),
            TextInput::make('label'),
        ]),
    ], ['lines' => [['_id' => 'a1', 'label' => 'First']]])
        ->call('cloneRepeaterItem', 'data.lines', 0)
        ->assertSet('data.lines.0._id', 'a1')
        ->assertSet('data.lines.1._id', null)
        ->assertSet('data.lines.1.label', 'First');
});

it('resets a field to its own default when it declares one', function () {
    cloneHost(fn () => [
        Repeater::make('lines')->cloneable()->cloneResets(['status', 'meta.ref'])->schema([
            TextInput::make('status')->default('draft'),
            TextInput::make('meta.ref'),
        ]),
    ], ['lines' => [['status' => 'sent', 'meta' => ['ref' => 'R-1', 'note' => 'kept']]]])
        ->call('cloneRepeaterItem', 'data.lines', 0)
        ->assertSet('data.lines.1.status', 'draft')
        ->assertSet('data.lines.1.meta.ref', null)
        ->assertSet('data.lines.1.meta.note', 'kept');
});

it('resets a nested repeater named in the list to no rows', function () {
    cloneHost(fn () => [
        Repeater::make('orders')->cloneable()->cloneResets(['parcels'])->schema([
            TextInput::make('name'),
            Repeater::make('parcels')->schema([TextInput::make('weight')]),
        ]),
    ], ['orders' => [['name' => 'A', 'parcels' => [['weight' => 1]]]]])
        ->call('cloneRepeaterItem', 'data.orders', 0)
        ->assertSet('data.orders.1.parcels', [])
        ->assertSet('data.orders.0.parcels.0.weight', 1);
});

it('resets the id of a builder block and of the blocks of a builder nested in it', function () {
    $section = fn () => Builder::make('content')->cloneable()->cloneResets(['_id'])->blocks([
        Block::make('section')->schema([
            Hidden::make('_id'),
            TextInput::make('title'),
            // A container in a container: the copy's nested rows follow the
            // nested builder's own resets, not the outer one's.
            Builder::make('children')->cloneResets(['_id'])->blocks([
                Block::make('text')->schema([Hidden::make('_id'), TextInput::make('body')]),
            ]),
        ]),
    ]);

    cloneHost(fn () => [$section()], ['content' => [[
        'type' => 'section',
        'data' => [
            '_id' => 's1',
            'title' => 'Intro',
            'children' => [
                ['type' => 'text', 'data' => ['_id' => 't1', 'body' => 'Hello']],
                ['type' => 'text', 'data' => ['_id' => 't2', 'body' => 'World']],
            ],
        ],
    ]]])
        ->call('cloneRepeaterItem', 'data.content', 0)
        ->assertCount('data.content', 2)
        ->assertSet('data.content.1.type', 'section')
        ->assertSet('data.content.1.data._id', null)
        ->assertSet('data.content.1.data.title', 'Intro')
        ->assertSet('data.content.1.data.children.0.data._id', null)
        ->assertSet('data.content.1.data.children.1.data._id', null)
        ->assertSet('data.content.1.data.children.1.data.body', 'World')
        // The original keeps every identifier it had.
        ->assertSet('data.content.0.data._id', 's1')
        ->assertSet('data.content.0.data.children.0.data._id', 't1');
});

it('applies a nested repeater\'s resets inside a layout of the copied block', function () {
    cloneHost(fn () => [
        Builder::make('content')->cloneable()->blocks([
            Block::make('list')->schema([
                Section::make('Rows')->schema([
                    Repeater::make('rows')->cloneResets(['_id'])->schema([Hidden::make('_id'), TextInput::make('v')]),
                ]),
            ]),
        ]),
    ], ['content' => [['type' => 'list', 'data' => ['rows' => [['_id' => 'r1', 'v' => 'x']]]]]])
        ->call('cloneRepeaterItem', 'data.content', 0)
        ->assertSet('data.content.1.data.rows.0._id', null)
        ->assertSet('data.content.1.data.rows.0.v', 'x');
});

// ─── cloneUsing() ───────────────────────────────────────────────────

it('rewrites the copy with cloneUsing, after the resets', function () {
    cloneHost(fn () => [
        Repeater::make('lines')
            ->cloneable()
            ->cloneResets(['_id'])
            ->cloneUsing(fn (array $item, int $index): array => [
                ...$item,
                '_id' => "copy-of-{$index}",
                'label' => $item['label'].' (copy)',
            ])
            ->schema([Hidden::make('_id'), TextInput::make('label')]),
    ], ['lines' => [['_id' => 'a1', 'label' => 'First']]])
        ->call('cloneRepeaterItem', 'data.lines', 0)
        ->assertSet('data.lines.1._id', 'copy-of-0')
        ->assertSet('data.lines.1.label', 'First (copy)')
        ->assertSet('data.lines.0.label', 'First');
});

it('hands a builder\'s cloneUsing the block data and its type', function () {
    cloneHost(fn () => [
        Builder::make('content')
            ->cloneable()
            ->cloneUsing(fn (array $item, ?string $type): array => [...$item, 'text' => "{$type}: {$item['text']}"])
            ->blocks([Block::make('heading')->schema([TextInput::make('text')])]),
    ], ['content' => [['type' => 'heading', 'data' => ['text' => 'Hi']]]])
        ->call('cloneRepeaterItem', 'data.content', 0)
        ->assertSet('data.content.1.type', 'heading')
        ->assertSet('data.content.1.data.text', 'heading: Hi');
});

it('refuses a cloneUsing callback that returns no array', function () {
    $repeater = Repeater::make('lines')->cloneUsing(fn (array $item) => null);

    expect(fn () => $repeater->evaluateCloneUsing(['a' => 1], 0))
        ->toThrow(FormConfigurationException::class, 'returned null, not an array');
});

it('leaves a copy alone when nothing is declared', function () {
    $repeater = Repeater::make('lines');

    expect($repeater->getCloneResets())->toBe([])
        ->and($repeater->getCloneUsing())->toBeNull()
        ->and($repeater->evaluateCloneUsing(['a' => 1], 0))->toBe(['a' => 1]);
});

// ─── Stable item keys ───────────────────────────────────────────────

it('gives a copy a new stable key and keeps the original\'s', function () {
    $test = cloneHost(fn () => [
        Repeater::make('lines')->cloneable()->stableItemKey()->schema([TextInput::make('label')]),
    ], ['lines' => [['_key' => 'k-1', 'label' => 'First']]])
        ->call('cloneRepeaterItem', 'data.lines', 0);

    $lines = $test->get('data.lines');

    expect($lines[0]['_key'])->toBe('k-1')
        ->and($lines[1]['_key'])->toBeString()->not->toBe('k-1')
        ->and(Str::isUuid($lines[1]['_key']))->toBeTrue();
});

it('gives the rows nested in a copy new stable keys too', function () {
    $test = cloneHost(fn () => [
        Builder::make('content')->cloneable()->stableItemKey()->blocks([
            Block::make('list')->schema([
                Repeater::make('rows')->stableItemKey('_id')->schema([Hidden::make('_id'), TextInput::make('v')]),
            ]),
        ]),
    ], ['content' => [['type' => 'list', 'data' => ['_key' => 'b-1', 'rows' => [['_id' => 'r-1', 'v' => 'x']]]]]])
        ->call('cloneRepeaterItem', 'data.content', 0);

    $copy = $test->get('data.content.1.data');

    expect($copy['_key'])->not->toBe('b-1')
        ->and($copy['rows'][0]['_id'])->not->toBe('r-1')
        ->and(Str::isUuid($copy['rows'][0]['_id']))->toBeTrue()
        ->and($test->get('data.content.0.data.rows.0._id'))->toBe('r-1');
});

it('keeps an item\'s stable key through a move and a reorder', function () {
    $test = cloneHost(fn () => [
        Repeater::make('lines')->reorderable()->stableItemKey()->schema([TextInput::make('label')]),
    ], ['lines' => [['label' => 'A'], ['label' => 'B'], ['label' => 'C']]])
        // Rows loaded without a key get theirs on the first change to the list.
        ->call('moveRepeaterItem', 'data.lines', 0, 2);

    $keyOf = fn (string $label): string => collect($test->get('data.lines'))->firstWhere('label', $label)['_key'];
    $a = $keyOf('A');

    $test->call('reorderRepeaterItems', 'data.lines', [2, 0, 1]);

    expect($test->get('data.lines.0.label'))->toBe('A')
        ->and($test->get('data.lines.0._key'))->toBe($a)
        ->and(Str::isUuid($a))->toBeTrue();
});

it('keys a new row and a new block when they are added', function () {
    cloneHost(fn () => [
        Repeater::make('lines')->stableItemKey()->schema([TextInput::make('label')]),
        Builder::make('content')->stableItemKey()->blocks([Block::make('heading')->schema([TextInput::make('text')])]),
    ], ['lines' => [], 'content' => []])
        ->call('addRepeaterItem', 'data.lines')
        ->call('addBuilderItem', 'data.content', 'heading')
        ->tap(function ($test): void {
            expect(Str::isUuid($test->get('data.lines.0._key')))->toBeTrue()
                ->and(Str::isUuid($test->get('data.content.0.data._key')))->toBeTrue();
        });
});

it('keys the rendered item by its stable key, and only when declared', function () {
    $html = cloneHost(fn () => [
        Repeater::make('lines')->stableItemKey()->schema([TextInput::make('label')]),
        Repeater::make('plain')->schema([TextInput::make('label')]),
        Repeater::make('rows')->table()->stableItemKey()->schema([TextInput::make('label')]),
        Builder::make('content')->stableItemKey()->blocks([Block::make('heading')->schema([TextInput::make('text')])]),
    ], [
        'lines' => [['_key' => 'line-key', 'label' => 'A']],
        'plain' => [['label' => 'B']],
        'rows' => [['_key' => 'row-key', 'label' => 'C']],
        'content' => [['type' => 'heading', 'data' => ['_key' => 'block-key', 'text' => 'D']]],
    ])->html();

    expect($html)->toContain('wire:key="repeater-data.lines-line-key"')
        ->and($html)->toContain('wire:key="repeater-data.rows-row-key"')
        ->and($html)->toContain('wire:key="builder-data.content-block-key"')
        ->and($html)->not->toContain('wire:key="repeater-data.plain');
});

it('falls back to the position for an item without a key', function () {
    $repeater = Repeater::make('lines')->stableItemKey();

    expect($repeater->getItemKey(['label' => 'A'], 3))->toBe('3')
        ->and($repeater->getItemKey(['_key' => ''], 1))->toBe('1')
        ->and($repeater->getItemKey('scalar', 2))->toBe('2')
        ->and($repeater->getItemKey(['_key' => 'k'], 0))->toBe('k')
        ->and(Repeater::make('off')->getItemKey(['_key' => 'k'], 0))->toBe('0')
        ->and($repeater->withStableItemKey('scalar'))->toBe('scalar')
        ->and(Repeater::make('off')->withStableItemKeys([['a' => 1]]))->toBe([['a' => 1]])
        ->and($repeater->stableItemKey(null)->getStableItemKey())->toBeNull();
});

it('leaves an undeclared stable key out of the validated data', function () {
    cloneHost(fn () => [
        Repeater::make('lines')->stableItemKey()->schema([TextInput::make('label')]),
        Repeater::make('kept')->stableItemKey('_id')->schema([Hidden::make('_id'), TextInput::make('label')]),
    ], ['lines' => [['_key' => 'k', 'label' => 'A']], 'kept' => [['_id' => 'i', 'label' => 'B']]])
        ->call('submit')
        ->assertSet('validated.data.lines', [['label' => 'A']])
        ->assertSet('validated.data.kept', [['_id' => 'i', 'label' => 'B']]);
});

it('copies a row that is not an array as it is', function () {
    $cloner = app(RepeaterItemCloner::class);
    $repeater = Repeater::make('tags')->cloneResets(['_id'])->stableItemKey();

    expect($cloner->clone($repeater, 'plain', 0, fn (array $components): array => []))->toBe('plain');
});
