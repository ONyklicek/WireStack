<?php

declare(strict_types=1);

use Illuminate\Contracts\Pagination\CursorPaginator;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Contracts\Pagination\Paginator;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Schema;
use Livewire\Component;
use Livewire\Livewire;
use NyonCode\WireCore\Core\Capabilities\Capability;
use NyonCode\WireCore\Core\Capabilities\CapabilitySet;
use NyonCode\WireCore\Core\Data\DataSource;
use NyonCode\WireCore\Core\Data\PagingRequest;
use NyonCode\WireCore\Core\Data\RecordContract;
use NyonCode\WireCore\Core\Query\FilterClause;
use NyonCode\WireCore\Core\Query\QueryPlan;
use NyonCode\WireCore\Exceptions\UnsupportedQueryAspectException;
use NyonCode\WireTable\Columns\TextColumn;
use NyonCode\WireTable\Concerns\WithTable;
use NyonCode\WireTable\Data\CollectionDataSource;
use NyonCode\WireTable\Enums\FilterOperator;
use NyonCode\WireTable\Filters\Filter;
use NyonCode\WireTable\Filters\SelectFilter;
use NyonCode\WireTable\Filters\TextFilter;
use NyonCode\WireTable\Services\TableQueryService;
use NyonCode\WireTable\Table;

/*
 * "Does not contain", "is not", "is empty" and "is not empty" over a table that
 * reads its rows from a custom data source.
 *
 * On a model these four constrain the query themselves: one SQL clause cannot
 * say them, because NOT LIKE and != drop the NULL rows and "is empty" is NULL
 * or ''. A source gets no query — only the plan — and the plan used to carry
 * nothing for them, so a user who picked "does not contain gmail" saw every
 * row. They now reach the source as clauses that mean what the model path
 * means, and a source that does not know one refuses it.
 */

/** @return list<array<string, mixed>> */
function csoRows(): array
{
    return [
        ['id' => 1, 'name' => 'Ada', 'email' => 'ada@gmail.com', 'role' => 'admin'],
        ['id' => 2, 'name' => 'Bo', 'email' => 'bo@example.com', 'role' => 'editor'],
        ['id' => 3, 'name' => 'Cy', 'email' => null, 'role' => null],
        ['id' => 4, 'name' => 'Di', 'email' => '', 'role' => 'viewer'],
    ];
}

/** Names a panel filter at `$state` leaves, read through the source's plan. */
function csoPanel(Filter $filter, mixed $state, ?DataSource $source = null): array
{
    $source ??= new CollectionDataSource(csoRows());
    $table = Table::make()->dataSource($source)->filters([$filter]);

    $plan = (new TableQueryService)->planForSource(table: $table, filterValues: [$filter->getName() => $state]);

    return $source->get($plan)->map(fn ($row) => $row['name'])->values()->all();
}

/** Names a header filter on `$column` at `$state` leaves, read through the source's plan. */
function csoColumn(TextColumn $column, mixed $state): array
{
    $source = new CollectionDataSource(csoRows());
    $table = Table::make()->dataSource($source)->columns([$column]);

    $plan = (new TableQueryService)->planForSource(table: $table, columnFilterValues: [$column->getName() => $state]);

    return $source->get($plan)->map(fn ($row) => $row['name'])->values()->all();
}

// ─── Text: the same rows the model path returns ─────────────────────────────

it('filters a source by every text operator, keeping NULLs for the negatives and matching blank as empty', function (string $operator, ?string $value, array $expected) {
    expect(csoPanel(TextFilter::make('email')->operators(), ['value' => $value, 'operator' => $operator]))->toBe($expected);
})->with([
    'contains' => ['contains', 'gmail', ['Ada']],
    'does not contain' => ['not_contains', 'gmail', ['Bo', 'Cy', 'Di']],
    'equals' => ['equals', 'bo@example.com', ['Bo']],
    'does not equal' => ['not_equals', 'bo@example.com', ['Ada', 'Cy', 'Di']],
    'is empty (no value needed)' => ['is_empty', null, ['Cy', 'Di']],
    'is not empty' => ['is_not_empty', null, ['Ada', 'Bo']],
]);

it('reads % and _ literally when excluding, as it does when including', function () {
    $rows = [...csoRows(), ['id' => 5, 'name' => 'Pct', 'email' => '50%off@shop.cz', 'role' => null]];
    $source = new CollectionDataSource($rows);

    expect(csoPanel(TextFilter::make('email')->operators(), ['value' => '50%', 'operator' => 'not_contains'], $source))
        ->toBe(['Ada', 'Bo', 'Cy', 'Di']);
});

it('filters a source by a header text filter the same way', function () {
    $column = TextColumn::make('email')->filterable()->filterOperators();

    expect(csoColumn($column, ['value' => 'gmail', 'operator' => 'not_contains']))->toBe(['Bo', 'Cy', 'Di'])
        ->and(csoColumn($column, ['value' => 'ada@gmail.com', 'operator' => 'not_equals']))->toBe(['Bo', 'Cy', 'Di'])
        ->and(csoColumn($column, ['value' => null, 'operator' => 'is_empty']))->toBe(['Cy', 'Di'])
        ->and(csoColumn($column, ['value' => null, 'operator' => 'is_not_empty']))->toBe(['Ada', 'Bo']);
});

