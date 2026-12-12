<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use NyonCode\WireTable\Columns\Column;
use NyonCode\WireTable\Services\SummaryBatch;
use NyonCode\WireTable\Services\SummaryCalculator;

/*
 * A footer total is a total of the rows the table lists. When the table's query
 * is grouped (or has a HAVING, a DISTINCT, a UNION, a LIMIT or an OFFSET), the
 * listed rows are the query's result set, not the base table's rows — and an
 * aggregate bolted onto that query runs once per group instead of once over the
 * result. SQLite then answers with the first group's figure, MySQL and Postgres
 * with one row per group or an error. These tests compare every footer path —
 * the batched one and the per-summary one — with the total of the rows the query
 * actually returns.
 *
 * Runs on every CI database, so the numbers are compared loosely: Postgres hands
 * SUM/AVG back as numeric strings.
 */

class SrsOrder extends Model
{
    protected $table = 'srs_orders';

    protected $guarded = [];

    public $timestamps = false;
}

beforeEach(function () {
    Schema::create('srs_orders', function (Blueprint $t) {
        $t->id();
        $t->integer('customer_id');
        $t->integer('amount');
    });

    // Per customer: 1 → 30, 2 → 5, 3 → 300. Six rows, three groups.
    SrsOrder::insert([
        ['customer_id' => 1, 'amount' => 10],
        ['customer_id' => 1, 'amount' => 20],
        ['customer_id' => 2, 'amount' => 5],
        ['customer_id' => 3, 'amount' => 100],
        ['customer_id' => 3, 'amount' => 100],
        ['customer_id' => 3, 'amount' => 100],
    ]);
});

afterEach(function () {
    Schema::dropIfExists('srs_orders');
});

/**
 * One row per customer, `amount` being the customer's total.
 *
 * @return Builder<SrsOrder>
 */
function srsPerCustomer(): Builder
{
    return SrsOrder::query()
        ->select('customer_id')
        ->selectRaw('SUM(amount) as amount')
        ->groupBy('customer_id');
}

/**
 * @return array<int, Column>
 */
function srsColumns(): array
{
    return [
        Column::make('amount')
            ->summarizeSum()
            ->summarizeAvg()
            ->summarizeCount()
            ->summarizeMin()
            ->summarizeMax()
            ->summarizeDistinct()
            ->summarizeRange(),
    ];
}

/**
 * The totals of the rows the query really returns, computed in PHP.
 *
 * @param  Builder<SrsOrder>  $query
 * @return array<string, mixed>
 */
function srsExpected(Builder $query): array
{
    $values = $query->get()->pluck('amount')->map(fn ($v) => (float) $v);

    return [
        'sum' => $values->sum(),
        'avg' => round($values->avg(), 2),
        'count' => $values->count(),
        'min' => $values->min(),
        'max' => $values->max(),
        'distinct' => $values->unique()->count(),
    ];
}

/**
 * @param  array<int, mixed>  $results  [summaryIndex => value]
 * @param  array<string, mixed>  $expected
 */
function srsAssert(array $results, array $expected): void
{
    expect((float) $results[0])->toEqual($expected['sum'])
        ->and(round((float) $results[1], 2))->toEqual($expected['avg'])
        ->and((int) $results[2])->toBe($expected['count'])
        ->and((float) $results[3])->toEqual($expected['min'])
        ->and((float) $results[4])->toEqual($expected['max'])
        ->and((int) $results[5])->toBe($expected['distinct'])
        ->and($results[6])->toBeString()->not->toBe('–');
}

dataset('result-set queries', [
    'group by' => [fn () => srsPerCustomer()],
    'group by + having' => [fn () => srsPerCustomer()->havingRaw('SUM(amount) > ?', [10])],
    'distinct' => [fn () => SrsOrder::query()->select('amount')->distinct()],
    'limit' => [fn () => SrsOrder::query()->orderBy('id')->limit(2)],
    'limit + offset' => [fn () => SrsOrder::query()->orderBy('id')->limit(3)->offset(2)],
    'union' => [fn () => SrsOrder::query()->select('id', 'amount')->where('customer_id', 1)
        ->union(SrsOrder::query()->select('id', 'amount')->where('customer_id', 3))],
]);

test('the batched footer totals the rows the query returns', function (Closure $query) {
    $expected = srsExpected($query());

    $results = app(SummaryBatch::class)->compute(srsColumns(), $query());

    srsAssert($results['amount'], $expected);
})->with('result-set queries');

test('the per-summary path totals the rows the query returns', function (Closure $query) {
    $expected = srsExpected($query());

    // No precomputed values: every summary goes through SummaryCalculator.
    $results = collect(srsColumns()[0]->computeSummaries(collect(), $query(), ['query']))
        ->pluck('value')
        ->all();

    srsAssert($results, $expected);
})->with('result-set queries');

test('a grouped total is the total of the groups, not of the first group', function () {
    // The figures the bug produced, spelled out: SQLite's grouped SUM returned
    // the first customer's 30, not the 335 the footer stands for.
    $results = app(SummaryBatch::class)->compute(srsColumns(), srsPerCustomer());

    expect((float) $results['amount'][0])->toEqual(335.0)
        ->and(round((float) $results['amount'][1], 2))->toEqual(111.67)
        ->and((int) $results['amount'][2])->toBe(3);
});

test('a non-SQL-native summary and a when() restriction also see the result set', function () {
    $calculator = app(SummaryCalculator::class);
    $column = Column::make('amount')
        ->summarizeMedian()
        ->summarize('sum', when: fn ($q) => $q->havingRaw('SUM(amount) < ?', [100]));

    $results = collect($column->computeSummaries(collect(), srsPerCustomer(), ['query']))->pluck('value')->all();

    // Median of 5, 30, 300 — and only 30 + 5 pass the having.
    expect((float) $results[0])->toEqual(30.0)
        ->and((float) $results[1])->toEqual(35.0)
        ->and($calculator->needsResultSet(srsPerCustomer()))->toBeTrue();
});

test('a plain query keeps its single aggregate query over the base table', function () {
    expect(app(SummaryCalculator::class)->needsResultSet(SrsOrder::query()->where('amount', '>', 5)))->toBeFalse();

    DB::enableQueryLog();
    $results = app(SummaryBatch::class)->compute(srsColumns(), SrsOrder::query());
    $log = DB::getQueryLog();
    DB::disableQueryLog();

    // One query, and no derived table in it.
    expect($log)->toHaveCount(1)
        ->and(strtolower($log[0]['query']))->not->toContain('wire_table_summary')
        ->and((float) $results['amount'][0])->toEqual(335.0)
        ->and((int) $results['amount'][2])->toBe(6);
});

test('a grouped query is still one aggregate query', function () {
    DB::enableQueryLog();
    app(SummaryBatch::class)->compute(srsColumns(), srsPerCustomer());
    $log = DB::getQueryLog();
    DB::disableQueryLog();

    expect($log)->toHaveCount(1);
});

test('summary types stay what the plain path returns', function () {
    // Count is an int, Sum is never null on an empty result set.
    $results = app(SummaryBatch::class)->compute(
        srsColumns(),
        srsPerCustomer()->havingRaw('SUM(amount) > ?', [100000]),
    );

    expect($results['amount'][0])->toBe(0)
        ->and($results['amount'][2])->toBe(0)
        ->and($results['amount'][6])->toBe('–');
});
