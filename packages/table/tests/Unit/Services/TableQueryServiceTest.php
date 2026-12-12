<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\HasOneThrough;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use NyonCode\WireCore\Core\Plugin\Contracts\IdentifiesHookTarget;
use NyonCode\WireCore\Core\Plugin\Hooks\TableConfiguringPayload;
use NyonCode\WireCore\Core\Plugin\PluginManager;
use NyonCode\WireCore\Core\Query\Contracts\QueryPipe;
use NyonCode\WireCore\Core\Query\QueryPlan;
use NyonCode\WireSortable\SortablePlugin;
use NyonCode\WireSortable\SortableTable;
use NyonCode\WireTable\Columns\Column;
use NyonCode\WireTable\Columns\SplitColumn;
use NyonCode\WireTable\Filters\Filter;
use NyonCode\WireTable\Filters\SelectFilter;
use NyonCode\WireTable\Services\TableQueryService;
use NyonCode\WireTable\Table;

// ─── Test Models ─────────────────────────────────────────────────────────────

class TqsUser extends Model
{
    protected $table = 'tqs_users';

    protected $guarded = [];

    public function company(): BelongsTo
    {
        return $this->belongsTo(TqsCompany::class, 'company_id');
    }

    public function orders(): HasMany
    {
        return $this->hasMany(TqsOrder::class, 'user_id');
    }

    public function profile(): HasOne
    {
        return $this->hasOne(TqsProfile::class, 'user_id');
    }
}

/** A host that shows a registered entry, the way a resource page does. */
class TqsHostComponent implements IdentifiesHookTarget
{
    public function hookKey(): ?string
    {
        return 'tqs-users';
    }
}

class TqsProfile extends Model
{
    protected $table = 'tqs_profiles';

    protected $guarded = [];
}

class TqsCompany extends Model
{
    protected $table = 'tqs_companies';

    protected $guarded = [];

    public function country(): BelongsTo
    {
        return $this->belongsTo(TqsCountry::class, 'country_id');
    }
}

class TqsCountry extends Model
{
    protected $table = 'tqs_countries';

    protected $guarded = [];

    public $timestamps = false;
}

class TqsOrder extends Model
{
    protected $table = 'tqs_orders';

    protected $guarded = [];
}

// ─── HasOneThrough fixture (Mechanic -> Car -> Owner) ─────────
// A HasOneThrough is neither morph nor to-many, so isJoinable() returns true —
// but the join builder cannot key it (it needs the intermediate table). It must
// stay out of the join and fall back safely.
class TqsMechanic extends Model
{
    protected $table = 'tqs_mechanics';

    protected $guarded = [];

    public $timestamps = false;

    public function ownerThrough(): HasOneThrough
    {
        return $this->hasOneThrough(TqsOwner::class, TqsCar::class, 'mechanic_id', 'car_id');
    }

    public function ownersThrough(): HasManyThrough
    {
        return $this->hasManyThrough(TqsOwner::class, TqsCar::class, 'mechanic_id', 'car_id');
    }
}

class TqsCar extends Model
{
    protected $table = 'tqs_cars';

    protected $guarded = [];

    public $timestamps = false;
}

class TqsOwner extends Model
{
    protected $table = 'tqs_owners';

    protected $guarded = [];

    public $timestamps = false;
}

// ─── Setup ───────────────────────────────────────────────────────────────────

beforeEach(function () {
    Schema::create('tqs_countries', function (Blueprint $table) {
        $table->id();
        $table->string('name');
    });

    Schema::create('tqs_companies', function (Blueprint $table) {
        $table->id();
        $table->string('name');
        $table->foreignId('country_id')->nullable();
        $table->timestamps();
    });

    Schema::create('tqs_users', function (Blueprint $table) {
        $table->id();
        $table->string('name');
        $table->string('email');
        $table->integer('age')->default(0);
        $table->integer('position')->default(0);
        $table->foreignId('company_id')->nullable();
        $table->timestamps();
    });

    Schema::create('tqs_orders', function (Blueprint $table) {
        $table->id();
        $table->foreignId('user_id');
        $table->integer('total');
        $table->timestamps();
    });

    Schema::create('tqs_profiles', function (Blueprint $table) {
        $table->id();
        $table->foreignId('user_id');
        $table->string('bio');
        $table->timestamps();
    });

    Schema::create('tqs_mechanics', function (Blueprint $table) {
        $table->id();
        $table->string('name');
    });
    Schema::create('tqs_cars', function (Blueprint $table) {
        $table->id();
        $table->foreignId('mechanic_id');
    });
    Schema::create('tqs_owners', function (Blueprint $table) {
        $table->id();
        $table->foreignId('car_id');
        $table->string('name');
    });

    TqsCountry::create(['id' => 1, 'name' => 'Wonderland']);

    TqsCompany::create(['id' => 1, 'name' => 'Acme Corp', 'country_id' => 1]);
    TqsCompany::create(['id' => 2, 'name' => 'Evil Corp', 'country_id' => 1]);

    TqsUser::create(['id' => 1, 'name' => 'Alice', 'email' => 'alice@example.com', 'age' => 30, 'position' => 2, 'company_id' => 1]);
    TqsUser::create(['id' => 2, 'name' => 'Bob', 'email' => 'bob@example.com', 'age' => 25, 'position' => 3, 'company_id' => 2]);
    TqsUser::create(['id' => 3, 'name' => 'Charlie', 'email' => 'charlie@example.com', 'age' => 35, 'position' => 1, 'company_id' => 1]);

    TqsOrder::create(['id' => 1, 'user_id' => 1, 'total' => 10]);
    TqsOrder::create(['id' => 2, 'user_id' => 1, 'total' => 20]);
    TqsOrder::create(['id' => 3, 'user_id' => 2, 'total' => 50]);

    // One profile per user (hasOne): bios sort Zulu > Mike > Alpha.
    TqsProfile::create(['user_id' => 1, 'bio' => 'Alpha']);   // Alice
    TqsProfile::create(['user_id' => 2, 'bio' => 'Zulu']);    // Bob
    TqsProfile::create(['user_id' => 3, 'bio' => 'Mike']);    // Charlie

    // HasOneThrough chain: mechanic -> car -> owner. Owner names sort
    // Anna < Mona < Zara, i.e. Mo < Jack < Manny. The id ranges are deliberately
    // disjoint (cars.id != cars.mechanic_id, owners.car_id != owners.id) so that
    // mis-keyed joins produce a different result instead of coincidentally matching.
    TqsMechanic::insert([
        ['id' => 1, 'name' => 'Manny'],
        ['id' => 2, 'name' => 'Mo'],
        ['id' => 3, 'name' => 'Jack'],
    ]);
    TqsCar::insert([
        ['id' => 101, 'mechanic_id' => 1],
        ['id' => 102, 'mechanic_id' => 2],
        ['id' => 103, 'mechanic_id' => 3],
    ]);
    TqsOwner::insert([
        ['id' => 201, 'car_id' => 101, 'name' => 'Zara'],   // Manny
        ['id' => 202, 'car_id' => 102, 'name' => 'Anna'],   // Mo
        ['id' => 203, 'car_id' => 103, 'name' => 'Mona'],   // Jack
    ]);
});

