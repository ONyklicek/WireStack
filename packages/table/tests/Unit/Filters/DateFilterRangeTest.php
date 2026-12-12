<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use NyonCode\WireTable\Filters\DateFilter;

/*
 * A day compared as a half-open range of the column itself.
 *
 * `whereDate()` wraps the column in DATE() (strftime() on SQLite), so no index
 * on it can answer "on 3 March", "before 3 March" or a range: every filtered
 * listing read the whole table. `col >= day AND col < next day` matches the
 * same rows — a datetime at 23:59:59 is on its day, one at 00:00:00 on the next
 * — and an index can serve it. Every case below is compared with the DATE()
 * result it replaces, on a date column and on a datetime one.
 */
class DfrRow extends Model
{
    protected $table = 'dfr_rows';

    protected $guarded = [];

    public $timestamps = false;

    protected $casts = ['happened_at' => 'datetime', 'due_on' => 'date'];
}

beforeEach(function () {
    Schema::create('dfr_rows', function (Blueprint $t) {
        $t->id();
        $t->dateTime('happened_at')->nullable();
        $t->date('due_on')->nullable();
        $t->string('loose')->nullable(); // no cast: holds either shape
    });

    $moments = [
        '2026-03-02 23:59:59', '2026-03-03 00:00:00', '2026-03-03 12:30:00',
        '2026-03-03 23:59:59', '2026-03-04 00:00:00', '2026-02-28 10:00:00',
        '2026-03-31 23:59:59', '2026-04-01 00:00:00', null,
    ];

    foreach ($moments as $moment) {
        DfrRow::query()->insert([
            'happened_at' => $moment,
            'due_on' => $moment === null ? null : substr($moment, 0, 10),
            'loose' => $moment,
        ]);
    }

    config()->set('app.timezone', 'UTC');
});

afterEach(fn () => Schema::dropIfExists('dfr_rows'));

/** @return array{ids: list<int>, sql: string} */
function dfrRun(DateFilter $filter, mixed $state): array
{
    $query = DfrRow::query();
    $filter = $filter->forState($state);
    $filter->apply($query, $filter->extractValue($state));

    return ['ids' => $query->orderBy('id')->pluck('id')->map(fn ($id) => (int) $id)->all(), 'sql' => $query->toSql()];
}

/** @return list<int> */
function dfrByDate(Closure $constrain): array
{
    $query = DfrRow::query();
    $constrain($query);

    return $query->orderBy('id')->pluck('id')->map(fn ($id) => (int) $id)->all();
}

dataset('dfr columns', ['happened_at', 'due_on', 'loose']);

it('finds the rows DATE() found, on a single day', function (string $column) {
    foreach (['2026-03-02', '2026-03-03', '2026-03-04', '2026-02-28'] as $day) {
        $run = dfrRun(DateFilter::make($column), $day);

        expect($run['ids'])->toBe(dfrByDate(fn (Builder $q) => $q->whereDate($column, $day)), "{$column} on {$day}");
    }
})->with('dfr columns');

it('finds the rows DATE() found, on a range', function (string $column) {
    foreach ([['2026-03-03', '2026-03-03'], ['2026-03-01', '2026-03-03'], ['2026-03-03', null], [null, '2026-03-03']] as [$from, $to]) {
        $run = dfrRun(DateFilter::make($column)->range(), ['from' => $from, 'to' => $to]);

        $expected = dfrByDate(function (Builder $q) use ($column, $from, $to) {
            if ($from !== null) {
                $q->whereDate($column, '>=', $from);
            }
            if ($to !== null) {
                $q->whereDate($column, '<=', $to);
            }
        });

        expect($run['ids'])->toBe($expected, "{$column} {$from}..{$to}");
    }
})->with('dfr columns');

it('finds the rows DATE() found, for every operator', function (string $column) {
    $byDate = [
        'equals' => fn (Builder $q) => $q->whereDate($column, '2026-03-03'),
        'not_equals' => fn (Builder $q) => $q->where(fn (Builder $q) => $q->whereNull($column)->orWhereDate($column, '!=', '2026-03-03')),
        'lt' => fn (Builder $q) => $q->whereDate($column, '<', '2026-03-03'),
        'lte' => fn (Builder $q) => $q->whereDate($column, '<=', '2026-03-03'),
        'gt' => fn (Builder $q) => $q->whereDate($column, '>', '2026-03-03'),
        'gte' => fn (Builder $q) => $q->whereDate($column, '>=', '2026-03-03'),
    ];

    foreach ($byDate as $operator => $constrain) {
        $run = dfrRun(DateFilter::make($column)->operators(), ['value' => '2026-03-03', 'operator' => $operator]);

        expect($run['ids'])->toBe(dfrByDate($constrain), "{$column} {$operator}");
    }
})->with('dfr columns');

it('finds the rows whereYear + whereMonth found, for a month', function (string $column) {
    foreach (['2026-03', '2026-02', '2026-04'] as $month) {
        $run = dfrRun(DateFilter::make($column)->month(), $month);

        [$year, $m] = array_map('intval', explode('-', $month));

        expect($run['ids'])->toBe(dfrByDate(fn (Builder $q) => $q->whereYear($column, $year)->whereMonth($column, $m)), "{$column} {$month}");
    }
})->with('dfr columns');

it('compares the column itself, so an index on it can answer', function (string $column) {
    foreach ([
        [DateFilter::make($column), '2026-03-03'],
        [DateFilter::make($column)->range(), ['from' => '2026-03-01', 'to' => '2026-03-03']],
        [DateFilter::make($column)->operators(), ['value' => '2026-03-03', 'operator' => 'lte']],
        [DateFilter::make($column)->month(), '2026-03'],
    ] as [$filter, $state]) {
        $sql = strtolower(dfrRun($filter, $state)['sql']);

        expect($sql)->not->toContain('strftime')
            ->not->toContain('date(')
            ->not->toContain('year(')
            ->not->toContain('month(')
            ->toMatch('/"'.$column.'" (>=|<) \?/');
    }
})->with('dfr columns');

it('still reads a day in the filter timezone on a datetime column', function () {
    // 23:30 UTC on the 2nd is 00:30 on the 3rd in Prague.
    $run = dfrRun(DateFilter::make('happened_at')->timezone('Europe/Prague'), '2026-03-03');

    expect($run['ids'])->toBe([1, 2, 3]) // 2nd 23:59:59 UTC is the 3rd in Prague; 3rd 23:59:59 UTC is the 4th
        ->and(strtolower($run['sql']))->not->toContain('strftime');
});

it('matches nothing for a month that does not exist, as whereMonth did', function () {
    expect(dfrRun(DateFilter::make('happened_at')->month(), '2026-13')['ids'])->toBe([])
        ->and(dfrByDate(fn (Builder $q) => $q->whereYear('happened_at', 2026)->whereMonth('happened_at', 13)))->toBe([]);
});

it('leaves a value that is not a calendar day to DATE(), as before', function () {
    $run = dfrRun(DateFilter::make('happened_at'), '2026-02-31');

    expect($run['ids'])->toBe(dfrByDate(fn (Builder $q) => $q->whereDate('happened_at', '2026-02-31')));
});
