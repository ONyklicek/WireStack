<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Livewire\Component;
use Livewire\Livewire;
use NyonCode\WireCore\Core\Query\RelationSortSubquery;
use NyonCode\WireTable\Columns\TextColumn;
use NyonCode\WireTable\Concerns\WithTable;
use NyonCode\WireTable\Table;

/*
 * A relation sort joins the related table — and that join belongs to the
 * ORDER BY only.
 *
 * 1. The count for the paginator and the footer's totals ran with the sort's
 *    LEFT JOIN in them: correct for a belongsTo, but a join per COUNT and per
 *    aggregate that changes nothing.
 * 2. A hasOne picked by `latestOfMany()` (or a hasOne that is in truth one of
 *    many) was joined as a plain LEFT JOIN on the foreign key: an order with two
 *    payments came back twice, the total counted it twice, the sum doubled it.
 */
class RsjCustomer extends Model
{
    protected $table = 'rsj_customers';

    protected $guarded = [];

    public $timestamps = false;
}

class RsjPayment extends Model
{
    protected $table = 'rsj_payments';

    protected $guarded = [];

    public $timestamps = false;
}

class RsjOrder extends Model
{
    protected $table = 'rsj_orders';

    protected $guarded = [];

    public $timestamps = false;

    public function customer(): BelongsTo
    {
        return $this->belongsTo(RsjCustomer::class, 'customer_id');
    }

    public function latestPayment(): HasOne
    {
        return $this->hasOne(RsjPayment::class, 'order_id')->latestOfMany();
    }

    /** A hasOne that is, in the data, one of many. */
    public function anyPayment(): HasOne
    {
        return $this->hasOne(RsjPayment::class, 'order_id');
    }
}

class RsjHost extends Component
{
    use WithTable;

    public static string $sort = 'customer.name';

    public function table(Table $table): Table
    {
        return $table
            ->model(RsjOrder::class)
            ->defaultSort(static::$sort)
            ->paginated()
            ->perPage(10)
            ->columns([
                TextColumn::make('number'),
                TextColumn::make('total')->summarizeSum(),
                TextColumn::make('customer.name')->sortable(),
                TextColumn::make('latestPayment.amount')->sortable(),
                TextColumn::make('anyPayment.amount')->sortable(),
            ]);
    }

    public function render()
    {
        return $this->getTableProperty();
    }
}

beforeEach(function () {
    Schema::create('rsj_customers', function (Blueprint $t) {
        $t->id();
        $t->string('name');
    });
    Schema::create('rsj_orders', function (Blueprint $t) {
        $t->id();
        $t->string('number');
        $t->unsignedInteger('total');
        $t->foreignId('customer_id');
    });
    Schema::create('rsj_payments', function (Blueprint $t) {
        $t->id();
        $t->foreignId('order_id');
        $t->unsignedInteger('amount');
    });

    RsjCustomer::insert([['id' => 1, 'name' => 'Beta'], ['id' => 2, 'name' => 'Alfa']]);
    RsjOrder::insert([
        ['id' => 1, 'number' => 'O-1', 'total' => 100, 'customer_id' => 1],
        ['id' => 2, 'number' => 'O-2', 'total' => 200, 'customer_id' => 2],
        ['id' => 3, 'number' => 'O-3', 'total' => 300, 'customer_id' => 1],
    ]);
    // O-1 paid twice (the later payment is the latest), O-2 once, O-3 never.
    RsjPayment::insert([
        ['id' => 1, 'order_id' => 1, 'amount' => 40],
        ['id' => 2, 'order_id' => 1, 'amount' => 60],
        ['id' => 3, 'order_id' => 2, 'amount' => 200],
    ]);

    RsjHost::$sort = 'customer.name';
});

afterEach(function () {
    Schema::dropIfExists('rsj_payments');
    Schema::dropIfExists('rsj_orders');
    Schema::dropIfExists('rsj_customers');
});