it('plans the four as the clauses a source evaluates', function () {
    $filter = TextFilter::make('email')->operators();
    $clause = fn (string $operator, mixed $value): array => array_map(
        fn ($definition) => [$definition->operator, $definition->value],
        $filter->forState(['operator' => $operator])->toSourceDefinitions($value),
    );

    expect($clause('not_contains', 'x'))->toBe([['NOT LIKE', '%x%']])
        ->and($clause('not_equals', 'x'))->toBe([['!=', 'x']])
        ->and($clause('is_empty', true))->toBe([['IS EMPTY', null]])
        ->and($clause('is_not_empty', true))->toBe([['IS NOT EMPTY', null]])
        // The rest plan exactly as they do on a model.
        ->and($clause('contains', 'x'))->toBe([['LIKE', '%x%']])
        ->and($clause('not_contains', ['x']))->toBe([])
        ->and($clause('not_contains', null))->toBe([]);
});

it('plans "is none of" and emptiness on a select, and nothing for an empty choice', function () {
    $filter = SelectFilter::make('role')->multiple()->operators();
    $clause = fn (string $operator, mixed $value): array => array_map(
        fn ($definition) => [$definition->operator, $definition->value],
        $filter->forState(['operator' => $operator])->toSourceDefinitions($value),
    );

    expect($clause('not_in', ['a']))->toBe([['NOT IN', ['a']]])
        ->and($clause('is_empty', true))->toBe([['IS NULL', null]])
        ->and($clause('is_not_empty', true))->toBe([['IS NOT NULL', null]])
        ->and($clause('in', ['a']))->toBe([['in', ['a']]])
        ->and($clause('not_in', []))->toBe([])
        // Without a picker a select plans as it always has.
        ->and(SelectFilter::make('role')->toSourceDefinitions('a')[0]->operator)->toBe('=');
});

// ─── Select: "is none of" and emptiness, where '' is a value ─────────────────

it('filters a source by every select operator, keeping NULL for is none of', function (string $operator, mixed $value, array $expected) {
    $filter = SelectFilter::make('role')->multiple()->options(['admin' => 'Admin', 'editor' => 'Editor', 'viewer' => 'Viewer'])->operators();

    expect(csoPanel($filter, ['value' => $value, 'operator' => $operator]))->toBe($expected);
})->with([
    'is any of' => ['in', ['admin', 'viewer'], ['Ada', 'Di']],
    'is none of keeps NULL' => ['not_in', ['admin'], ['Bo', 'Cy', 'Di']],
    'is empty' => ['is_empty', [], ['Cy']],
    'is not empty' => ['is_not_empty', [], ['Ada', 'Bo', 'Di']],
]);

// ─── A rendered table ─────────────────────────────────────────────────────────

class CsoPeopleTable extends Component
{
    use WithTable;

    public function table(Table $table): Table
    {
        return $table
            ->dataSource(new CollectionDataSource(csoRows()))
            ->columns([TextColumn::make('name'), TextColumn::make('email')])
            ->filters([TextFilter::make('email')->operators()])
            ->defaultSort('id');
    }

    public function render()
    {
        return $this->getTableProperty();
    }
}

it('narrows the rows a rendered source table draws', function () {
    $component = Livewire::test(CsoPeopleTable::class)
        ->set('tableState.filters.email', ['value' => 'gmail', 'operator' => 'not_contains']);

    expect($component->instance()->getTableRecords()->map(fn ($record) => $record->name)->values()->all())
        ->toBe(['Bo', 'Cy', 'Di']);
});

// ─── A source that does not know an operator says so ──────────────────────────

it('lets a source that does not know an operator refuse it, instead of drawing every row', function () {
    // An application's source that only evaluates equality: honest about it,
    // the way the contract asks — an operator it has no meaning for is refused.
    $source = new class implements DataSource
    {
        public function paginate(QueryPlan $plan, PagingRequest $paging): LengthAwarePaginator|Paginator|CursorPaginator
        {
            throw new LogicException('not paged here');
        }

        public function get(QueryPlan $plan): Collection
        {
            $rows = collect(csoRows());

            foreach ($plan->filters as $filter) {
                if ($filter->operator !== '=') {
                    throw UnsupportedQueryAspectException::notDeclared("filter operator [{$filter->operator}]", self::class);
                }

                $rows = $rows->where($filter->column, $filter->value);
            }

            return $rows->values();
        }

        public function chunk(QueryPlan $plan, int $size, callable $callback): void {}

        public function count(QueryPlan $plan): int
        {
            return $this->get($plan)->count();
        }

        public function resolveRecord(int|string $key): ?RecordContract
        {
            return null;
        }

        public function resolveRecords(array $keys): Collection
        {
            return collect();
        }

        public function capabilities(): CapabilitySet
        {
            return new CapabilitySet(Capability::Filterable);
        }

        public function changeToken(QueryPlan $plan): ?string
        {
            return null;
        }
    };

    expect(csoPanel(TextFilter::make('email')->operators(), ['value' => 'bo@example.com', 'operator' => 'equals'], $source))->toBe(['Bo'])
        ->and(fn () => csoPanel(TextFilter::make('email')->operators(), ['value' => null, 'operator' => 'is_empty'], $source))
        ->toThrow(UnsupportedQueryAspectException::class, '[filter operator [IS EMPTY]]');
});

