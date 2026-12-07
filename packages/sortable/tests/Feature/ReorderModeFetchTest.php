<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Livewire\Component;
use Livewire\Livewire;
use NyonCode\WireSortable\Concerns\WithSortable;
use NyonCode\WireSortable\SortableTable;
use NyonCode\WireSortable\Support\ReorderSort;
use NyonCode\WireTable\Columns\TextColumn;
use NyonCode\WireTable\Concerns\WithTable;
use NyonCode\WireTable\Table;

/*
 * What reorder mode reads.
 *
 * It drops pagination, so without a bound it loaded the entire table into one
 * response. A drop only exchanges the slots of the rows it moved, so the first
 * N rows are exactly as safe to drag as all of them.
 */
class RmfTask extends Model
{
    protected $table = 'rmf_tasks';

    protected $guarded = [];

    public $timestamps = false;
}

class RmfHost extends Component
{
    use WithSortable;
    use WithTable;

    public function table(Table $table): Table
    {
        return $table
            ->model(RmfTask::class)
            ->alwaysReorderable('sort_order')
            ->columns([TextColumn::make('title')])
            ->defaultSort('title', 'desc');
    }

    public function render()
    {
        return $this->getTableProperty();
    }
}

beforeEach(function () {
    Schema::create('rmf_tasks', function (Blueprint $t) {
        $t->id();
        $t->string('title');
        $t->integer('sort_order');
    });

    RmfTask::insert(array_map(fn (int $i) => ['id' => $i, 'title' => 'Task '.$i, 'sort_order' => 10 - $i], range(1, 5)));
});

afterEach(fn () => Schema::dropIfExists('rmf_tasks'));

it('loads at most the configured number of rows, from the top of the order', function () {
    config()->set('wire-sortable.reorder_limit', 3);

    $records = Livewire::test(RmfHost::class)->instance()->getTableRecords();

    expect($records->pluck('id')->all())->toBe([5, 4, 3]);
});

it('loads everything when the limit is switched off', function () {
    config()->set('wire-sortable.reorder_limit', 0);

    $records = Livewire::test(RmfHost::class)->instance()->getTableRecords();

    expect($records->pluck('id')->all())->toBe([5, 4, 3, 2, 1]);
});

it('answers the forced sort in one place, for the plugin and the fetch alike', function () {
    $table = SortableTable::make()->reorderable('position');

    $reordering = new class
    {
        public function isTableReordering(): bool
        {
            return true;
        }
    };

    $idle = new class
    {
        public function isTableReordering(): bool
        {
            return false;
        }
    };

    expect(ReorderSort::column($table, $reordering))->toBe('position')
        ->and(ReorderSort::column($table, $idle))->toBeNull()
        ->and(ReorderSort::column($table, null))->toBeNull()
        ->and(ReorderSort::column($table, new stdClass))->toBeNull()
        ->and(ReorderSort::column(SortableTable::make(), $reordering))->toBeNull();
});
