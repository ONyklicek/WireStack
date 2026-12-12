<?php

declare(strict_types=1);

namespace NyonCode\WireTable\Services;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\HasOneThrough;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Str;
use NyonCode\WireCore\Core\Metadata\MetadataRegistry;
use NyonCode\WireCore\Core\Metadata\RelationMetadata;
use NyonCode\WireCore\Core\Plugin\HookDispatch;
use NyonCode\WireCore\Core\Plugin\Hooks\TableConfiguringPayload;
use NyonCode\WireCore\Core\Plugin\Hooks\TableQueriedPayload;
use NyonCode\WireCore\Core\Plugin\Hooks\TableQueryingPayload;
use NyonCode\WireCore\Core\Plugin\HookTarget;
use NyonCode\WireCore\Core\Plugin\PluginManager;
use NyonCode\WireCore\Core\Query\FilterClause;
use NyonCode\WireCore\Core\Query\FilterDefinition;
use NyonCode\WireCore\Core\Query\JoinRegistry;
use NyonCode\WireCore\Core\Query\QueryExecutor;
use NyonCode\WireCore\Core\Query\QueryPlan;
use NyonCode\WireCore\Core\Query\QueryPlanner;
use NyonCode\WireCore\Core\Query\Search\SearchTermParser;
use NyonCode\WireCore\Core\Query\SearchClause;
use NyonCode\WireCore\Core\Query\SortClause;
use NyonCode\WireCore\Core\Query\SortDefinition;
use NyonCode\WireCore\Core\Query\StableOrder;
use NyonCode\WireCore\Foundation\Enums\Hook;
use NyonCode\WireTable\Columns\Column;
use NyonCode\WireTable\Exceptions\CustomDataSourceException;
use NyonCode\WireTable\Filters\Filter;
use NyonCode\WireTable\Filters\SelectFilter;
use NyonCode\WireTable\Support\SearchTypeGuard;
use NyonCode\WireTable\Table;

/**
 * Bridges Table configuration and Livewire state to the Core Query infrastructure.
 *
 * Converts columns, filters, search, and sorting into QueryPlanner inputs,
 * produces a QueryPlan, and executes it via QueryExecutor.
 *
 * Replaces the inline query building, accessor reflection, and metadata
 * analysis that previously lived in WithTable (~500 lines).
 */
final class TableQueryService
{
    private ?QueryPlan $lastPlan = null;

    private ?MetadataRegistry $registry = null;

    /** @var class-string<Model>|null */
    private ?string $currentModelClass = null;