afterEach(function () {
    Schema::dropIfExists('tqs_owners');
    Schema::dropIfExists('tqs_cars');
    Schema::dropIfExists('tqs_mechanics');
    Schema::dropIfExists('tqs_profiles');
    Schema::dropIfExists('tqs_orders');
    Schema::dropIfExists('tqs_users');
    Schema::dropIfExists('tqs_companies');
    Schema::dropIfExists('tqs_countries');
});

/**
 * Identifier-quote-agnostic SQL. SQLite and Postgres quote identifiers with `"`,
 * MySQL/MariaDB with backticks; stripping both lets the join/where assertions
 * hold on every database the CI matrix runs.
 */
function tqsUnquoted(string $sql): string
{
    return str_replace(['`', '"'], '', $sql);
}

// ─── Basic Query Building ────────────────────────────────────────────────────

it('builds a basic query without search/filter/sort', function () {
    $table = Table::make()
        ->model(TqsUser::class)
        ->columns([
            Column::make('name'),
            Column::make('email'),
        ]);

    $service = new TableQueryService;
    $query = $service->buildQuery(
        baseQuery: TqsUser::query(),
        table: $table,
    );

    $results = $query->get();
    expect($results)->toHaveCount(3);
});

it('produces a QueryPlan after building', function () {
    $table = Table::make()
        ->model(TqsUser::class)
        ->columns([
            Column::make('name')->searchable(),
            Column::make('email'),
        ]);

    $service = new TableQueryService;
    $service->buildQuery(
        baseQuery: TqsUser::query(),
        table: $table,
        search: 'Alice',
    );

    $plan = $service->getLastPlan();
    expect($plan)->not->toBeNull()
        ->and($plan->hasSearch())->toBeTrue()
        ->and($plan->searchClauses)->toHaveCount(1);
});

// ─── Search ──────────────────────────────────────────────────────────────────

it('applies search to searchable columns', function () {
    $table = Table::make()
        ->model(TqsUser::class)
        ->columns([
            Column::make('name')->searchable(),
            Column::make('email')->searchable(),
        ]);

    $service = new TableQueryService;
    $query = $service->buildQuery(
        baseQuery: TqsUser::query(),
        table: $table,
        search: 'alice',
    );

    $results = $query->get();
    expect($results)->toHaveCount(1)
        ->and($results->first()->name)->toBe('Alice');
});

it('handles custom search callbacks', function () {
    $table = Table::make()
        ->model(TqsUser::class)
        ->columns([
            Column::make('name')->searchable(query: function ($query, $search) {
                $query->where('name', 'like', "%{$search}%");
            }),
        ]);

    $service = new TableQueryService;
    $query = $service->buildQuery(
        baseQuery: TqsUser::query(),
        table: $table,
        search: 'Bob',
    );

    $results = $query->get();
    expect($results)->toHaveCount(1)
        ->and($results->first()->name)->toBe('Bob');
});

it('keeps default searchable columns active alongside a custom search callback', function () {
    // Regression: any column with a custom search callback nulled the search term
    // for the planner, so every plain ->searchable() column was dropped and only
    // the custom callbacks ran.
    $table = Table::make()
        ->model(TqsUser::class)
        ->columns([
            Column::make('name')->searchable(),
            // Custom callback that never matches — must not suppress `name`.
            Column::make('email')->searchable(query: function ($query, $search) {
                $query->whereRaw('1 = 0');
            }),
        ]);

    $results = (new TableQueryService)->buildQuery(
        baseQuery: TqsUser::query(),
        table: $table,
        search: 'Alice',
    )->get();

    expect($results)->toHaveCount(1)
        ->and($results->first()->name)->toBe('Alice');
});

it('OR-combines a custom search callback with the default columns', function () {
    $table = Table::make()
        ->model(TqsUser::class)
        ->columns([
            Column::make('name')->searchable(),
            Column::make('email')->searchable(query: function ($query, $search) {
                $query->where('email', 'like', "%{$search}%");
            }),
        ]);

    // Term matches only via the custom email callback, not the default name column.
    $results = (new TableQueryService)->buildQuery(
        baseQuery: TqsUser::query(),
        table: $table,
        search: 'charlie@example',
    )->get();

    expect($results)->toHaveCount(1)
        ->and($results->first()->name)->toBe('Charlie');
});

// ─── Column-level filters honour the column operator ─────────────────────────

it('applies column filters through the column operator (default like = partial match)', function () {
    $table = Table::make()
        ->model(TqsUser::class)
        ->columns([Column::make('name')->filterable()]);

    $names = (new TableQueryService)->buildQuery(
        baseQuery: TqsUser::query(),
        table: $table,
        columnFilterValues: ['name' => 'li'],
    )->get()->pluck('name')->all();

    expect($names)->toContain('Alice', 'Charlie')
        ->and($names)->not->toContain('Bob');
});

it('honours a custom column filterOperator for exact match', function () {
    $table = Table::make()
        ->model(TqsUser::class)
        ->columns([Column::make('name')->filterable()->filterOperator('=')]);

    $service = new TableQueryService;

    // Exact match: a partial term matches nothing.
    expect($service->buildQuery(
        baseQuery: TqsUser::query(),
        table: $table,
        columnFilterValues: ['name' => 'li'],
    )->get())->toHaveCount(0);

    // The full value matches exactly one row.
    expect($service->buildQuery(
        baseQuery: TqsUser::query(),
        table: $table,
        columnFilterValues: ['name' => 'Alice'],
    )->get())->toHaveCount(1);
});

