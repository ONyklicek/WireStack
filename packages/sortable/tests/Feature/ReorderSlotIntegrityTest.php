<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use NyonCode\WireSortable\Concerns\WithSortable;
use NyonCode\WireTable\Table;

/*
 * What a drop may never do to the rows it was not sent.
 *
 * The client sends the moved slice, not the table, and the server hands the
 * slice's own order values back out among its rows. That is only sound while
 * those values ARE a set of slots: when the slice carries a null or a value it
 * shares with another row, there is nothing to redistribute. The fallback used
 * to be the slice's own `1..n` — which, for a slice in the middle of the table,
 * stamps the top of the table's positions onto rows that are not at the top,
 * straight over the rows that are.
 */
class RsiTask extends Model
{
    protected $table = 'rsi_tasks';

    protected $guarded = [];

    public $timestamps = false;
}

class RsiHost
{
    use WithSortable;

    public mixed $cachedRecords = null;

    public bool $allow = true;

    /** @var array<int, mixed> */
    public array $seen = [];

    public function __construct(bool $reordering = true)
    {
        $this->isReordering = $reordering;
    }

    public function getTable(): Table
    {
        return Table::make()
            ->query(RsiTask::where('team', 'alpha'))
            ->reorderable('sort_order');
    }

    protected function canReorder(array $items): bool
    {
        $this->seen = $items;

        return $this->allow;
    }
}

/** @param  array<int, int|null>  $orders  id => sort_order */
function rsiSeed(array $orders, string $team = 'alpha'): void
{
    foreach ($orders as $id => $order) {
        RsiTask::insert(['id' => $id, 'team' => $team, 'sort_order' => $order]);
    }
}

/** The ids as the reorder-mode list shows them: by the order column, then by key. */
function rsiVisualOrder(string $team = 'alpha'): array
{
    return RsiTask::where('team', $team)->orderBy('sort_order')->orderBy('id')->pluck('id')->all();
}

function rsiOrders(): array
{
    return RsiTask::query()->orderBy('id')->pluck('sort_order', 'id')->all();
}

beforeEach(function () {
    Schema::create('rsi_tasks', function (Blueprint $t) {
        $t->id();
        $t->string('team')->default('alpha');
        $t->integer('sort_order')->nullable();
    });
});

afterEach(fn () => Schema::dropIfExists('rsi_tasks'));

// ── Unusable slots ──────────────────────────────────────────

it('never renumbers a mid-table slice to the top when its slots collide', function () {
    // [1,2,3,0,0,6]: rows 4 and 5 share 0 and therefore sit at the top of the
    // list. Swapping them used to write them 2 and 1 — colliding with rows 1
    // and 2 and dragging those two along with them.
    rsiSeed([1 => 1, 2 => 2, 3 => 3, 4 => 0, 5 => 0, 6 => 6]);

    expect(rsiVisualOrder())->toBe([4, 5, 1, 2, 3, 6]);

    (new RsiHost)->reorderRows([
        ['value' => 5, 'order' => 1],
        ['value' => 4, 'order' => 2],
    ]);

    $orders = rsiOrders();

    expect(rsiVisualOrder())->toBe([5, 4, 1, 2, 3, 6])
        ->and(array_unique($orders))->toHaveCount(6);
});

it('keeps every other row in place when a null slot forces a renumber', function () {
    rsiSeed([1 => 10, 2 => 20, 3 => null, 4 => 40, 5 => 50]);

    $before = rsiVisualOrder();
    $position = array_search(3, $before, true);

    // Swap row 3 with a neighbour. Where an empty value sorts is the
    // database's call — first on SQLite and MySQL, last on PostgreSQL — so the
    // neighbour is the next row, or the previous one when row 3 is last.
    $first = $position + 1 < count($before) ? $position : $position - 1;
    $after = $before;
    [$after[$first], $after[$first + 1]] = [$after[$first + 1], $after[$first]];

    (new RsiHost)->reorderRows(array_map(
        fn (int $id, int $i) => ['value' => $id, 'order' => $i + 1],
        [$after[$first], $after[$first + 1]],
        [$first, $first + 1],
    ));

    expect(rsiVisualOrder())->toBe($after)
        ->and(array_filter(rsiOrders(), fn ($v) => $v === null))->toBe([]);
});