    /**
     * Build the query for a table using the Core query infrastructure.
     *
     * Handles the full pipeline:
     * 1. Register model metadata
     * 2. Convert Table columns/filters/sorts → QueryPlanner inputs
     * 3. Plan the query (QueryPlanner → QueryPlan)
     * 4. Execute the plan (QueryExecutor → modified Builder)
     * 5. Apply custom callbacks that bypass the planner
     *
     * @param  Builder<Model>  $baseQuery  The base Eloquent query
     * @param  Table  $table  Table configuration
     * @param  string|null  $search  Current search term
     * @param  array<string, mixed>  $filterValues  Current filter values (keyed by filter name)
     * @param  string|null  $sortColumn  Current sort column name
     * @param  string  $sortDirection  Current sort direction
     * @param  array<string, mixed>  $columnFilterValues  Current column filter values
     * @return Builder<Model> Modified builder ready for ->get() or ->paginate()
     */
    public function buildQuery(
        Builder $baseQuery,
        Table $table,
        ?string $search = null,
        array $filterValues = [],
        ?string $sortColumn = null,
        string $sortDirection = 'asc',
        array $columnFilterValues = [],
    ): Builder {
        [$search, $sortColumn, $sortDirection] = $this->honourTableSwitches($table, $search, $sortColumn, $sortDirection);

        $modelClass = get_class($baseQuery->getModel());
        $this->currentModelClass = $modelClass;
        $this->registry = $this->buildMetadataRegistry($baseQuery, $modelClass, $table);

        // Not a hook and therefore not asked for by name: the query pipes are a
        // registry on the manager, so this one is resolved the plain way.
        $pluginManager = $this->resolvePluginManager();

        // Built once and handed to every dispatch below: it is what lets a
        // callback be scoped to one table — a resource key, the host component,
        // or the model — instead of running for every table in the application.
        $hookTarget = HookTarget::for('table', $table->getLivewireComponent(), $modelClass);

        $columns = $table->getColumns();
        $filters = $table->getFilters();

        // ── 0. Plugin hook: table.configuring ──
        //
        // One of the seven legacy names, so both dispatchers run. Asked per hook
        // rather than once for the method: each name gets its own `hasHook()`
        // short-circuit that way, and this one runs per table per render. The
        // shared `resolvePluginManager()` below stays for the query pipes, which
        // are not a hook and have no name to ask about.
        $configuringManager = HookDispatch::manager(Hook::TableConfiguring);

        if ($configuringManager !== null) {
            $payload = $configuringManager->runHook('table.configuring', [
                'table' => $table,
                'columns' => $columns,
                'filters' => $filters,
            ], $hookTarget);
            $columns = $payload['columns'] ?? $columns;
            $filters = $payload['filters'] ?? $filters;

            // Typed hook (parallel API — both array and typed hooks run)
            $typedPayload = $configuringManager->runTypedHook(
                'table.configuring',
                new TableConfiguringPayload($table, $columns, $filters, target: $hookTarget),
            );
            // A plugin hands back what it was given, perhaps changed. Anything in
            // it that is not a column or a filter would fatal further down, so it
            // is dropped here rather than there.
            $columns = array_values(array_filter($typedPayload->columns, static fn (object $c): bool => $c instanceof Column));
            $filters = array_values(array_filter($typedPayload->filters, static fn (object $f): bool => $f instanceof Filter));
        }

        // ── 0.5 What the user may ask of the columns ──
        // After the hook, so a column a plugin added answers to the same rules.
        $sortColumn = $this->honourColumnAccess($table, $columns, $sortColumn);

        // ── 1. Collect custom callbacks that bypass the planner ──
        // WARNING: custom callbacks receive the raw query builder. Using orWhere()
        // inside a callback can escape the table's base authorization scope.
        // Always use $query->where(fn($q) => $q->...) to scope conditions safely.
        $customSearchCallbacks = [];
        $customSortCallback = null;
        $customFilterCallbacks = [];
        $subRowScopedFilters = [];
        $subRowRelation = $table->getSubRowRelation();

        foreach ($columns as $column) {
            if ($column->isSearchable() && $column->canView() && $column->getSearchCallback() !== null) {
                $customSearchCallbacks[] = $column->getSearchCallback();
            }
        }

        // Check if the active sort column has a custom callback
        if ($sortColumn !== null) {
            $sortColumnObj = $this->findColumn($columns, $sortColumn);
            if ($sortColumnObj?->getSortCallback() !== null) {
                $customSortCallback = $sortColumnObj->getSortCallback();
            }
        }

        // Collect filter custom query callbacks
        foreach ($filters as $filter) {
            // data_get so dotted (relation) filter names resolve their nested state.
            $raw = data_get($filterValues, $filter->getName());
            if ($raw === null || $raw === '' || $raw === []) {
                continue;
            }
            if (! $filter->canView()) {
                continue;
            }

            // The operator the user picked travels on a copy of the filter.
            $filter = $filter->forState($raw);
            $value = $filter->extractValue($raw);
            if ($value === null || $value === '' || $value === []) {
                continue;
            }

            if ($filter->appliesToSubRows() && $subRowRelation !== null) {
                // Sub-row scoped filter — constrains children, applied below as
                // one combined whereHas + as a constraint on rollup aggregates.
                $subRowScopedFilters[] = ['filter' => $filter, 'value' => $value];
            } elseif ($filter->getQueryCallback() !== null
                || $filter->bypassesPlanner()
                || (is_array($value) && ! $filter->isMultiple())
                // A comparison one planner clause cannot say ("does not
                // contain" keeps NULLs, "is empty" has no value) — the filter
                // constrains the query itself.
                || $filter->toPlannerDefinitions($value) === []) {
                // A custom ->query() callback, a multi-field filter (NumberRange,
                // DateFilter range) or a constraint the planner can't express.
                // All route through the filter's own apply(), the single owner of
                // value normalization and callback invocation — calling the raw
                // callback here instead skipped that normalization, so a ternary
                // callback saw the string 'false' (truthy) and both options
                // produced the same rows.
                $customFilterCallbacks[] = [
                    'callback' => fn (Builder $q, mixed $v) => $filter->apply($q, $v),
                    'value' => $value,
                ];
            }
        }

        // Sub-row scoped filters: a parent survives only when at least one child
        // matches ALL active sub-row filters combined — one whereHas, not one per
        // filter, so the surviving parents actually have displayable children.
        $subRowConstraint = null;
        if ($subRowScopedFilters !== [] && $subRowRelation !== null) {
            $subRowConstraint = static function (Builder $q) use ($subRowScopedFilters): void {
                foreach ($subRowScopedFilters as $item) {
                    $item['filter']->apply($q, $item['value']);
                }
            };

            $customFilterCallbacks[] = [
                'callback' => fn (Builder $q) => $q->whereHas($subRowRelation, $subRowConstraint),
                'value' => null,
            ];
        }

        // ── 2. Build QueryPlanner inputs (only for columns/filters WITHOUT custom callbacks) ──
        $plannerColumns = $this->withoutHiddenSearch($columns);
        $plannerFilters = [
            ...$this->buildPlannerFilters($filters, $filterValues, $subRowRelation !== null),
            ...$this->buildPlannerColumnFilters($columns, $columnFilterValues),
        ];
        $plannerSorts = $this->buildPlannerSorts($sortColumn, $sortDirection, $columns, $customSortCallback !== null, $table->getDefaultSort());

        // Custom-search columns are excluded from the planner, but their callbacks
        // are OR-combined into the same search group as the default columns (see
        // ApplySearch) — so having one custom-search column no longer suppresses
        // every plain ->searchable() column. Only a non-empty term searches.
        // Not `! empty()`: that discards the perfectly good search term "0".
        $searchTerm = $search !== null && trim($search) !== '' ? $search : null;
        $searchCallbacks = $searchTerm !== null ? $customSearchCallbacks : [];

        // A column that declares what it holds for search while the box cannot
        // ask for it is refused here, before anything is typed — the alternative
        // is an empty table that never says why.
        SearchTypeGuard::assert($table, $columns);

        // How the term is read — split on spaces, ranges, wildcards — is the
        // table's configuration, and the parser is the only thing that knows it.
        $parsedSearch = $searchTerm !== null
            ? app(SearchTermParser::class)->parse($searchTerm, $table->getSearchConfig())
            : null;

        // ── 2.5 Plugin hook: table.querying (pre-plan, can force sort override) ──
        $queryingManager = HookDispatch::manager(Hook::TableQuerying);

        if ($queryingManager !== null) {
            $queryingPayload = $queryingManager->runHook('table.querying', [
                'table' => $table,
                'columns' => $columns,
                'filters' => $filters,
                'sort_column' => $sortColumn,
                'sort_direction' => $sortDirection,
                'search' => $search,
            ], $hookTarget);

            // Plugins can force sort override (e.g. SortablePlugin in reorder mode)
            if (isset($queryingPayload['force_sort_column'])) {
                $forceDirection = $queryingPayload['force_sort_direction'] ?? 'asc';
                $plannerSorts = [SortDefinition::make(
                    column: $queryingPayload['force_sort_column'],
                    direction: in_array($forceDirection, ['asc', 'desc'], true) ? $forceDirection : 'asc',
                )];
                $customSortCallback = null;
            }
        }

        // ── 3. Plan ──
        $joinRegistry = new JoinRegistry;
        $planner = new QueryPlanner($this->registry, $joinRegistry);
        $this->lastPlan = $planner->plan(
            modelClass: $modelClass,
            columns: $plannerColumns,
            filters: $plannerFilters,
            sorts: $plannerSorts,
            search: $searchTerm,
        );

        // ── 3.5 Typed plugin hook: table.querying (post-plan, pre-execute) ──
        // Plugins that only need to observe the finished plan (e.g. for logging or
        // read-only inspection) may use this typed hook. Its result is not read
        // back, and that is the whole contract: the plan exists by now, so any
        // change to it would mean planning the query a second time.
        //
        // A sort override therefore goes on the array hook at step 2.5, which runs
        // before the planner. The typed payload used to carry forceSortColumn for
        // it — filled by nothing, read by nothing — and that was removed in 2.0.
        if ($queryingManager !== null) {
            $queryingManager->runTypedHook(
                'table.querying',
                new TableQueryingPayload($table, $this->lastPlan, $baseQuery, target: $hookTarget),
            );
        }

        // ── 4. Execute plan (with plugin pipes appended) ──
        $executor = new QueryExecutor;

        if ($pluginManager !== null) {
            $pluginPipes = $pluginManager->getQueryPipes();
            if ($pluginPipes !== []) {
                $executor = $executor->withPipes([
                    ...$executor->getDefaultPipes($baseQuery, $parsedSearch, $searchCallbacks),
                    ...array_values($pluginPipes),
                ]);
            }
        }

        $query = $executor->execute($baseQuery, $this->lastPlan, $parsedSearch, $searchCallbacks);

        // ── 4.4 Explicit eager-load hints (Column::loadRelations()) ──
        // For relations a display/url/color closure dereferences per row but which
        // have no column path, so the planner cannot discover them. Without this the
        // relation lazy-loads once per row (an N+1 the framework can't see inside a
        // closure); with() is additive and Laravel de-dupes against planned loads.
        /** @var array<int, string> $extraEagerLoads */
        $extraEagerLoads = [];
        foreach ($columns as $column) {
            foreach ($column->getEagerLoadRelations() as $relation) {
                $extraEagerLoads[] = $relation;
            }
        }
        if ($extraEagerLoads !== []) {
            // with() de-dupes internally against the planned eager loads.
            $query->with($extraEagerLoads);
        }

        // ── 4.5 Apply aggregate subqueries (withCount, withSum, etc.) ──
        // Rollups over the sub-row relation honour active sub-row scoped filters,
        // so rollup cells and footer grand totals reflect the filtered children.
        $query = app(AggregateSubqueries::class)->apply($query, $columns, $subRowRelation, $subRowConstraint);

        // ── 4.6 Sub-row presence count (Table::subRowsHideWhenEmpty()) ──
        // Hiding the expander on childless rows is a per-row question; asked
        // per row it is a query per row. Answered here it is one subquery for
        // the page, constrained exactly as the displayed children are.
        if ($subRowRelation !== null && $table->hidesSubRowsWhenEmpty()) {
            $subRowQueryCallback = $table->getSubRowQueryCallback();

            $query = app(AggregateSubqueries::class)->applySubRowPresence(
                $query,
                $subRowRelation,
                Table::SUB_ROWS_PRESENCE_COUNT,
                static function ($related) use ($subRowQueryCallback, $subRowConstraint): void {
                    if ($subRowQueryCallback !== null) {
                        $subRowQueryCallback($related);
                    }

                    if ($subRowConstraint !== null) {
                        $subRowConstraint($related);
                    }
                },
            );
        }

        // ── 5. Apply custom callbacks (these bypass the planner) ──
        // Custom search callbacks are applied inside the executor's search group
        // (see ApplySearch) so they OR-combine with the default-column search.

        // Custom sort callback
        if ($customSortCallback !== null) {
            $query = call_user_func($customSortCallback, $query, $sortDirection);
        }

        // Custom filter callbacks
        foreach ($customFilterCallbacks as $item) {
            $query = call_user_func($item['callback'], $query, $item['value']);
        }

        // Column header filters that the planner cannot express as a single
        // column/operator/value clause (date whereDate, boolean "= false OR
        // IS NULL", or a custom ->filterUsing() callback) are applied here,
        // post-planner, through the canonical Column::applyFilter(). The rest
        // were folded into the QueryPlanner as FilterDefinitions above, so join
        // handling + qualification are shared with panel filters.
        foreach ($columns as $column) {
            if (! $column->isFilterable() || ! $column->canView()) {
                continue;
            }
            $raw = $columnFilterValues[$column->getName()] ?? null;
            $filter = $column->getFilter()?->forState($raw);
            $value = $filter?->extractValue($raw);
            if ($value === null || $value === '' || $value === []) {
                continue;
            }
            // Skip filters already expressed in the plan.
            if ($filter->toPlannerDefinitions($value) !== []) {
                continue;
            }

            $query = $column->applyFilter($query, $raw);
        }

        // ── 5.9 Give the ordering a tiebreaker ──
        // Last, deliberately: everything above may order, including a column's
        // own sort callback, and a tiebreaker applied before them would become
        // the primary sort instead. Without it a page is a slice of an undefined
        // order — see StableOrder for what that costs on PostgreSQL.
        app(StableOrder::class)->apply($query);

        // ── 6. Plugin hook: table.queried (post-execution observation) ──
        $queriedManager = HookDispatch::manager(Hook::TableQueried);

        if ($queriedManager !== null) {
            $queriedManager->runHook('table.queried', [
                'table' => $table,
                'query' => $query,
                'plan' => $this->lastPlan,
            ], $hookTarget);

            $queriedManager->runTypedHook(
                'table.queried',
                new TableQueriedPayload($table, $query, $this->lastPlan, target: $hookTarget),
            );
        }

        return $query;
    }