// ─── The collection source on its own ────────────────────────────────────────

it('evaluates the null-keeping negatives and the emptiness clauses', function () {
    $source = new CollectionDataSource(csoRows());
    $of = fn (FilterClause $c): array => $source->get(new QueryPlan(filters: [$c]))->pluck('name')->all();

    expect($of(new FilterClause('email', 'NOT LIKE', '%gmail%')))->toBe(['Bo', 'Cy', 'Di'])
        ->and($of(new FilterClause('email', '!=', 'bo@example.com')))->toBe(['Ada', 'Cy', 'Di'])
        ->and($of(new FilterClause('role', 'NOT IN', ['admin'])))->toBe(['Bo', 'Cy', 'Di'])
        ->and($of(new FilterClause('email', 'IS EMPTY')))->toBe(['Cy', 'Di'])
        ->and($of(new FilterClause('email', 'is not empty')))->toBe(['Ada', 'Bo'])
        ->and($of(new FilterClause('email', 'IS NULL')))->toBe(['Cy'])
        ->and($of(new FilterClause('email', 'IS NOT NULL')))->toBe(['Ada', 'Bo', 'Di']);
});

it('keeps a missing value out of an equality and in its negative, whatever PHP holds it equal to', function () {
    // Loosely, null == 0 and null == '': "is not 0" would drop the row with no
    // score, and "is 0" would draw it.
    $source = new CollectionDataSource([['id' => 1, 'name' => 'Zero', 'score' => 0], ['id' => 2, 'name' => 'None', 'score' => null]]);
    $of = fn (FilterClause $c): array => $source->get(new QueryPlan(filters: [$c]))->pluck('name')->all();

    expect($of(new FilterClause('score', '=', 0)))->toBe(['Zero'])
        ->and($of(new FilterClause('score', '!=', 0)))->toBe(['None'])
        ->and($of(new FilterClause('score', 'IN', [0, ''])))->toBe(['Zero'])
        ->and($of(new FilterClause('score', 'NOT IN', [0, ''])))->toBe(['None']);
});

// ─── The model path is untouched ─────────────────────────────────────────────

class CsoContact extends Model
{
    protected $table = 'cso_contacts';

    protected $guarded = [];

    public $timestamps = false;
}

it('leaves the model path planning and constraining exactly as before', function (string $operator, ?string $value, string $sql, array $bindings, array $expected) {
    Schema::create('cso_contacts', function (Blueprint $table) {
        $table->id();
        $table->string('name');
        $table->string('email')->nullable();
        $table->string('role')->nullable();
    });
    CsoContact::insert(csoRows());

    $filter = TextFilter::make('email')->operators();
    $state = ['value' => $value, 'operator' => $operator];

    $query = (new TableQueryService)->buildQuery(
        baseQuery: CsoContact::query(),
        table: Table::make()->model(CsoContact::class)->filters([$filter]),
        filterValues: ['email' => $state],
    );

    // Still no planner clause: the filter constrains the query itself.
    expect($filter->forState($state)->toPlannerDefinitions($filter->extractValue($state)))->toBe([])
        ->and($query->toSql())->toBe($sql)
        ->and($query->getBindings())->toBe($bindings)
        ->and($query->pluck('name')->all())->toBe($expected);

    Schema::dropIfExists('cso_contacts');
})->with([
    'does not contain' => ['not_contains', 'gmail', 'select * from "cso_contacts" where ("email" is null or "email" NOT LIKE ? ESCAPE \'!\') order by "cso_contacts"."id" asc', ['%gmail%'], ['Bo', 'Cy', 'Di']],
    'does not equal' => ['not_equals', 'bo@example.com', 'select * from "cso_contacts" where ("email" is null or "email" != ?) order by "cso_contacts"."id" asc', ['bo@example.com'], ['Ada', 'Cy', 'Di']],
    'is empty' => ['is_empty', null, 'select * from "cso_contacts" where ("email" is null or "email" = ?) order by "cso_contacts"."id" asc', [''], ['Cy', 'Di']],
    'is not empty' => ['is_not_empty', null, 'select * from "cso_contacts" where "email" is not null and "email" != ? order by "cso_contacts"."id" asc', [''], ['Ada', 'Bo']],
]);

it('keeps the planner mapping of every operator as it was', function () {
    foreach ([FilterOperator::NotContains, FilterOperator::NotEquals, FilterOperator::NotIn, FilterOperator::IsEmpty] as $operator) {
        expect($operator->toPlannerClause('x'))->toBeNull();
    }

    expect(FilterOperator::IsNotEmpty->toPlannerClause(null))->toBe(['IS NOT NULL', null]);
});
