<?php

declare(strict_types=1);

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use NyonCode\WireCore\Core\Capabilities\Capability;
use NyonCode\WireCore\Core\Data\ArrayRecord;
use NyonCode\WireCore\Core\Data\PagingRequest;
use NyonCode\WireCore\Core\Data\RecordContract;
use NyonCode\WireCore\Core\Query\AggregateClause;
use NyonCode\WireCore\Core\Query\FilterClause;
use NyonCode\WireCore\Core\Query\JoinClause;
use NyonCode\WireCore\Core\Query\QueryPlan;
use NyonCode\WireCore\Core\Query\Search\LikePattern;
use NyonCode\WireCore\Core\Query\Search\SearchConfig;
use NyonCode\WireCore\Core\Query\Search\SearchTermParser;
use NyonCode\WireCore\Core\Query\SearchClause;
use NyonCode\WireCore\Core\Query\SortClause;
use NyonCode\WireCore\Exceptions\UnsupportedQueryAspectException;
use NyonCode\WireTable\Data\CollectionDataSource;
use NyonCode\WireTable\Table;

function cdsRows(): array
{
    return [
        ['id' => 1, 'name' => 'Ada', 'score' => 90, 'team' => ['name' => 'blue']],
        ['id' => 2, 'name' => 'Grace', 'score' => 70, 'team' => ['name' => 'red']],
        ['id' => 3, 'name' => 'Alan', 'score' => 80, 'team' => ['name' => 'blue']],
    ];
}

function cds(): CollectionDataSource
{
    return new CollectionDataSource(cdsRows());
}

// ─── What it can do ──────────────────────────────────────────────────────────

it('counts and reads rows with no plan at all', function () {
    expect(cds()->count(new QueryPlan))->toBe(3)
        ->and(cds()->get(new QueryPlan))->toHaveCount(3);
});

it('filters on the declarative clauses a plan carries', function () {
    $plan = new QueryPlan(filters: [new FilterClause('score', '>=', 80)]);

    expect(cds()->count($plan))->toBe(2)
        ->and(cds()->get($plan)->pluck('name')->all())->toBe(['Ada', 'Alan']);
});

it('supports the operators a table actually emits', function () {
    $of = fn (FilterClause $c): array => cds()->get(new QueryPlan(filters: [$c]))->pluck('name')->all();

    expect($of(new FilterClause('name', '=', 'Ada')))->toBe(['Ada'])
        ->and($of(new FilterClause('name', '!=', 'Ada')))->toBe(['Grace', 'Alan'])
        ->and($of(new FilterClause('score', '<', 80)))->toBe(['Grace'])
        ->and($of(new FilterClause('name', 'like', '%la%')))->toBe(['Alan'])
        ->and($of(new FilterClause('id', 'in', [1, 3])))->toBe(['Ada', 'Alan'])
        // The comparison arms a numeric column filter emits, each one its own
        // branch: a wrong operator here silently returns the wrong rows.
        ->and($of(new FilterClause('score', '>', 80)))->toBe(['Ada'])
        ->and($of(new FilterClause('score', '>=', 80)))->toBe(['Ada', 'Alan'])
        ->and($of(new FilterClause('score', '<=', 80)))->toBe(['Grace', 'Alan'])
        ->and($of(new FilterClause('name', '<>', 'Ada')))->toBe(['Grace', 'Alan']);
});

it('refuses a plan carrying a join', function () {
    // A collection has nothing to join to, and the capability is not declared —
    // so this must say so rather than quietly ignoring the clause and handing
    // back rows that look right.
    $plan = new QueryPlan(joins: [new JoinClause('teams', 't', 'rows.team_id', '=', 't.id')]);

    cds()->get($plan);
})->throws(UnsupportedQueryAspectException::class, 'joinable');

it('sorts, and sorts by the most significant clause first', function () {
    $plan = new QueryPlan(sortClauses: [
        new SortClause('team.name'),   // not a relation — a plain nested key
        new SortClause('score', 'desc'),
    ]);

    // team.name is absent as a flat key, so every row sorts equal on it and the
    // score clause decides — which is the point: the first clause wins.
    expect(cds()->get($plan)->pluck('score')->all())->toBe([90, 80, 70]);
});

it('pages length-aware, and knows its total', function () {
    $page = cds()->paginate(new QueryPlan, PagingRequest::lengthAware(2, 1));

    expect($page)->toBeInstanceOf(LengthAwarePaginator::class)
        ->and($page->total())->toBe(3)
        ->and($page->count())->toBe(2)
        ->and($page->lastPage())->toBe(2);
});