    /**
     * Get the last QueryPlan built by buildQuery().
     * Useful for debugging and the debugQueryPlan() feature.
     */
    /**
     * The table's state as a plan a custom data source can answer.
     *
     * The Eloquent path plans against a model (metadata, joins, casts) and
     * executes on a builder; a `DataSource` gets neither — only the plan. So
     * this builds one from the model-agnostic definitions that path starts
     * from (the column's sort target, its searchable columns, and
     * `Filter::toSourceDefinitions()` — the planner's filter mapping plus the
     * comparisons that path leaves to a filter's apply()) and stops there. A dotted column is marked as a
     * relation, which a source that cannot join refuses by name.
     *
     * Whatever exists only as an Eloquent callback — a filter's `query()`, a
     * DateFilter, a column's `searchUsing()` / `sortUsing()` — has nothing to
     * say to a source, and is refused the moment it is used rather than
     * silently ignored.
     *
     * @param  array<string, mixed>  $filterValues
     * @param  array<string, mixed>  $columnFilterValues
     */
    public function planForSource(
        Table $table,
        ?string $search = null,
        array $filterValues = [],
        ?string $sortColumn = null,
        string $sortDirection = 'asc',
        array $columnFilterValues = [],
    ): QueryPlan {
        [$search, $sortColumn, $sortDirection] = $this->honourTableSwitches($table, $search, $sortColumn, $sortDirection);

        $source = $table->getDataSource()::class;
        $columns = $table->getColumns();
        $sortColumn = $this->honourColumnAccess($table, $columns, $sortColumn);

        $filters = [];

        foreach ($table->getFilters() as $filter) {
            $raw = data_get($filterValues, $filter->getName());

            if ($raw === null || $raw === '' || $raw === [] || ! $filter->canView()) {
                continue;
            }

            // Emptiness is asked of the extracted value, not the raw state: a
            // DateFilter's untouched state is ['from' => null, 'to' => null],
            // and a filter nobody set must cost nothing, whatever it maps to.
            $filter = $filter->forState($raw);
            $value = $filter->extractValue($raw);

            if ($value === null || $value === '' || $value === [] || (is_array($value) && array_filter($value, static fn ($v): bool => $v !== null && $v !== '') === [])) {
                continue;
            }

            if ($filter->getQueryCallback() !== null || $filter->bypassesPlanner()) {
                throw CustomDataSourceException::filterNeedsQuery($filter->getName(), $source);
            }

            // The source mapping, not the planner's: what the model path leaves
            // to apply() ("does not contain", "is empty"…) has no query to
            // constrain here and must reach the source as a clause.
            array_push($filters, ...$filter->toSourceDefinitions($value));
        }

        array_push($filters, ...$this->buildPlannerColumnFilters($columns, $columnFilterValues, source: $source));

        $term = $search !== null && trim($search) !== '' ? $search : null;
        $searchClauses = [];

        if ($term !== null) {
            foreach ($columns as $column) {
                if (! $column->isSearchable() || ! $column->canView()) {
                    continue;
                }

                if ($column->getSearchCallback() !== null) {
                    throw CustomDataSourceException::needsQuery($source);
                }

                $targets = $column->getSearchColumns() !== [] ? $column->getSearchColumns() : [$column->getName()];

                foreach ($targets as $target) {
                    $searchClauses[] = new SearchClause(column: $target, isRelation: str_contains($target, '.'));
                }
            }
        }

        if ($sortColumn !== null && $this->findColumn($columns, $sortColumn)?->getSortCallback() !== null) {
            throw CustomDataSourceException::needsQuery($source);
        }

        $sorts = array_map(
            static fn (SortDefinition $sort): SortClause => new SortClause(
                column: $sort->column,
                direction: $sort->direction,
                sqlExpression: $sort->sqlExpression,
                isRelation: $sort->relationPath !== null,
            ),
            $this->buildPlannerSorts($sortColumn, $sortDirection, $columns, false, $table->getDefaultSort()),
        );

        return $this->lastPlan = new QueryPlan(
            filters: array_map(
                static fn (FilterDefinition $filter): FilterClause => new FilterClause(
                    column: $filter->column,
                    operator: $filter->operator,
                    value: $filter->value,
                    sqlExpression: $filter->sqlExpression,
                    isRelation: $filter->relationPath !== null,
                ),
                $filters,
            ),
            searchClauses: $searchClauses,
            sortClauses: $sorts,
            searchTerm: $term,
            parsedSearch: $term !== null
                ? app(SearchTermParser::class)->parse($term, $table->getSearchConfig())
                : null,
        );
    }