// ─── Sorting ─────────────────────────────────────────────────────────────────

it('applies sorting', function () {
    $table = Table::make()
        ->model(TqsUser::class)
        ->columns([
            Column::make('name')->sortable(),
        ]);

    $service = new TableQueryService;
    $query = $service->buildQuery(
        baseQuery: TqsUser::query(),
        table: $table,
        sortColumn: 'name',
        sortDirection: 'desc',
    );

    $results = $query->get();
    expect($results->first()->name)->toBe('Charlie')
        ->and($results->last()->name)->toBe('Alice');
});

it('handles custom sort callbacks', function () {
    $table = Table::make()
        ->model(TqsUser::class)
        ->columns([
            Column::make('age')->sortable(query: function ($query, $direction) {
                return $query->orderBy('age', $direction);
            }),
        ]);

    $service = new TableQueryService;
    $query = $service->buildQuery(
        baseQuery: TqsUser::query(),
        table: $table,
        sortColumn: 'age',
        sortDirection: 'asc',
    );

    $results = $query->get();
    expect($results->first()->age)->toBe(25)
        ->and($results->last()->age)->toBe(35);
});

// ─── Filters ─────────────────────────────────────────────────────────────────

it('applies basic filter', function () {
    $table = Table::make()
        ->model(TqsUser::class)
        ->columns([
            Column::make('name'),
        ])
        ->filters([
            SelectFilter::make('company_id')
                ->options(['1' => 'Acme', '2' => 'Evil']),
        ]);

    $service = new TableQueryService;
    $query = $service->buildQuery(
        baseQuery: TqsUser::query(),
        table: $table,
        filterValues: ['company_id' => ['value' => 1]],
    );

    $results = $query->get();
    expect($results)->toHaveCount(2); // Alice and Charlie
});

it('handles custom filter query callbacks', function () {
    $table = Table::make()
        ->model(TqsUser::class)
        ->columns([
            Column::make('name'),
        ])
        ->filters([
            Filter::make('age_min')
                ->query(fn ($query, $value) => $query->where('age', '>=', $value)),
        ]);

    $service = new TableQueryService;
    $query = $service->buildQuery(
        baseQuery: TqsUser::query(),
        table: $table,
        filterValues: ['age_min' => ['value' => 30]],
    );

    $results = $query->get();
    expect($results)->toHaveCount(2); // Alice (30) and Charlie (35)
});

// ─── Relation Columns ────────────────────────────────────────────────────────

it('handles relation columns with eager loading', function () {
    $table = Table::make()
        ->model(TqsUser::class)
        ->columns([
            Column::make('name'),
            Column::make('company.name'),
        ]);

    $service = new TableQueryService;
    $query = $service->buildQuery(
        baseQuery: TqsUser::query(),
        table: $table,
    );

    $plan = $service->getLastPlan();
    expect($plan)->not->toBeNull();

    // Should have either joins or eager loads for the company relation
    $hasJoinsOrEagerLoads = $plan->hasJoins() || $plan->hasEagerLoads();
    expect($hasJoinsOrEagerLoads)->toBeTrue();
});

it('eager loads a belongsTo display column instead of an N+1 lazy load', function () {
    // A display-only relation column reads via data_get($record, 'company.name');
    // the relation must be eager-loaded so rendering does not fire one query per
    // row. No join is registered for pure display.
    $table = Table::make()
        ->model(TqsUser::class)
        ->columns([
            Column::make('name'),
            Column::make('company.name'),
        ]);

    $service = new TableQueryService;
    $query = $service->buildQuery(baseQuery: TqsUser::query(), table: $table);

    expect($service->getLastPlan()->hasJoins())->toBeFalse()
        ->and($service->getLastPlan()->eagerLoads)->toContain('company');

    $rows = $query->get();
    expect($rows)->toHaveCount(3)
        ->and($rows->first()->relationLoaded('company'))->toBeTrue();
});

// ─── Aggregate Columns ──────────────────────────────────────────────────────

it('applies aggregate columns to the built query', function () {
    $table = Table::make()
        ->model(TqsUser::class)
        ->columns([
            Column::make('orders_count')->counts('orders'),
            Column::make('orders_sum_total')->sums('orders', 'total'),
            Column::make('orders_avg_total')->averages('orders', 'total'),
            Column::make('orders_min_total')->mins('orders', 'total'),
            Column::make('orders_max_total')->maxes('orders', 'total'),
        ]);

    $service = new TableQueryService;
    $query = $service->buildQuery(
        baseQuery: TqsUser::query(),
        table: $table,
    );

    $alice = $query->where('name', 'Alice')->firstOrFail();

    expect((int) $alice->orders_count)->toBe(2)
        ->and((float) $alice->orders_sum_total)->toBe(30.0)
        ->and((float) $alice->orders_avg_total)->toBe(15.0)
        ->and((float) $alice->orders_min_total)->toBe(10.0)
        ->and((float) $alice->orders_max_total)->toBe(20.0);
});

it('filters by an aggregate count via whereHas, never HAVING', function () {
    // "orders->count()" = 2 → only Alice (2 orders); Bob has 1, Charlie 0.
    // Applied as a WHERE over the count subquery (whereHas), not HAVING, which
    // Postgres rejects without a GROUP BY.
    $table = Table::make()
        ->model(TqsUser::class)
        ->columns([Column::make('name')])
        ->filters([Filter::make('orders->count()')]);

    $query = (new TableQueryService)->buildQuery(
        baseQuery: TqsUser::query(),
        table: $table,
        filterValues: ['orders->count()' => 2],
    );

    expect(strtolower($query->toSql()))->not->toContain('having');
    expect($query->get()->pluck('name')->all())->toBe(['Alice']);
});

it('filters to users that have any related orders via an exists aggregate', function () {
    // "orders->exists()" truthy → users with at least one order (Alice, Bob).
    $table = Table::make()
        ->model(TqsUser::class)
        ->columns([Column::make('name')])
        ->filters([Filter::make('orders->exists()')]);

    $query = (new TableQueryService)->buildQuery(
        baseQuery: TqsUser::query(),
        table: $table,
        filterValues: ['orders->exists()' => true],
    );

    expect($query->get()->pluck('name')->sort()->values()->all())->toBe(['Alice', 'Bob']);
});