it('pages simple without claiming a total', function () {
    $page = cds()->paginate(new QueryPlan, PagingRequest::simple(2, 1));

    expect($page)->not->toBeInstanceOf(LengthAwarePaginator::class)
        ->and($page->hasMorePages())->toBeTrue()
        ->and(cds()->paginate(new QueryPlan, PagingRequest::simple(2, 2))->hasMorePages())->toBeFalse();
});

it('resolves records, as contracts that unwrap to the array', function () {
    $record = cds()->resolveRecord(2);

    expect($record)->toBeInstanceOf(ArrayRecord::class)
        ->and($record->getKey())->toBe(2)
        ->and($record->get('name'))->toBe('Grace')
        ->and($record->get('team.name'))->toBe('red')
        ->and($record->unwrap())->toBeArray()
        // toArray() is the contract's own accessor, distinct from unwrap():
        // RecordContract promises it for every source, so an exporter or an
        // audit entry can read a row without knowing what backs it.
        ->and($record->toArray())->toBe([
            'id' => 2, 'name' => 'Grace', 'score' => 70, 'team' => ['name' => 'red'],
        ])
        ->and(cds()->resolveRecord(99))->toBeNull()
        ->and(cds()->resolveRecords([1, 3])->map(fn (RecordContract $r) => $r->getKey())->all())->toBe([1, 3]);
});

// ─── What it refuses, and that it refuses loudly ─────────────────────────────

it('declares only what an in-memory list can answer', function () {
    $caps = cds()->capabilities();

    expect($caps->has(Capability::Filterable))->toBeTrue()
        ->and($caps->has(Capability::Sortable))->toBeTrue()
        ->and($caps->has(Capability::SqlExpression))->toBeFalse()
        ->and($caps->has(Capability::Joinable))->toBeFalse()
        ->and($caps->has(Capability::Aggregateable))->toBeFalse()
        ->and($caps->has(Capability::ChangeToken))->toBeFalse();
});

it('refuses a raw SQL expression rather than ignoring it', function () {
    $plan = new QueryPlan(filters: [new FilterClause('x', '=', 1, sqlExpression: 'LOWER(name)')]);

    expect(fn () => cds()->get($plan))
        ->toThrow(UnsupportedQueryAspectException::class, '[sql_expression]');
});

it('refuses a clause that reaches through a relation', function () {
    $plan = new QueryPlan(sortClauses: [new SortClause('name', 'asc', isRelation: true)]);

    expect(fn () => cds()->get($plan))
        ->toThrow(UnsupportedQueryAspectException::class, '[joinable]');
});

it('refuses subquery aggregates', function () {
    $plan = new QueryPlan(aggregates: [new AggregateClause('items', 'sum', 'total')]);

    expect(fn () => cds()->count($plan))
        ->toThrow(UnsupportedQueryAspectException::class, '[aggregateable]');
});

it('refuses cursor paging instead of faking a cursor over offsets', function () {
    expect(fn () => cds()->paginate(new QueryPlan, PagingRequest::cursor(2)))
        ->toThrow(UnsupportedQueryAspectException::class, '[cursor paging]');
});

it('refuses an operator it has no meaning for', function () {
    $plan = new QueryPlan(filters: [new FilterClause('name', 'ilike-ish', 'x')]);

    expect(fn () => cds()->get($plan))
        ->toThrow(UnsupportedQueryAspectException::class, 'filter operator');
});

it('says it has no change token rather than inventing one', function () {
    expect(cds()->changeToken(new QueryPlan))->toBeNull();
});

// ─── The whole point: a table with no model ──────────────────────────────────

it('drives a table that has no model and no builder', function () {
    // The V2.0 exit criterion. Before the contract this table could not exist:
    // Table::getQuery() would throw, because the only two answers were a model
    // class and an Eloquent builder.
    $table = Table::make()->dataSource(cds());

    expect($table->hasCustomDataSource())->toBeTrue()
        ->and($table->getDataSource()->count(new QueryPlan))->toBe(3)
        ->and($table->getDataSource()->resolveRecord(1)?->get('name'))->toBe('Ada');
});

// ─── Streaming ───────────────────────────────────────────────────────────────

it('streams in batches instead of materialising everything', function () {
    $batches = [];

    cds()->chunk(new QueryPlan, 2, function ($rows) use (&$batches): void {
        $batches[] = $rows->pluck('name')->all();
    });

    expect($batches)->toBe([['Ada', 'Grace'], ['Alan']]);
});

it('stops streaming when the callback says so', function () {
    $seen = 0;

    cds()->chunk(new QueryPlan, 1, function () use (&$seen): bool {
        $seen++;

        return false;
    });

    expect($seen)->toBe(1);
});