/** @return array{numbers: list<string>, total: int, sum: mixed, aggregateSql: list<string>} */
function rsjRun(string $sort): array
{
    RsjHost::$sort = $sort;

    // Rendered once, so the queries below are the ones a request runs.
    Livewire::test(RsjHost::class)->assertOk();

    $host = new RsjHost;
    $host->mountWithTable();

    $aggregateSql = [];
    DB::listen(function ($query) use (&$aggregateSql) {
        $sql = strtolower($query->sql);
        if (str_contains($sql, 'count(') || str_contains($sql, 'sum(')) {
            $aggregateSql[] = $sql;
        }
    });

    $page = $host->getTableRecords();
    $summaries = $host->computeTableSummaries('query');

    return [
        'numbers' => collect($page->items())->pluck('number')->all(),
        'total' => $page->total(),
        'sum' => data_get($summaries, 'total.0.value'),
        'aggregateSql' => $aggregateSql,
    ];
}

it('counts and sums without the join a belongsTo sort adds', function () {
    $run = rsjRun('customer.name');

    expect($run['numbers'])->toBe(['O-2', 'O-1', 'O-3'])   // Alfa, then Beta by key
        ->and($run['total'])->toBe(3)
        ->and((int) $run['sum'])->toBe(600)
        ->and($run['aggregateSql'])->not->toBeEmpty();

    foreach ($run['aggregateSql'] as $sql) {
        expect($sql)->not->toContain('join');
    }
});

it('lists an order with two payments once when sorted by its latest payment', function () {
    $run = rsjRun('latestPayment.amount');

    expect($run['numbers'])->toHaveCount(3)
        ->and(array_unique($run['numbers']))->toHaveCount(3)
        ->and($run['total'])->toBe(3)
        ->and((int) $run['sum'])->toBe(600);

    // Sorted by the latest payment: 60, 200, and none, which is NULL — first
    // ascending on SQLite and MySQL, last on PostgreSQL. That is the engine's call.
    $expected = DB::connection()->getDriverName() === 'pgsql'
        ? ['O-1', 'O-2', 'O-3']
        : ['O-3', 'O-1', 'O-2'];

    expect($run['numbers'])->toBe($expected);
});

it('lists an order once when a hasOne sort finds several related rows', function () {
    $run = rsjRun('anyPayment.amount');

    expect($run['numbers'])->toHaveCount(3)
        ->and(array_unique($run['numbers']))->toHaveCount(3)
        ->and($run['total'])->toBe(3)
        ->and((int) $run['sum'])->toBe(600);
});

// ─── What the subquery cannot be built for ───────────────────────────────────

class RsjNode extends Model
{
    protected $table = 'rsj_nodes';

    protected $guarded = [];

    public $timestamps = false;

    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    public function children(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id');
    }

    public function notARelation(): string
    {
        return 'no';
    }
}

it('reads a relation to the same table under the alias Eloquent gives it', function () {
    Schema::create('rsj_nodes', function (Blueprint $t) {
        $t->id();
        $t->string('name');
        $t->foreignId('parent_id')->nullable();
    });
    RsjNode::insert([
        ['id' => 1, 'name' => 'root-z', 'parent_id' => null],
        ['id' => 2, 'name' => 'b', 'parent_id' => 3],
        ['id' => 3, 'name' => 'root-a', 'parent_id' => null],
        ['id' => 4, 'name' => 'c', 'parent_id' => 1],
    ]);

    $sub = (new RelationSortSubquery)->build(RsjNode::class, ['parent'], 'name');
    $names = RsjNode::query()->whereNotNull('parent_id')
        ->orderByRaw('('.$sub->toSql().') asc', $sub->getBindings())
        ->pluck('name')->all();

    expect($sub->toSql())->toContain(' as ')
        ->and($names)->toBe(['b', 'c']);           // parents root-a, root-z

    Schema::dropIfExists('rsj_nodes');
});

it('builds nothing for a path it cannot read one value from', function () {
    $build = fn (string $model, array $path) => (new RelationSortSubquery)->build($model, $path, 'name');

    expect($build(RsjNode::class, []))->toBeNull()
        ->and($build('App\\Models\\Nowhere', ['parent']))->toBeNull()
        ->and($build(RsjNode::class, ['missing']))->toBeNull()
        ->and($build(RsjNode::class, ['notARelation']))->toBeNull()
        ->and($build(RsjNode::class, ['children']))->toBeNull()
        ->and($build(RsjNode::class, ['parent', 'children']))->toBeNull();
});