    public function getLastPlan(): ?QueryPlan
    {
        return $this->lastPlan;
    }

    /**
     * Get the MetadataRegistry used by the last buildQuery() call.
     */
    public function getLastRegistry(): ?MetadataRegistry
    {
        return $this->registry;
    }

    /**
     * Resolve the PluginManager if it is registered in the container.
     */
    private function resolvePluginManager(): ?PluginManager
    {
        if (! app()->bound(PluginManager::class)) {
            return null;
        }

        return app(PluginManager::class);
    }

    /**
     * The shared MetadataRegistry, taught the base model and its relations.
     *
     * The container's singleton rather than a fresh registry: what a model's
     * table, key and casts are, and what a belongs-to joins to, is a fact about
     * the class, and rebuilding it for every render, poll, count and export
     * re-read the model and called every relation a column names. A model is
     * registered once; a relation hop already known is walked without calling
     * it ({@see registerRelationChain()}).
     *
     * @param  Builder<Model>  $baseQuery
     * @param  class-string<Model>  $modelClass
     */
    private function buildMetadataRegistry(Builder $baseQuery, string $modelClass, Table $table): MetadataRegistry
    {
        $registry = app(MetadataRegistry::class);

        // Register the base model — auto-extracts table name, primary key, casts, fillable, relations
        $model = $baseQuery->getModel();
        $relations = $this->discoverRelationsFromColumns($table);

        if (! $registry->hasModel($modelClass)) {
            $registry->registerModel($modelClass, $relations);
        }

        // Register related models that columns reference
        foreach ($relations as $relationName) {
            $this->registerRelationChain($registry, $model, $relationName);
        }

        return $registry;
    }