it('streams only what the plan matched', function () {
    $names = [];

    cds()->chunk(new QueryPlan(filters: [new FilterClause('score', '>=', 80)]), 10, function ($rows) use (&$names): void {
        $names = $rows->pluck('name')->all();
    });

    expect($names)->toBe(['Ada', 'Alan']);
});

// ─── What the table's own filters and search emit ────────────────────────────

it('reads the operators the way the filters write them, in any case', function () {
    $of = fn (FilterClause $c): array => cds()->get(new QueryPlan(filters: [$c]))->pluck('name')->all();

    // TextFilter plans `LIKE` in capitals, with `%` wherever the match sits.
    expect($of(new FilterClause('name', 'LIKE', 'a%')))->toBe(['Ada', 'Alan'])
        ->and($of(new FilterClause('name', 'LIKE', '%E')))->toBe(['Grace'])
        ->and($of(new FilterClause('name', 'like', 'A_a')))->toBe(['Ada'])
        ->and($of(new FilterClause('name', 'NOT LIKE', '%a%')))->toBe([])
        ->and($of(new FilterClause('id', 'NOT IN', [1, 3])))->toBe(['Grace']);
});

it('honours the escape character the filters write, so % and _ can be literal', function () {
    $rows = new CollectionDataSource(collect([
        ['id' => 1, 'name' => '50% off'],
        ['id' => 2, 'name' => '50 cents'],
        ['id' => 3, 'name' => 'a_b'],
        ['id' => 4, 'name' => 'axb'],
        ['id' => 5, 'name' => 'wow!'],
    ]));
    $of = fn (string $pattern): array => $rows->get(new QueryPlan(filters: [new FilterClause('name', 'LIKE', $pattern)]))->pluck('name')->all();

    expect($of(LikePattern::contains('50%')))->toBe(['50% off'])
        ->and($of(LikePattern::contains('a_b')))->toBe(['a_b'])
        ->and($of(LikePattern::endsWith('!')))->toBe(['wow!'])
        ->and($of('%a_b%'))->toBe(['a_b', 'axb']);
});

it('takes a range with either end open', function () {
    $of = fn (array $range): array => cds()->get(new QueryPlan(filters: [new FilterClause('score', 'BETWEEN', $range)]))->pluck('name')->all();

    expect($of([75, 85]))->toBe(['Alan'])
        ->and($of([80, null]))->toBe(['Ada', 'Alan'])
        ->and($of([null, 75]))->toBe(['Grace']);
});

it('tells a missing value from a present one', function () {
    $rows = new CollectionDataSource([['id' => 1, 'note' => null], ['id' => 2, 'note' => 'x']]);

    expect($rows->count(new QueryPlan(filters: [new FilterClause('note', 'IS NULL')])))->toBe(1)
        ->and($rows->count(new QueryPlan(filters: [new FilterClause('note', 'IS NOT NULL')])))->toBe(1);
});

it('searches the columns a plan names for the term it carries', function () {
    $plan = fn (?string $term, array $columns): QueryPlan => new QueryPlan(
        searchClauses: array_map(fn (string $c) => new SearchClause($c), $columns),
        searchTerm: $term,
    );

    expect(cds()->get($plan('RAC', ['name']))->pluck('name')->all())->toBe(['Grace'])
        // Any named column may hold it; a column nobody named is not looked in.
        ->and(cds()->get($plan('90', ['name', 'score']))->pluck('name')->all())->toBe(['Ada'])
        ->and(cds()->get($plan('90', ['name']))->pluck('name')->all())->toBe([])
        // No term, or no columns to look in, is no search at all.
        ->and(cds()->count($plan(null, ['name'])))->toBe(3)
        ->and(cds()->count($plan('Ada', [])))->toBe(3);
});

it('needs every word of the term, each in any named column, ignoring accents', function () {
    $rows = new CollectionDataSource([
        ['id' => 1, 'name' => 'Jan Novák', 'city' => 'Praha'],
        ['id' => 2, 'name' => 'Eva Nováková', 'city' => 'Brno'],
    ]);
    $plan = fn (string $term): QueryPlan => new QueryPlan(
        searchClauses: [new SearchClause('name'), new SearchClause('city')],
        searchTerm: $term,
    );

    expect($rows->get($plan('praha novak'))->pluck('name')->all())->toBe(['Jan Novák'])
        ->and($rows->count($plan('novak')))->toBe(2)
        ->and($rows->count($plan('novak ostrava')))->toBe(0);
});