it('treats a slot shared with a row outside the slice as unusable', function () {
    // Rows 3 and 4 tie on 20 and show in key order. Row 2 dragged above row 4
    // sends the slice [2, 4] — slots 30 and 20, distinct on their own. Handing
    // them back out puts row 2 on 20, beside row 3, and the tie is then broken
    // by key: row 2 lands above row 3, where nobody dropped it.
    rsiSeed([1 => 10, 2 => 30, 3 => 20, 4 => 20]);

    expect(rsiVisualOrder())->toBe([1, 3, 4, 2]);

    (new RsiHost)->reorderRows([
        ['value' => 2, 'order' => 3],
        ['value' => 4, 'order' => 4],
    ]);

    expect(rsiVisualOrder())->toBe([1, 3, 2, 4])
        ->and(array_unique(rsiOrders()))->toHaveCount(4);
});

it('renumbers inside the table scope only', function () {
    rsiSeed([1 => 1, 2 => 1, 3 => 1]);
    rsiSeed([7 => 1, 8 => 2], 'beta');

    (new RsiHost)->reorderRows([
        ['value' => 3, 'order' => 1],
        ['value' => 1, 'order' => 2],
        ['value' => 2, 'order' => 3],
    ]);

    expect(rsiVisualOrder())->toBe([3, 1, 2])
        ->and(RsiTask::find(7)->sort_order)->toBe(1)
        ->and(RsiTask::find(8)->sort_order)->toBe(2);
});

it('still redistributes in place when the slots are clean', function () {
    rsiSeed([1 => 10, 2 => 20, 3 => 30, 4 => 40]);

    (new RsiHost)->reorderRows([
        ['value' => 3, 'order' => 2],
        ['value' => 2, 'order' => 3],
    ]);

    expect(rsiOrders())->toBe([1 => 10, 2 => 30, 3 => 20, 4 => 40]);
});

// ── The payload ─────────────────────────────────────────────

it('counts a key sent twice once', function () {
    rsiSeed([1 => 10, 2 => 20, 3 => 30]);

    (new RsiHost)->reorderRows([
        ['value' => 2, 'order' => 1],
        ['value' => '2', 'order' => 2],
        ['value' => 1, 'order' => 3],
    ]);

    expect(rsiOrders())->toBe([1 => 20, 2 => 10, 3 => 30]);
});

it('rejects a malformed payload without writing anything', function (array $items) {
    rsiSeed([1 => 10, 2 => 20]);

    $host = new RsiHost;
    $host->reorderRows($items);

    expect(rsiOrders())->toBe([1 => 10, 2 => 20])
        ->and($host->seen)->toBe([]);
})->with([
    'a scalar item' => [[['value' => 2, 'order' => 1], 'junk']],
    'an array as a key' => [[['value' => [2, 1], 'order' => 1], ['value' => 1, 'order' => 2]]],
    'an item without a key' => [[['order' => 1], ['value' => 1, 'order' => 2]]],
    'a boolean key' => [[['value' => true, 'order' => 1], ['value' => 1, 'order' => 2]]],
]);

it('writes nothing when canReorder() refuses', function () {
    rsiSeed([1 => 10, 2 => 20]);

    $host = new RsiHost;
    $host->allow = false;
    $host->reorderRows([['value' => 2, 'order' => 1], ['value' => 1, 'order' => 2]]);

    expect(rsiOrders())->toBe([1 => 10, 2 => 20])
        ->and($host->seen)->toHaveCount(2);
});

it('writes nothing while the table is not in reorder mode', function () {
    rsiSeed([1 => 10, 2 => 20]);

    $host = new RsiHost(reordering: false);
    $host->reorderRows([['value' => 2, 'order' => 1], ['value' => 1, 'order' => 2]]);

    expect(rsiOrders())->toBe([1 => 10, 2 => 20])
        ->and($host->seen)->toBe([]);
});

it('reads the slots inside the write transaction, under a row lock', function () {
    rsiSeed([1 => 10, 2 => 20]);

    $reads = [];
    DB::listen(function ($query) use (&$reads) {
        $reads[] = [DB::transactionLevel(), $query->sql];
    });

    (new RsiHost)->reorderRows([['value' => 2, 'order' => 1], ['value' => 1, 'order' => 2]]);

    $selects = array_values(array_filter($reads, fn ($r) => str_starts_with(strtolower($r[1]), 'select')));

    expect($selects)->not->toBeEmpty()
        ->and(array_column($selects, 0))->each->toBeGreaterThan(0);
});