    /**
     * Discover relation names from table columns and filters.
     *
     * @return array<int, string>
     */
    private function discoverRelationsFromColumns(Table $table): array
    {
        $relations = [];

        foreach ($table->getColumns() as $column) {
            $relation = $column->getRelation();
            if ($relation !== null && ! in_array($relation, $relations, true)) {
                $relations[] = $relation;
            }
        }

        foreach ($table->getFilters() as $filter) {
            if ($filter->getRelation()) {
                $relation = $filter->getRelation();
                if (! in_array($relation, $relations, true)) {
                    $relations[] = $relation;
                }
            }
        }

        return $relations;
    }

    /**
     * Register a relation chain (e.g., "user.company") into the registry.
     *
     * Registers the related models, and — for a belongs-to hop — the relation
     * metadata that lets QueryPlanner emit a LEFT JOIN so the column is sortable
     * and filterable in SQL (docs: "Simple belongsTo relations -> LEFT JOIN").
     * Only belongs-to is registered: it is the one relation whose join keys the
     * planner's join builder handles correctly and the only join the docs
     * promise. Every other relation stays join-less (getRelation() -> null ->
     * no join), so a hasOne-through can never be mis-joined as a plain hasOne.
     */
    private function registerRelationChain(MetadataRegistry $registry, Model $model, string $relationPath): void
    {
        $parts = explode('.', $relationPath);
        $current = $model;

        foreach ($parts as $part) {
            // A hop an earlier query already learned: follow it without calling
            // the relation again. Only joinable hops are ever registered, and
            // each knows the model it leads to.
            $known = $registry->getRelation(get_class($current), $part);

            if ($known !== null && $known->relatedModel !== null) {
                $current = new $known->relatedModel;

                continue;
            }

            $methodName = Str::camel($part);
            if (! method_exists($current, $methodName)) {
                return;
            }

            try {
                $relationInstance = $current->{$methodName}();

                // A method of that name that is not a relation ends the walk.
                if (! $relationInstance instanceof Relation) {
                    return;
                }

                $relatedModel = $relationInstance->getRelated();
                $relatedClass = get_class($relatedModel);

                if (! $registry->hasModel($relatedClass)) {
                    $registry->registerModel($relatedClass);
                }

                // Register the singular relations the join builder can key:
                // BelongsTo (FK on parent), HasOne (FK on related), and
                // HasOneThrough (two joins via an intermediate table). All are
                // singular, so a join yields one row per parent. Deliberately NOT
                // `isJoinable()`: it would also admit nothing extra here, but the
                // explicit instanceof list keeps mis-joinable shapes out by design.
                if ($relationInstance instanceof BelongsTo
                    || $relationInstance instanceof HasOne
                    || $relationInstance instanceof HasOneThrough) {
                    $registry->registerRelation(
                        get_class($current),
                        RelationMetadata::fromRelation($part, get_class($current), $relationInstance),
                    );
                }

                $current = $relatedModel;
            } catch (\Throwable) {
                // A probe, not a call that must succeed: this walks a dot path
                // segment by segment to learn what it can join, and a segment
                // that is not a real relation (or needs state to resolve) simply
                // ends the walk. The registry keeps whatever the earlier
                // segments taught it and the planner falls back to eager loading
                // for the rest — nothing the caller asked for is discarded.
                return;
            }
        }
    }