it('reads the term the way the table s search configuration parsed it', function () {
    // `Al an` is two words that both sit in "Alan", and one substring that
    // sits nowhere — so the answer tells which reading the source used.
    $plan = fn (?SearchConfig $config): QueryPlan => new QueryPlan(
        searchClauses: [new SearchClause('name')],
        searchTerm: 'Al an',
        parsedSearch: $config === null ? null : (new SearchTermParser)->parse('Al an', $config),
    );

    expect(cds()->count($plan(null)))->toBe(1)
        ->and(cds()->count($plan(SearchConfig::make()->literal())))->toBe(0);
});

it('compares a backed enum by the value it is stored as', function () {
    $rows = new CollectionDataSource([
        ['id' => 1, 'status' => CdsStatus::Open],
        ['id' => 2, 'status' => CdsStatus::Closed],
    ]);

    expect($rows->count(new QueryPlan(filters: [new FilterClause('status', '=', 'open')])))->toBe(1)
        ->and($rows->count(new QueryPlan(filters: [new FilterClause('status', 'in', [CdsStatus::Closed])])))->toBe(1)
        ->and($rows->count(new QueryPlan(searchClauses: [new SearchClause('status')], searchTerm: 'clos')))->toBe(1);
});

it('sorts text by the application s language, not by bytes', function () {
    // Byte order put every accented capital after Z: Černý after Veselý, on a
    // page a database-backed table would have ordered the way Czech is read.
    app()->setLocale('cs');

    $rows = new CollectionDataSource(array_map(
        fn (string $name, int $id) => ['id' => $id, 'name' => $name],
        ['Veselý', 'Černý', 'Cibulka', 'Dvořák', 'adam'],
        [1, 2, 3, 4, 5],
    ));

    expect($rows->get(new QueryPlan(sortClauses: [new SortClause('name')]))->pluck('name')->all())
        ->toBe(['adam', 'Cibulka', 'Černý', 'Dvořák', 'Veselý'])
        ->and($rows->get(new QueryPlan(sortClauses: [new SortClause('name', 'desc')]))->pluck('name')->first())
        ->toBe('Veselý');
});

it('sorts numbers as numbers, nothing first, and enums by their value', function () {
    $rows = new CollectionDataSource([
        ['id' => 1, 'n' => '10', 'status' => CdsStatus::Open],
        ['id' => 2, 'n' => 9, 'status' => CdsStatus::Closed],
        ['id' => 3, 'n' => null, 'status' => null],
        ['id' => 4, 'n' => 9.5, 'status' => CdsStatus::Open],
    ]);

    expect($rows->get(new QueryPlan(sortClauses: [new SortClause('n')]))->pluck('id')->all())->toBe([3, 2, 4, 1])
        ->and($rows->get(new QueryPlan(sortClauses: [new SortClause('status'), new SortClause('n', 'desc')]))->pluck('id')->all())
        ->toBe([3, 2, 1, 4]);
});

it('sorts integers beyond float precision exactly, as ints or as digit strings', function () {
    // 2^53 and 2^53 + 1 are one float: compared as floats they tie, and the
    // order of the two rows is then whatever the sort left it.
    $rows = new CollectionDataSource([
        ['id' => 1, 'n' => 9007199254740993, 's' => '9007199254740993'],
        ['id' => 2, 'n' => 9007199254740992, 's' => '9007199254740992'],
        ['id' => 3, 'n' => -9007199254740993, 's' => '99999999999999999999999'],
        ['id' => 4, 'n' => -9007199254740992, 's' => '-99999999999999999999999'],
        ['id' => 5, 'n' => 0, 's' => '00099999999999999999998'],
        ['id' => 6, 'n' => 1.5, 's' => '-0'],
    ]);

    $of = fn (string $column, string $direction = 'asc'): array => $rows
        ->get(new QueryPlan(sortClauses: [new SortClause($column, $direction)]))
        ->pluck('id')
        ->all();

    expect($of('n'))->toBe([3, 4, 5, 6, 2, 1])
        ->and($of('n', 'desc'))->toBe([1, 2, 6, 5, 4, 3])
        ->and($of('s'))->toBe([4, 6, 2, 1, 5, 3]);
});

it('still orders text the Collator refuses, and values of no common kind', function () {
    // Invalid UTF-8 makes Collator::compare() answer false: the order falls back
    // to comparing without accents, then byte for byte.
    $rows = new CollectionDataSource([
        ['id' => 1, 'name' => "b\xff"],
        ['id' => 2, 'name' => "a\xff"],
        ['id' => 3, 'name' => "A\xff"],
        ['id' => 4, 'name' => true],
    ]);

    expect($rows->get(new QueryPlan(sortClauses: [new SortClause('name')]))->pluck('id')->all())->toBe([3, 2, 1, 4]);
});

enum CdsStatus: string
{
    case Open = 'open';
    case Closed = 'closed';
}