// ─── Combined Operations ─────────────────────────────────────────────────────

it('handles search + filter + sort together', function () {
    $table = Table::make()
        ->model(TqsUser::class)
        ->columns([
            Column::make('name')->searchable()->sortable(),
            Column::make('email')->searchable(),
        ])
        ->filters([
            Filter::make('company_id'),
        ]);

    $service = new TableQueryService;
    $query = $service->buildQuery(
        baseQuery: TqsUser::query(),
        table: $table,
        search: 'example.com',
        filterValues: ['company_id' => ['value' => 1]],
        sortColumn: 'name',
        sortDirection: 'asc',
    );

    $results = $query->get();
    // Both Alice and Charlie are in company 1 and have example.com emails
    expect($results)->toHaveCount(2)
        ->and($results->first()->name)->toBe('Alice')
        ->and($results->last()->name)->toBe('Charlie');
});

// ─── Empty Filters Ignored ───────────────────────────────────────────────────

it('ignores empty filter values', function () {
    $table = Table::make()
        ->model(TqsUser::class)
        ->columns([Column::make('name')])
        ->filters([Filter::make('company_id')]);

    $service = new TableQueryService;
    $query = $service->buildQuery(
        baseQuery: TqsUser::query(),
        table: $table,
        filterValues: ['company_id' => null],
    );

    $results = $query->get();
    expect($results)->toHaveCount(3); // All users
});

it('filters by a belongsTo relation column natively via whereHas (no filter join)', function () {
    // A relation column filter is applied through Eloquent's whereHas() — an
    // EXISTS subquery — not a JOIN. The relation clause carries no table alias.
    $table = Table::make()
        ->model(TqsUser::class)
        ->columns([
            Column::make('name'),
            Column::make('company.name')->filterable(),
        ]);

    $service = new TableQueryService;
    $query = $service->buildQuery(
        baseQuery: TqsUser::query(),
        table: $table,
        columnFilterValues: ['company.name' => 'Acme Corp'],
    );

    // Alice and Charlie are at Acme Corp; Bob (Evil Corp) is excluded.
    expect($query->get()->pluck('name')->sort()->values()->all())
        ->toBe(['Alice', 'Charlie']);

    $relFilter = collect($service->getLastPlan()->filters)->firstWhere('isRelation', true);
    expect($relFilter)->not->toBeNull()
        ->and($relFilter->relationPath)->toBe('company')
        ->and($relFilter->tableAlias)->toBeNull()
        ->and(strtolower($query->toSql()))->toContain('exists');
});

it('filters by a hasMany relation column, which a join could not express', function () {
    // Before the native rewrite, a to-many relation filter was silently dropped
    // (registerRelationJoins returned null for a non-joinable relation). whereHas
    // keeps it: only users with an order over 40 survive.
    $table = Table::make()
        ->model(TqsUser::class)
        ->columns([
            Column::make('name'),
            Column::make('orders.total')->filterable()->filterOperator('>'),
        ]);

    $service = new TableQueryService;
    $query = $service->buildQuery(
        baseQuery: TqsUser::query(),
        table: $table,
        columnFilterValues: ['orders.total' => 40],
    );

    // Only Bob has an order (50) over 40.
    expect($query->get()->pluck('name')->all())->toBe(['Bob']);
});

// A composite column is registered under a name for the group it draws, not an
// attribute — so the name the header is clicked under and the attribute the
// query must order by are two different strings. Before the seam asked
// getSortColumn(), it ordered by the group's name and SQLite answered
// "no such column: tqs_users.identity".
it('sorts a split column by its first sortable child, not by its own name', function () {
    $table = Table::make()
        ->model(TqsUser::class)
        ->columns([
            SplitColumn::split([
                Column::make('name')->sortable(),
                Column::make('email'),
            ], 'identity'),
        ]);

    $service = new TableQueryService;
    $query = $service->buildQuery(
        baseQuery: TqsUser::query(),
        table: $table,
        sortColumn: 'identity',
        sortDirection: 'desc',
    );

    // Through the same unquoting every other SQL assertion here goes through:
    // MySQL and MariaDB quote an identifier in backticks, so a double-quoted
    // expectation is a test about one grammar rather than about the ordering.
    expect(tqsUnquoted($query->toSql()))->toContain('order by tqs_users.name desc')
        ->and($query->toSql())->not->toContain('identity');

    $results = $query->get();
    expect($results->first()->name)->toBe('Charlie')
        ->and($results->last()->name)->toBe('Alice');
});

it('sorts a split column by its own name when no child is sortable', function () {
    $table = Table::make()
        ->model(TqsUser::class)
        ->columns([
            SplitColumn::split([
                Column::make('email'),
            ], 'name')->sortable(),
        ]);

    $service = new TableQueryService;
    $query = $service->buildQuery(
        baseQuery: TqsUser::query(),
        table: $table,
        sortColumn: 'name',
        sortDirection: 'asc',
    );

    expect($query->get()->first()->name)->toBe('Alice');
});

it('ignores sort for non-sortable columns', function () {
    $table = Table::make()
        ->model(TqsUser::class)
        ->columns([Column::make('name')]);

    $service = new TableQueryService;
    $query = $service->buildQuery(
        baseQuery: TqsUser::query(),
        table: $table,
        sortColumn: 'name',
        sortDirection: 'desc',
    );

    // Should still work, just no ordering
    $results = $query->get();
    expect($results)->toHaveCount(3);
});

// ─── Plugin Runtime Wiring ──────────────────────────────────────────────────

it('lets table.configuring hooks modify columns before planning', function () {
    $manager = app(PluginManager::class);
    $manager->hook('table.configuring', function (array $payload) {
        $payload['columns'] = [
            Column::make('name')->searchable(),
        ];

        return $payload;
    });

    $table = Table::make()
        ->model(TqsUser::class)
        ->columns([]);

    $service = new TableQueryService;
    $query = $service->buildQuery(
        baseQuery: TqsUser::query(),
        table: $table,
        search: 'Alice',
    );

    $results = $query->get();

    expect($results)->toHaveCount(1)
        ->and($results->first()->name)->toBe('Alice')
        ->and($service->getLastPlan()?->hasSearch())->toBeTrue();
});

