<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Livewire\Component;
use Livewire\Livewire;
use NyonCode\WireSortable\Concerns\WithSortable;
use NyonCode\WireSortable\Models\ReorderableColumnOrder;
use NyonCode\WireTable\Columns\TextColumn;
use NyonCode\WireTable\Concerns\WithTable;
use NyonCode\WireTable\Table;

/*
 * The column order a user saved, everywhere the table is drawn — and only
 * names the table defines, whatever the browser sends.
 *
 * The saved order used to be applied by the wrapper view alone, by handing the
 * table its columns back in the user's order just before it rendered. The rows
 * are an island, though: a sort, a page change or a cell save renders the data
 * region on its own, from a table built fresh for that request, which never
 * passed through the wrapper. So the header and the body went back to the
 * declared order on the first click after a reorder.
 */
class RciTask extends Model
{
    protected $table = 'rci_tasks';

    protected $guarded = [];

    public $timestamps = false;
}

class RciHost extends Component
{
    use WithSortable;
    use WithTable;

    public function table(Table $table): Table
    {
        return $table
            ->model(RciTask::class)
            ->columnReorderable()
            ->columns([
                TextColumn::make('title'),
                TextColumn::make('status'),
                TextColumn::make('due_at'),
            ]);
    }

    protected function getReorderableUserId(): int|string|null
    {
        return 7;
    }

    protected function getReorderableTableIdentifier(): string
    {
        return 'rci-tasks';
    }

    public function render()
    {
        return $this->getTableProperty();
    }

    /** What a request that renders only the data-region island would build. */
    public function freshColumnNames(): array
    {
        $this->tableInstance = null;

        return array_map(fn ($column) => $column->getName(), $this->getTable()->getColumns());
    }
}

beforeEach(function () {
    Schema::create('rci_tasks', function (Blueprint $t) {
        $t->id();
        $t->string('title')->nullable();
        $t->string('status')->nullable();
        $t->string('due_at')->nullable();
    });
});

afterEach(fn () => Schema::dropIfExists('rci_tasks'));

it('builds the table in the saved order, not only when the wrapper renders', function () {
    ReorderableColumnOrder::saveOrder(7, RciTask::class, 'rci-tasks', ['due_at', 'title', 'status']);

    $component = Livewire::test(RciHost::class)->instance();

    expect($component->freshColumnNames())->toBe(['due_at', 'title', 'status']);
});

it('renders the new order in the same request that saves it', function () {
    $component = Livewire::test(RciHost::class)
        ->call('reorderColumns', ['status', 'due_at', 'title'])
        ->instance();

    expect(array_map(fn ($c) => $c->getName(), $component->getTable()->getColumns()))
        ->toBe(['status', 'due_at', 'title']);
});

it('goes back to the declared order in the same request that resets it', function () {
    ReorderableColumnOrder::saveOrder(7, RciTask::class, 'rci-tasks', ['due_at', 'title', 'status']);

    $component = Livewire::test(RciHost::class)->call('resetColumnOrder')->instance();

    expect(array_map(fn ($c) => $c->getName(), $component->getTable()->getColumns()))
        ->toBe(['title', 'status', 'due_at']);
});

it('keeps a column that is not in the header where it was', function () {
    // The header only shows visible columns, so a toggled-off column is not in
    // the list the browser sends. It used to drop out of the saved order and
    // come back at the end when it was shown again.
    Livewire::test(RciHost::class)->call('reorderColumns', ['due_at', 'title']);

    expect(ReorderableColumnOrder::getOrder(7, RciTask::class, 'rci-tasks'))
        ->toBe(['due_at', 'status', 'title']);
});

it('refuses a column list that is not a list of names', function (array $order) {
    Livewire::test(RciHost::class)->call('reorderColumns', $order)->assertOk();

    expect(ReorderableColumnOrder::query()->count())->toBe(0);
})->with([
    'integers' => [[1, 2]],
    'nested arrays' => [[['title'], ['status']]],
]);

it('ignores junk in the stored order rather than throwing', function () {
    $component = Livewire::test(RciHost::class)
        ->set('reorderableColumnOrder', [['title'], 7, 'status', 'title'])
        ->assertOk()
        ->instance();

    expect(array_map(fn ($c) => $c->getName(), $component->getReorderableColumns()))
        ->toBe(['status', 'title', 'due_at']);
});