    /**
     * Convert active filter values + Filter config → FilterDefinition[] for the planner.
     *
     * Column-level filters are not converted here; they are applied post-planner
     * via Column::applyFilter() in buildQuery().
     *
     * @param  array<int, Filter>  $filters
     * @param  array<string, mixed>  $filterValues
     * @return array<int, FilterDefinition>
     */
    private function buildPlannerFilters(
        array $filters,
        array $filterValues,
        bool $subRowsEnabled = false,
    ): array {
        $this->enrichSelectFiltersWithEnumOptions($filters);

        $definitions = [];

        // Global filters (without custom query callbacks — those are handled post-plan)
        foreach ($filters as $filter) {
            // data_get so dotted (relation) filter names resolve their nested state.
            $raw = data_get($filterValues, $filter->getName());
            if ($raw === null || $raw === '' || $raw === []) {
                continue;
            }
            if (! $filter->canView()) {
                continue;
            }
            // Skip filters with custom query callbacks — they bypass the planner
            if ($filter->getQueryCallback() !== null) {
                continue;
            }
            // Sub-row scoped and planner-incompatible filters route through apply()
            if ($filter->bypassesPlanner() || ($filter->appliesToSubRows() && $subRowsEnabled)) {
                continue;
            }

            $filter = $filter->forState($raw);
            $value = $filter->extractValue($raw);
            if ($value === null || $value === '' || $value === []) {
                continue;
            }

            // Delegate to the filter's own planner mapping — mirroring the column
            // header path (buildPlannerColumnFilters). A generic `=` here ignored
            // TextFilter's LIKE (and any subclass operator), so a standalone
            // ->filters([TextFilter::make(...)]) did an exact match, not a search.
            foreach ($filter->toPlannerDefinitions($value) as $definition) {
                $definitions[] = $definition;
            }
        }

        // Column header filters are added by buildPlannerColumnFilters().

        return $definitions;
    }