it('scopes a table hook to one table, by model and by host', function () {
    // Before the payload carried a target, every callback ran for every table in
    // the application and the author wrote this guard by hand, once per installed
    // module, against untyped objects.
    $manager = app(PluginManager::class);
    $ran = [];

    $manager->hook('table.configuring', function (array $payload) use (&$ran): array {
        $ran[] = 'by-model';

        return $payload;
    }, for: TqsUser::class);

    $manager->hook('table.configuring', function (array $payload) use (&$ran): array {
        $ran[] = 'by-host';

        return $payload;
    }, for: TqsHostComponent::class);

    $manager->hook('table.configuring', function (array $payload) use (&$ran): array {
        $ran[] = 'elsewhere';

        return $payload;
    }, for: 'invoices');

    $table = Table::make()
        ->model(TqsUser::class)
        ->livewireComponent(new TqsHostComponent)
        ->columns([Column::make('name')]);

    (new TableQueryService)->buildQuery(baseQuery: TqsUser::query(), table: $table);

    expect($ran)->toBe(['by-model', 'by-host']);
});

it('hands a typed table hook the component the table renders in', function () {
    $manager = app(PluginManager::class);
    $seen = null;

    $manager->hook('table.configuring', function (TableConfiguringPayload $payload) use (&$seen) {
        $seen = $payload->target;

        return $payload;
    });

    $table = Table::make()
        ->model(TqsUser::class)
        ->livewireComponent(new TqsHostComponent)
        ->columns([Column::make('name')]);

    (new TableQueryService)->buildQuery(baseQuery: TqsUser::query(), table: $table);

    expect($seen?->surface)->toBe('table')
        ->and($seen?->model)->toBe(TqsUser::class)
        ->and($seen?->host)->toBeInstanceOf(TqsHostComponent::class)
        ->and($seen?->key)->toBe('tqs-users');
});

it('lets table.querying hooks force sort before the query is planned', function () {
    $manager = app(PluginManager::class);
    $manager->hook('table.querying', function (array $payload) {
        $payload['force_sort_column'] = 'position';
        $payload['force_sort_direction'] = 'asc';

        return $payload;
    });

    $table = Table::make()
        ->model(TqsUser::class)
        ->columns([
            Column::make('name')->sortable(),
            Column::make('position')->sortable(),
        ]);

    $service = new TableQueryService;
    $query = $service->buildQuery(
        baseQuery: TqsUser::query(),
        table: $table,
        sortColumn: 'name',
        sortDirection: 'asc',
    );

    $results = $query->get();

    expect($results->pluck('name')->all())->toBe(['Charlie', 'Alice', 'Bob']);
});

it('runs plugin query pipes after the default query executor pipes', function () {
    $manager = app(PluginManager::class);
    $manager->addQueryPipe('adult-filter', new class implements QueryPipe
    {
        public function handle(Builder $builder, QueryPlan $plan, Closure $next): Builder
        {
            $builder = $next($builder, $plan);

            return $builder->where('age', '>=', 30);
        }
    });

    $table = Table::make()
        ->model(TqsUser::class)
        ->columns([
            Column::make('name')->sortable(),
        ]);

    $service = new TableQueryService;
    $query = $service->buildQuery(
        baseQuery: TqsUser::query(),
        table: $table,
        sortColumn: 'name',
        sortDirection: 'asc',
    );

    expect($query->pluck('name')->all())->toBe(['Alice', 'Charlie']);
});

it('dispatches table.queried hooks with the built query and plan', function () {
    $manager = app(PluginManager::class);
    $observed = [];

    $manager->hook('table.queried', function (array $payload) use (&$observed) {
        $observed['query'] = $payload['query'];
        $observed['plan'] = $payload['plan'];

        return $payload;
    });

    $table = Table::make()
        ->model(TqsUser::class)
        ->columns([
            Column::make('name')->sortable(),
        ]);

    $service = new TableQueryService;
    $query = $service->buildQuery(
        baseQuery: TqsUser::query(),
        table: $table,
        sortColumn: 'name',
    );

    expect($observed['query'])->toBe($query)
        ->and($observed['plan'])->toBe($service->getLastPlan());
});

it('uses SortablePlugin force sort overrides while a table is reordering', function () {
    // A *fresh* manager: the application's own has booted by the time a test
    // body runs, and registering into a booted manager is refused — a plugin
    // arriving then is never booted and its declarations reach no registry.
    // Binding a new one puts this back in the phase a package provider
    // registers from, which is where SortablePlugin really arrives.
    $manager = new PluginManager;
    app()->instance(PluginManager::class, $manager);
    $manager->register(new SortablePlugin);

    $component = new class
    {
        public function isTableReordering(): bool
        {
            return true;
        }
    };

    $table = SortableTable::make()
        ->model(TqsUser::class)
        ->reorderable('position')
        ->livewireComponent($component)
        ->columns([
            Column::make('name')->sortable(),
            Column::make('position')->sortable(),
        ]);

    $service = new TableQueryService;
    $query = $service->buildQuery(
        baseQuery: TqsUser::query(),
        table: $table,
        sortColumn: 'name',
        sortDirection: 'asc',
    );

    expect($query->pluck('name')->all())->toBe(['Charlie', 'Alice', 'Bob']);
});

// ─── Edge cases: guards and relation-path resolution ─────────

it('ignores a sort request for a column that is not in the table', function () {
    // findColumn() returns null, so the sort is dropped rather than sorting by
    // a name that does not exist.
    $table = Table::make()->model(TqsUser::class)->columns([Column::make('name')]);

    $query = (new TableQueryService)->buildQuery(
        baseQuery: TqsUser::query(),
        table: $table,
        sortColumn: 'not_a_column',
    );

    // Falls back to the default (unsorted) order — all rows, no error.
    expect($query->get())->toHaveCount(3);
});

it('skips a filter the viewer is not allowed to see even when it has a value', function () {
    // canView() is false for a hidden filter, so its active value is ignored
    // rather than silently applied.
    $table = Table::make()
        ->model(TqsUser::class)
        ->columns([Column::make('name')])
        ->filters([
            SelectFilter::make('company_id')
                ->options([1 => 'Acme', 2 => 'Evil'])
                ->visible(false),
        ]);

    $query = (new TableQueryService)->buildQuery(
        baseQuery: TqsUser::query(),
        table: $table,
        filterValues: ['company_id' => 1],
    );

    // The hidden filter did not constrain the result.
    expect($query->get())->toHaveCount(3);
});

