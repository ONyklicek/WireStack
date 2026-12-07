<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use NyonCode\WireSortable\Actions\ReorderRows;
use NyonCode\WireSortable\Concerns\WithSortable;
use NyonCode\WireSortable\SortableTable;
use NyonCode\WireSortable\Support\OrderWriter;
use NyonCode\WireTable\Table;

/*
 * The edges of a reorder: nothing to write, and a host that composes the
 * sortable trait without the table runtime around it.
 */

class RecTask extends Model
{
    protected $table = 'rec_tasks';

    protected $guarded = [];

    public $timestamps = false;
}

/** WithSortable on its own: no buildTableQuery(), so the bare table query is fetched. */
class RecBareHost
{
    use WithSortable;

    public mixed $cachedRecords = null;

    protected string $wireTableClass = Table::class;

    public function __construct()
    {
        $this->isReordering = true;
    }

    public function getTable(): Table
    {
        return SortableTable::make()
            ->query(RecTask::query()->where('team_id', 1))
            ->reorderable('sort_order');
    }

    public function fetch(): mixed
    {
        return $this->interceptTableRecords();
    }
}

beforeEach(function () {
    Schema::create('rec_tasks', function (Blueprint $t) {
        $t->id();
        $t->unsignedBigInteger('team_id');
        $t->integer('sort_order');
    });

    RecTask::insert([
        ['id' => 1, 'team_id' => 1, 'sort_order' => 2],
        ['id' => 2, 'team_id' => 1, 'sort_order' => 1],
        ['id' => 3, 'team_id' => 2, 'sort_order' => 0],
    ]);
});

afterEach(fn () => Schema::dropIfExists('rec_tasks'));

it('fetches a bare host from the table query, in drag order and inside its scope', function () {
    expect((new RecBareHost)->fetch()->pluck('id')->all())->toBe([2, 1]);
});

it('writes nothing for a drop that carries no keys', function () {
    $statements = 0;
    DB::listen(function () use (&$statements): void {
        $statements++;
    });

    app(ReorderRows::class)->execute(RecTask::query(), 'sort_order', 'id', []);
    app(OrderWriter::class)->write(RecTask::query(), 'sort_order', 'id', []);

    expect($statements)->toBe(0)
        ->and(RecTask::query()->orderBy('id')->pluck('sort_order')->all())->toBe([2, 1, 0]);
});