    /**
     * Convert active column header-filter values → FilterDefinition[] for the
     * planner. Each column delegates to its canonical Filter's
     * toPlannerDefinitions(); filters the planner cannot express (date, boolean,
     * custom callbacks) return [] and are applied post-planner via
     * Column::applyFilter() in buildQuery().
     *
     * `$source` — the custom data source's class — asks for
     * Filter::toSourceDefinitions() instead: a source has no query to apply a
     * filter to afterwards, so a header filter that only applies itself as one
     * is refused by name, as a panel filter is, rather than dropped.
     *
     * @param  array<int, Column>  $columns
     * @param  array<string, mixed>  $columnFilterValues
     * @return array<int, FilterDefinition>
     */
    private function buildPlannerColumnFilters(array $columns, array $columnFilterValues, ?string $source = null): array
    {
        $definitions = [];

        foreach ($columns as $column) {
            $filter = $column->getFilter();
            if ($filter === null || ! $filter->canView() || ! $column->canView()) {
                continue;
            }

            $raw = $columnFilterValues[$column->getName()] ?? null;
            $filter = $filter->forState($raw);
            $value = $filter->extractValue($raw);
            if ($value === null || $value === '' || $value === []) {
                continue;
            }

            if ($source === null) {
                array_push($definitions, ...$filter->toPlannerDefinitions($value));

                continue;
            }

            if ($filter->getQueryCallback() !== null || $filter->bypassesPlanner()) {
                throw CustomDataSourceException::filterNeedsQuery($column->getName(), $source);
            }

            foreach ($filter->toSourceDefinitions($value) as $definition) {
                $definitions[] = $definition;
            }
        }

        return $definitions;
    }

    /**
     * Auto-populate SelectFilter options from Eloquent enum casts when the
     * filter has no explicit options set. Users can override at any time by
     * calling ->options([...]) on the filter.
     *
     * @param  array<int, Filter>  $filters
     */
    private function enrichSelectFiltersWithEnumOptions(array $filters): void
    {
        if ($this->registry === null || $this->currentModelClass === null) {
            return;
        }

        if (! $this->registry->hasModel($this->currentModelClass)) {
            return;
        }

        $modelMeta = $this->registry->getModelMetadata($this->currentModelClass);

        foreach ($filters as $filter) {
            if (! ($filter instanceof SelectFilter) || $filter->getOptions() !== []) {
                continue;
            }

            $cast = $modelMeta->getCast($filter->getColumn());

            if ($cast === null || ! enum_exists($cast)) {
                continue;
            }

            $options = [];

            /** @var class-string<\UnitEnum> $enumClass */
            $enumClass = $cast;

            foreach ($enumClass::cases() as $case) {
                $key = $case instanceof \BackedEnum ? (string) $case->value : $case->name;
                $options[$key] = $case->name;
            }

            $filter->options($options);
        }
    }