it('resolves a related columns metadata by walking the relation chain', function () {
    // company.name walks user -> company, lazily registering the related model
    // the initial scan did not include.
    $table = Table::make()
        ->model(TqsUser::class)
        ->columns([Column::make('name'), Column::make('company.name')]);

    $service = new TableQueryService;
    $service->buildQuery(baseQuery: TqsUser::query(), table: $table);

    // The related model was registered on demand while resolving the column.
    expect($service->getLastRegistry()?->hasModel(TqsCompany::class))->toBeTrue();
});

it('leaves an aggregate column for the planner and does not auto-detect it', function () {
    // "orders->count()" has no DB column to inspect, so metadata resolution
    // returns nothing and the build proceeds without error.
    $table = Table::make()
        ->model(TqsUser::class)
        ->columns([Column::make('name'), Column::make('orders->count()')]);

    $query = (new TableQueryService)->buildQuery(baseQuery: TqsUser::query(), table: $table);

    expect($query->get())->toHaveCount(3);
});

// ─── belongsTo relation-column sorting (LEFT JOIN) ────────────
//
// The docs promise "Simple belongsTo relations -> LEFT JOIN (enables sort)".
// This is the end-to-end test that was missing: before the relation metadata
// was wired into registerRelationChain, sorting by a belongsTo column silently
// produced `select * from users` (no join, unsorted). These lock the behaviour.

it('sorts by a belongsTo relation column through a correlated subquery', function () {
    $table = Table::make()->model(TqsUser::class)->columns([
        Column::make('name'),
        Column::make('company.name')->sortable(),
    ]);

    $query = (new TableQueryService)->buildQuery(
        baseQuery: TqsUser::query(),
        table: $table,
        sortColumn: 'company.name',
        sortDirection: 'asc',
    );

    // Ordered by the related column read in a subquery — no join, so nothing
    // rides into a COUNT over the same query and the base select stays plain.
    expect(tqsUnquoted($query->toSql()))
        ->toContain('order by (select tqs_companies.name from tqs_companies')
        ->not->toContain('join');

    // Alice + Charlie (Acme) sort before Bob (Evil). The Acme pair ties on the
    // company name, so assert the group, not a DB-specific intra-tie order.
    $names = $query->get()->pluck('name')->all();
    expect($names[2])->toBe('Bob')
        ->and([$names[0], $names[1]])->toContain('Alice')
        ->and([$names[0], $names[1]])->toContain('Charlie');
});

it('does not corrupt a base column that shares a name with the joined table', function () {
    // Regression guard: users.name and companies.name collide under `select *`.
    // The qualified base select must keep the user's own name in the cell.
    $table = Table::make()->model(TqsUser::class)->columns([
        Column::make('name'),
        Column::make('company.name')->sortable(),
    ]);

    $rows = (new TableQueryService)->buildQuery(
        baseQuery: TqsUser::query(),
        table: $table,
        sortColumn: 'company.name',
    )->get();

    // `name` is the user's own name, not the joined company name. Bob (Evil)
    // sorts last; the Acme pair leads in a DB-defined tie order.
    $names = $rows->pluck('name')->all();
    expect($names[2])->toBe('Bob')
        ->and([$names[0], $names[1]])->toContain('Alice')
        ->and([$names[0], $names[1]])->toContain('Charlie')
        // …and the related value is still reachable for display via eager load.
        ->and($rows->first()->company->name)->toBe('Acme Corp');
});

it('sorts descending by a belongsTo column', function () {
    $table = Table::make()->model(TqsUser::class)->columns([
        Column::make('name'),
        Column::make('company.name')->sortable(),
    ]);

    $query = (new TableQueryService)->buildQuery(
        baseQuery: TqsUser::query(),
        table: $table,
        sortColumn: 'company.name',
        sortDirection: 'desc',
    );

    // Evil before Acme → Bob first.
    expect($query->get()->pluck('name')->first())->toBe('Bob');
});

it('leaves a plain query untouched when no relation column is sorted', function () {
    // The join qualification must only trigger when a join is actually planned.
    $table = Table::make()->model(TqsUser::class)->columns([Column::make('name')]);

    $sql = (new TableQueryService)->buildQuery(baseQuery: TqsUser::query(), table: $table)->toSql();

    expect(tqsUnquoted($sql))->not->toContain('left join')
        ->and(tqsUnquoted($sql))->not->toContain('tqs_users.*');
});

it('sorts by a hasOne relation column through a correlated subquery', function () {
    // hasOne is the other singular joinable relation: the builder keys it as
    // parent.id = related.foreign_key. Bios sort Alpha < Mike < Zulu, i.e.
    // Alice < Charlie < Bob.
    $table = Table::make()->model(TqsUser::class)->columns([
        Column::make('name'),
        Column::make('profile.bio')->sortable(),
    ]);

    $query = (new TableQueryService)->buildQuery(
        baseQuery: TqsUser::query(),
        table: $table,
        sortColumn: 'profile.bio',
        sortDirection: 'asc',
    );

    expect(tqsUnquoted($query->toSql()))
        ->toContain('order by (select tqs_profiles.bio from tqs_profiles')
        ->toContain('tqs_users.id')       // keyed on the parent key…
        ->not->toContain('join');

    // Bios sort Alpha < Mike < Zulu (unique keys), so the order is deterministic.
    expect($query->get()->pluck('name')->all())->toBe(['Alice', 'Charlie', 'Bob']);
});

it('filters by a hasOne relation column natively via whereHas', function () {
    // A relation filter is applied through Eloquent's whereHas() — an EXISTS
    // subquery — with no JOIN and no in-memory pass.
    $table = Table::make()->model(TqsUser::class)
        ->columns([Column::make('name')])
        ->filters([
            SelectFilter::make('profile.bio')->options(['Zulu' => 'Zulu', 'Alpha' => 'Alpha']),
        ]);

    $query = (new TableQueryService)->buildQuery(
        baseQuery: TqsUser::query(),
        table: $table,
        filterValues: ['profile' => ['bio' => 'Zulu']],
    );

    expect(strtolower($query->toSql()))->toContain('exists')
        ->and(tqsUnquoted($query->toSql()))->not->toContain('left join');
    // Only Bob has the Zulu bio.
    expect($query->get()->pluck('name')->all())->toBe(['Bob']);
});

