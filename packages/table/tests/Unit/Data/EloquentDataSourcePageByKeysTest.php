<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use NyonCode\WireCore\Core\Data\PagingRequest;
use NyonCode\WireCore\Core\Query\QueryPlan;
use NyonCode\WireTable\Data\EloquentDataSource;

/**
 * A page of a table with rollup columns is picked by key, then loaded.
 *
 * A rollup column is a correlated subquery in the select list, evaluated for
 * every row the database walks past on its way to the page — page 2,000 of an
 * unindexed sort paid it for 50,000 rows. The page is now chosen on a query
 * that selects only the key, and the 25 rows loaded after. These tests hold
 * the two answers to each other: every page, both directions, heavy ties, both
 * paginators — and the same SQL as before wherever the order is not provably
 * total.
 */
class PbkOrder extends Model
{
    protected $table = 'pbk_orders';

    protected $guarded = [];

    public $timestamps = false;

    public function lines(): HasMany
    {
        return $this->hasMany(PbkLine::class, 'order_id');
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(PbkCustomer::class, 'customer_id');
    }
}

class PbkLine extends Model
{
    protected $table = 'pbk_lines';

    protected $guarded = [];

    public $timestamps = false;
}

class PbkCustomer extends Model
{
    protected $table = 'pbk_customers';

    protected $guarded = [];

    public $timestamps = false;
}

beforeEach(function () {
    Schema::create('pbk_customers', function (Blueprint $t) {
        $t->id();
        $t->string('name');
    });
    Schema::create('pbk_orders', function (Blueprint $t) {
        $t->id();
        $t->foreignId('customer_id');
        $t->integer('score')->nullable();
        $t->string('status');
    });
    Schema::create('pbk_lines', function (Blueprint $t) {
        $t->id();
        $t->foreignId('order_id');
        $t->integer('amount');
    });

    foreach (range(1, 4) as $c) {
        PbkCustomer::create(['name' => "C{$c}"]);
    }

    // 47 orders over 5 scores and a NULL: every score is a long run of ties.
    foreach (range(1, 47) as $i) {
        $order = PbkOrder::create([
            'customer_id' => ($i % 4) + 1,
            'score' => $i % 6 === 0 ? null : $i % 5,
            'status' => $i % 3 === 0 ? 'paid' : 'open',
        ]);

        foreach (range(1, $i % 4) as $n) {
            PbkLine::create(['order_id' => $order->id, 'amount' => $n * $i]);
        }
    }
});

afterEach(function () {
    Schema::dropIfExists('pbk_lines');
    Schema::dropIfExists('pbk_orders');
    Schema::dropIfExists('pbk_customers');
});

function pbkQuery(string $direction): Builder
{
    return PbkOrder::query()
        ->with('customer')
        ->withCount('lines')
        ->withSum('lines', 'amount')
        ->where('status', '!=', 'void')
        ->orderBy('pbk_orders.score', $direction)
        ->orderBy('pbk_orders.id', $direction);
}

/** What a paginator says, down to every attribute and loaded relation of every row. */
function pbkPage(mixed $page): array
{
    return [
        'class' => $page::class,
        'rows' => array_map(fn (PbkOrder $o) => [$o->getAttributes(), $o->customer?->getAttributes()], $page->items()),
        'meta' => array_diff_key($page->toArray(), ['data' => true]),
    ];
}

it('loads the same rows in the same order as one query, on every page', function (string $direction, string $mode) {
    foreach (range(1, 6) as $number) {
        $paging = $mode === 'simple' ? PagingRequest::simple(10, $number) : PagingRequest::lengthAware(10, $number);
        $expected = $mode === 'simple'
            ? pbkQuery($direction)->simplePaginate(10, ['*'], 'page', $number)
            : pbkQuery($direction)->paginate(10, ['*'], 'page', $number);

        DB::enableQueryLog();
        DB::flushQueryLog();
        $actual = (new EloquentDataSource(pbkQuery($direction)))->paginate(new QueryPlan, $paging);
        $log = array_column(DB::getQueryLog(), 'query');
        DB::disableQueryLog();

        expect(pbkPage($actual))->toBe(pbkPage($expected));

        // …and it was the key query that walked the table.
        expect(collect($log)->contains(fn (string $sql) => str_starts_with($sql, 'select "pbk_orders"."id" from "pbk_orders"')))->toBeTrue();
    }
})->with(['asc', 'desc'])->with(['length-aware', 'simple']);

it('leaves the builder as Eloquent paginate leaves it', function () {
    $expected = pbkQuery('asc');
    $expected->paginate(10, ['*'], 'page', 3);

    $query = pbkQuery('asc');
    (new EloquentDataSource($query))->paginate(new QueryPlan, PagingRequest::lengthAware(10, 3));

    expect($query->toSql())->toBe($expected->toSql())
        ->and($query->getBindings())->toBe($expected->getBindings());
});

it('pages in one query when the order is not total', function (string $shape) {
    $query = PbkOrder::query()->withCount('lines');

    match ($shape) {
        'no key tie-break' => $query->orderBy('pbk_orders.score'),
        'a select alias' => $query->orderBy('lines_count')->orderBy('pbk_orders.id'),
        'no order' => null,
        'a join' => $query->join('pbk_customers', 'pbk_customers.id', '=', 'pbk_orders.customer_id')->orderBy('pbk_orders.id'),
        'a raw order' => $query->orderByRaw('score is null')->orderBy('pbk_orders.id'),
    };

    DB::enableQueryLog();
    DB::flushQueryLog();
    (new EloquentDataSource($query))->paginate(new QueryPlan, PagingRequest::lengthAware(10, 2));
    $log = array_column(DB::getQueryLog(), 'query');
    DB::disableQueryLog();

    expect($log)->toHaveCount(2)
        ->and($log[1])->toContain('(select count(*)');
})->with(['no key tie-break', 'a select alias', 'no order', 'a join', 'a raw order']);

it('pages in one query without a rollup column', function () {
    DB::enableQueryLog();
    DB::flushQueryLog();
    (new EloquentDataSource(PbkOrder::query()->orderBy('pbk_orders.id')))->paginate(new QueryPlan, PagingRequest::lengthAware(10, 2));
    $log = array_column(DB::getQueryLog(), 'query');
    DB::disableQueryLog();

    expect($log)->toHaveCount(2);
});

it('answers an empty page and a page past the end like Eloquent', function () {
    foreach ([fn (Builder $q) => $q->where('status', 'void'), fn (Builder $q) => $q] as $narrow) {
        foreach ([1, 99] as $number) {
            $expected = $narrow(pbkQuery('asc'))->paginate(10, ['*'], 'page', $number);
            $actual = (new EloquentDataSource($narrow(pbkQuery('asc'))))->paginate(new QueryPlan, PagingRequest::lengthAware(10, $number));

            expect(pbkPage($actual))->toBe(pbkPage($expected))
                ->and($actual->getCollection()::class)->toBe($expected->getCollection()::class);
        }
    }
});