    /**
     * A table that is not searchable or not sortable refuses the term and the
     * sort it was handed, not only the controls that would have set them: a
     * shared `?sort=` URL, a saved view from before the switch, or a client
     * writing the entangled state would otherwise still filter or re-order the
     * rows with nothing on screen to show it. An unsortable table keeps its own
     * `defaultSort()` — that is the developer's order, not the user's.
     *
     * @return array{0: string|null, 1: string|null, 2: string}
     */
    private function honourTableSwitches(Table $table, ?string $search, ?string $sortColumn, string $sortDirection): array
    {
        if (! $table->isSearchable()) {
            $search = null;
        }

        if (! $table->isSortable()) {
            $sortColumn = $table->getDefaultSort();
            $sortDirection = $table->getDefaultSortDirection();
        }

        // The direction is posted state: anything but desc is asc, so neither
        // the planner nor a sortUsing() callback is ever handed the raw string.
        $sortDirection = strtolower(trim($sortDirection)) === 'desc' ? 'desc' : 'asc';

        return [$search, $sortColumn, $sortDirection];
    }

    /**
     * The sort the user asked for, if it is one the header offers them: a
     * column they may view that is sortable. Anything else — a column hidden
     * from them, one that never had a sort control, a name that is no column —
     * gives way to the table's own default, which is the developer's choice and
     * answers to no such check.
     *
     * @param  array<int, Column>  $columns
     */
    private function honourColumnAccess(Table $table, array $columns, ?string $sortColumn): ?string
    {
        if ($sortColumn === null || $sortColumn === $table->getDefaultSort()) {
            return $sortColumn;
        }

        $column = $this->findColumn($columns, $sortColumn);

        return $column !== null && $column->canView() && $column->isSortable()
            ? $sortColumn
            : $table->getDefaultSort();
    }

    /**
     * The columns as the planner should search them: one the user may not view
     * stays in the plan (its select, its joins) but answers no search term —
     * matching on it would tell the user what it holds.
     *
     * @param  array<int, Column>  $columns
     * @return array<int, Column>
     */
    private function withoutHiddenSearch(array $columns): array
    {
        return array_map(
            static fn (Column $column): Column => $column->isSearchable() && ! $column->canView()
                ? (clone $column)->searchable(false)
                : $column,
            $columns,
        );
    }

    /**
     * Convert sort state → SortDefinition[] for the planner.
     *
     * The user's sort reaches here already held to the header
     * ({@see honourColumnAccess()}): a declared, sortable column. The table's
     * own `defaultSort()` answers to no such check, so it is honoured as
     * written — a column the table declares but does not offer to sort by, or
     * an attribute it shows no column for (`created_at`, `position`, a dotted
     * relation path). A name that is no attribute fails in SQL, where a typo
     * belongs, instead of listing the rows in whatever order the database
     * chose.
     *
     * @param  array<int, Column>  $columns
     * @return array<int, SortDefinition>
     */
    private function buildPlannerSorts(
        ?string $sortColumn,
        string $sortDirection,
        array $columns,
        bool $hasCustomCallback,
        ?string $defaultSort = null,
    ): array {
        if ($sortColumn === null || $hasCustomCallback) {
            return [];
        }

        $columnObj = $this->findColumn($columns, $sortColumn);

        if ($sortColumn === $defaultSort && ($columnObj === null || ! $columnObj->isSortable())) {
            return [SortDefinition::make(
                column: $columnObj?->getSortColumn() ?? $sortColumn,
                direction: $sortDirection,
            )];
        }

        if ($columnObj === null || ! $columnObj->isSortable()) {
            return [];
        }

        // Ask the column what it orders by rather than reusing the name the
        // header was clicked under. For an ordinary column the two are the same
        // string; for a composite one they are not, and a SplitColumn named for
        // the group it draws would otherwise reach SQL as a column that does
        // not exist.
        $sortTarget = $columnObj->getSortColumn();
        if ($sortTarget === null) {
            return [];
        }

        // A rollup column orders by the alias its withCount()/withSum() subquery
        // is selected under, which only the select list knows — qualified with
        // the base table it named a column that does not exist (a 500 on the
        // documented `->counts('posts')->sortable()`).
        if ($columnObj->isAggregate() && $sortTarget === $columnObj->getAggregateAttribute()) {
            return [SortDefinition::selectAlias($sortTarget, $sortDirection)];
        }

        return [SortDefinition::make(
            column: $sortTarget,
            direction: $sortDirection,
        )];
    }

    /**
     * Find a column by name.
     *
     * @param  array<int, Column>  $columns
     */
    private function findColumn(array $columns, string $name): ?Column
    {
        foreach ($columns as $column) {
            if ($column->getName() === $name) {
                return $column;
            }
        }

        return null;
    }
}