// ─── belongsTo relation-column filtering (native whereHas) ────
//
// Relation filters are applied through Eloquent's whereHas(), not a JOIN:
// planFilter() emits a relation clause that ApplyFilters turns into an EXISTS
// subquery. Eloquent owns the keys, global scopes, and relation constraints,
// and it handles nested paths and to-many relations a join could not. Any LEFT
// JOIN in these queries comes only from a display/sort column, never the filter.

it('filters by a belongsTo relation column natively via whereHas', function () {
    $table = Table::make()->model(TqsUser::class)
        ->columns([Column::make('name')])
        ->filters([
            SelectFilter::make('company')->column('company.name')
                ->options(['Acme Corp' => 'Acme', 'Evil Corp' => 'Evil']),
        ]);

    $query = (new TableQueryService)->buildQuery(
        baseQuery: TqsUser::query(),
        table: $table,
        filterValues: ['company' => 'Acme Corp'],
    );

    // Constrained via an EXISTS subquery, no join needed.
    expect(strtolower($query->toSql()))->toContain('exists')
        ->and(tqsUnquoted($query->toSql()))->not->toContain('left join');

    // Only Acme users (Alice, Charlie) survive; Bob (Evil) is filtered out.
    expect($query->get()->pluck('name')->sort()->values()->all())->toBe(['Alice', 'Charlie']);
});

it('sorts via a subquery and filters via whereHas on the same relation', function () {
    // Sorting reads the column in a correlated subquery; filtering is an
    // independent EXISTS. Both target company.
    $table = Table::make()->model(TqsUser::class)
        ->columns([Column::make('name'), Column::make('company.name')->sortable()])
        ->filters([
            SelectFilter::make('company')->column('company.name')
                ->options(['Acme Corp' => 'Acme', 'Evil Corp' => 'Evil']),
        ]);

    $query = (new TableQueryService)->buildQuery(
        baseQuery: TqsUser::query(),
        table: $table,
        filterValues: ['company' => 'Acme Corp'],
        sortColumn: 'company.name',
        sortDirection: 'asc',
    );
    $sql = $query->toSql();

    // A subquery for the sort, an EXISTS for the filter, no join.
    expect(strtolower($sql))->not->toContain('join')
        ->toContain('exists')->toContain('order by (select');
    expect($query->get()->pluck('name')->sort()->values()->all())->toBe(['Alice', 'Charlie']);
});

it('filters by a belongsTo column through the column header filter too', function () {
    // The column-header filter path (Column::filterable()) routes through the
    // same FilterDefinition and is applied via whereHas; the join present here is
    // only the display column's, not the filter's.
    $table = Table::make()->model(TqsUser::class)
        ->columns([
            Column::make('name'),
            Column::make('company.name')->filterable()->filterOperator('='),
        ]);

    $query = (new TableQueryService)->buildQuery(
        baseQuery: TqsUser::query(),
        table: $table,
        columnFilterValues: ['company.name' => 'Evil Corp'],
    );

    expect(strtolower($query->toSql()))->toContain('exists');
    expect($query->get()->pluck('name')->all())->toBe(['Bob']);
});

it('accepts the relation path directly in the filter name (dot notation)', function () {
    // SelectFilter::make('company.name') needs no ->column(): the UI binds
    // wire:model="tableState.filters.company.name", so the value arrives as
    // nested state and data_get(getName()) reads it back the same way. The filter
    // is applied via whereHas.
    $table = Table::make()->model(TqsUser::class)
        ->columns([Column::make('name')])
        ->filters([
            SelectFilter::make('company.name')
                ->options(['Acme Corp' => 'Acme', 'Evil Corp' => 'Evil']),
        ]);

    $query = (new TableQueryService)->buildQuery(
        baseQuery: TqsUser::query(),
        table: $table,
        filterValues: ['company' => ['name' => 'Acme Corp']],
    );

    expect(strtolower($query->toSql()))->toContain('exists')
        ->and(tqsUnquoted($query->toSql()))->not->toContain('left join');
    expect($query->get()->pluck('name')->sort()->values()->all())->toBe(['Alice', 'Charlie']);
});

it('sorts through a nested belongsTo chain (user -> company -> country)', function () {
    // Each belongsTo segment nests one subquery in the previous one, ending on
    // the leaf column.
    $table = Table::make()->model(TqsUser::class)->columns([
        Column::make('name'),
        Column::make('company.country.name')->sortable(),
    ]);

    $query = (new TableQueryService)->buildQuery(
        baseQuery: TqsUser::query(),
        table: $table,
        sortColumn: 'company.country.name',
        sortDirection: 'asc',
    );

    // Two nested subqueries, ordered by the leaf column, no join.
    expect(tqsUnquoted($query->toSql()))
        ->toContain('from tqs_companies')
        ->toContain('(select tqs_countries.name from tqs_countries')
        ->not->toContain('join');

    // All three users resolve (every company shares Wonderland); no error.
    expect($query->get())->toHaveCount(3);
});

it('sorts through a hasOneThrough (base -> intermediate -> far)', function () {
    // HasOneThrough reaches the far table through an intermediate one: the
    // relation's own existence query joins the two inside the subquery, and the
    // outer query keys it on the base table.
    $table = Table::make()->model(TqsMechanic::class)->columns([
        Column::make('name'),
        Column::make('ownerThrough.name')->sortable(),
    ]);

    $query = (new TableQueryService)->buildQuery(
        baseQuery: TqsMechanic::query(),
        table: $table,
        sortColumn: 'ownerThrough.name',
        sortDirection: 'asc',
    );

    // The far owners table, reached through the intermediate cars table, both
    // inside the subquery; the outer query joins nothing.
    $sql = tqsUnquoted($query->toSql());
    expect($sql)->toContain('order by (select tqs_owners.name from tqs_owners')
        ->toContain('tqs_cars')
        ->and(substr($sql, 0, (int) strpos($sql, 'order by')))->not->toContain('join');

    // Owners sort Anna < Mona < Zara (unique keys) → Mo, Jack, Manny.
    expect($query->get()->pluck('name')->all())->toBe(['Mo', 'Jack', 'Manny']);
});

it('filters through a hasOneThrough natively via whereHas', function () {
    // whereHas expresses the through relation as a nested EXISTS subquery — no
    // chained joins are needed to filter.
    $table = Table::make()->model(TqsMechanic::class)
        ->columns([Column::make('name')])
        ->filters([
            SelectFilter::make('ownerThrough.name')->options(['Zara' => 'Zara', 'Anna' => 'Anna']),
        ]);

    $query = (new TableQueryService)->buildQuery(
        baseQuery: TqsMechanic::query(),
        table: $table,
        filterValues: ['ownerThrough' => ['name' => 'Zara']],
    );

    expect(strtolower($query->toSql()))->toContain('exists')
        ->and(tqsUnquoted($query->toSql()))->not->toContain('left join');
    // Only Manny's owner is Zara.
    expect($query->get()->pluck('name')->all())->toBe(['Manny']);
});

it('sorts via chained joins and filters via whereHas on one hasOneThrough', function () {
    // Sorting reads through the relation in a subquery; the filter is an
    // independent nested EXISTS, so the two mechanisms coexist.
    $table = Table::make()->model(TqsMechanic::class)
        ->columns([Column::make('name'), Column::make('ownerThrough.name')->sortable()])
        ->filters([
            SelectFilter::make('ownerThrough.name')->options(['Zara' => 'Zara', 'Anna' => 'Anna']),
        ]);

    $query = (new TableQueryService)->buildQuery(
        baseQuery: TqsMechanic::query(),
        table: $table,
        filterValues: ['ownerThrough' => ['name' => 'Anna']],
        sortColumn: 'ownerThrough.name',
        sortDirection: 'asc',
    );
    $sql = $query->toSql();

    // A subquery for the sort; an EXISTS for the filter.
    expect(strtolower($sql))->toContain('exists')->toContain('order by (select');
    // Only Mo's owner is Anna.
    expect($query->get()->pluck('name')->all())->toBe(['Mo']);
});

it('does not join a HasManyThrough column (to-many stays display-only)', function () {
    // The many variant is to-many: a join would multiply parent rows, so it is
    // excluded (isToMany → isJoinable() false, and it is not in the whitelist).
    $table = Table::make()->model(TqsMechanic::class)->columns([
        Column::make('name'),
        Column::make('ownersThrough.name')->sortable(),
    ]);

    $sql = (new TableQueryService)->buildQuery(
        baseQuery: TqsMechanic::query(),
        table: $table,
        sortColumn: 'ownersThrough.name',
        sortDirection: 'asc',
    )->toSql();

    expect(tqsUnquoted($sql))->not->toContain('left join')
        ->and(tqsUnquoted($sql))->not->toContain('tqs_mechanics.*');
});

// ─── Stable ordering ─────────────────────────────────────────────────────────
//
// A page is a slice of an ordering, so an unordered query makes a page mean
// nothing: on PostgreSQL an UPDATE moves the row to the end of the heap, and
// editing a row on page one silently pushes an unseen record past the boundary
// of page two. The key is appended as a tiebreaker to close that.

it('orders an unsorted table by its key', function () {
    $table = Table::make()->model(TqsUser::class)->columns([Column::make('name')]);

    $query = (new TableQueryService)->buildQuery(baseQuery: TqsUser::query(), table: $table);

    // Asserted on the builder rather than the SQL string: this file also runs
    // against MySQL and PostgreSQL, which quote identifiers differently.
    expect($query->getQuery()->orders)->toBe([
        ['column' => 'tqs_users.id', 'direction' => 'asc'],
    ]);
});

it('appends the key after the active sort, not before it', function () {
    $table = Table::make()->model(TqsUser::class)->columns([Column::make('name')->sortable()]);

    $query = (new TableQueryService)->buildQuery(
        baseQuery: TqsUser::query(),
        table: $table,
        sortColumn: 'name',
        sortDirection: 'desc',
    );

    expect($query->getQuery()->orders)->toBe([
        ['column' => 'tqs_users.name', 'direction' => 'desc'],
        ['column' => 'tqs_users.id', 'direction' => 'desc'],
    ]);
});

it('appends the key after a custom sort callback, which runs outside the pipeline', function () {
    // The subtle one. A column's own sort callback is applied after the query
    // pipeline has finished, so a tiebreaker added any earlier would sit in
    // front of it and become the primary sort — silently replacing the very
    // ordering it exists to stabilise.
    $table = Table::make()
        ->model(TqsUser::class)
        ->columns([
            Column::make('name')->sortable(query: fn (Builder $q, string $direction) => $q->orderBy('email', $direction)),
        ]);

    $query = (new TableQueryService)->buildQuery(
        baseQuery: TqsUser::query(),
        table: $table,
        sortColumn: 'name',
        sortDirection: 'asc',
    );

    expect($query->getQuery()->orders)->toBe([
        ['column' => 'email', 'direction' => 'asc'],
        ['column' => 'tqs_users.id', 'direction' => 'asc'],
    ]);
});

it('does not order a grouped table by a key it cannot group on', function () {
    // PostgreSQL rejects an ordering term that is neither grouped nor aggregated.
    $table = Table::make()->model(TqsUser::class)->columns([Column::make('name')]);

    $query = (new TableQueryService)->buildQuery(
        baseQuery: TqsUser::query()->groupBy('company_id'),
        table: $table,
    );

    expect($query->getQuery()->orders)->toBeNull();
});

it('searches a hasOneThrough column through its two joins (base -> intermediate -> far)', function () {
    // A sort no longer joins, so searching is what still reaches the far table
    // through the intermediate one.
    $table = Table::make()->model(TqsMechanic::class)
        ->columns([Column::make('name'), Column::make('ownerThrough.name')->searchable()]);

    $query = (new TableQueryService)->buildQuery(
        baseQuery: TqsMechanic::query(),
        table: $table,
        search: 'Zara',
    );

    expect(substr_count(tqsUnquoted($query->toSql()), 'left join'))->toBe(2)
        ->and($query->get()->pluck('name')->all())->toBe(['Manny']);
});
