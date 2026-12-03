<?php

declare(strict_types=1);

namespace NyonCode\WireTable\Concerns;

use Illuminate\Contracts\Pagination\CursorPaginator;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Contracts\Pagination\Paginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation as EloquentRelation;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use NyonCode\WireCore\Foundation\Attributes\ServerOnly;
use NyonCode\WireTable\Filters\Filter;
use NyonCode\WireTable\Services\SubRowFilters;

/**
 * Expanding a row to show its children.
 *
 * A host concern: these are the endpoints the expand chevrons, the sub-row
 * filter bar and "show all" call, so they stay on the Livewire component. The
 * filter *rules* are {@see SubRowFilters}'.
 *
 * Expansion is one state, not two. A *baseline* says whether rows start open
 * (`rows.expandAll`, falling back to the table's subRowsDefaultExpanded()), and
 * `rows.expanded` lists only the rows that differ from it. The master toggle
 * flips the baseline, so "expand everything" survives pagination and applies to
 * rows the user has never seen — the behaviour the old, page-scoped expand-all
 * and the redundant flatten flag only approximated between them.
 *
 * The subtlety worth reading before touching getSubRows(): children are
 * eager-loaded for the whole page in one query to avoid N+1, but that fast path
 * is only safe when no sub-row filter is active and the loaded set is complete.
 * A limited eager load (subRowsLimit) ships a *_count alongside so a later
 * "show all" can tell it is looking at a partial set and fall back to querying
 * that parent. Get this wrong and the table silently shows the wrong children.
 */
trait CanExpandSubRows
{
    /**
     * Toggle expansion of a parent row to show/hide its sub-rows.
     */
    public function toggleRowExpansion(mixed $recordKey): void
    {
        // A table without a toggle (subRowsExpandable(false)) is always open;
        // there is nothing a request could move.
        if (! $this->getTable()->isSubRowsExpandable()) {
            return;
        }

        $key = (string) $recordKey;
        $expanded = $this->tableState->get('rows.expanded', []);

        if (in_array($key, $expanded, true)) {
            $expanded = array_values(array_diff($expanded, [$key]));
        } else {
            $expanded[] = $key;
        }

        $this->tableState->set('rows.expanded', $expanded);
    }

    /**
     * Whether rows start expanded: the user's own choice when they made one,
     * the table's subRowsDefaultExpanded() config otherwise.
     */
    #[ServerOnly]
    public function expandsSubRowsByDefault(): bool
    {
        if (! $this->getTable()->isSubRowsExpandable()) {
            return true;
        }

        $override = $this->tableState->get('rows.expandAll');

        return $override === null
            ? $this->getTable()->isSubRowsDefaultExpanded()
            : (bool) $override;
    }

    /**
     * Move the expansion baseline, dropping the per-row exceptions it makes
     * meaningless.
     *
     * Deliberately reads no records: the old page-scoped version resolved the
     * page first, which both left rows on other pages behind and consumed the
     * record cache before eagerLoadSubRows() could see the new expansion (one
     * query per open parent, and unfiltered children when the caller's own
     * query had already eager-loaded the relation).
     */
    public function setSubRowsExpandAll(bool $expand): void
    {
        $table = $this->getTable();

        if (! $table->hasSubRows() || ! $table->isSubRowsExpandable()) {
            return;
        }

        $this->tableState->set('rows.expandAll', $expand);
        $this->tableState->set('rows.expanded', []);

        $this->persistViewPreferences();
    }

    /**
     * Master expand/collapse — the chevron above the row chevrons, and what
     * ⌥/Alt-clicking a row chevron triggers.
     */
    public function toggleAllRowExpansion(): void
    {
        // This one setting is shown in two places on opposite sides of the
        // `data-region` island: the chevron in the header row, and the "expand on
        // every row" checkbox in the toolbar's view menu. Livewire targets the
        // nearest enclosing island automatically, so the chevron's click would
        // come back as the region alone and leave the checkbox showing the old
        // value — `verify-subrows-expansion.mjs` is what noticed.
        //
        // So this write opts out of island rendering and takes the full render.
        // It is a once-in-a-while table-wide switch, not a per-row or per-keystroke
        // path, and the two controls agreeing is worth more than the saving.
        //
        // `forceRender()` rather than the `skipIslandsRender()` this used to call:
        // Livewire removed that pair in v4.4.1 along with the store flag behind it
        // (it existed to serve `#[Renderless]`, which now reads the attribute off
        // the method instead). What is left is the switch that outranks the
        // `skipRender()` the island path takes — set before the method returns, so
        // it is already there when that path runs.
        $this->forceRender();

        $this->setSubRowsExpandAll(! $this->expandsSubRowsByDefault());
    }

    /**
     * Expand every row, including rows on pages not yet visited.
     */
    public function expandAllRows(): void
    {
        $this->setSubRowsExpandAll(true);
    }

    /**
     * Collapse every row.
     */
    public function collapseAllRows(): void
    {
        $this->setSubRowsExpandAll(false);
    }

    /**
     * Check if a row is expanded.
     */
    #[ServerOnly]
    public function isRowExpanded(mixed $recordKey): bool
    {
        // subRowsExpandable(false) means "always open, no toggle". Without this
        // the rows had neither: no chevron to open them, and a baseline of
        // "collapsed" that kept every panel shut.
        $table = $this->getTable();

        if ($table->hasSubRows() && ! $table->isSubRowsExpandable()) {
            return true;
        }

        $expanded = $this->tableState->get('rows.expanded', []);
        $isException = in_array((string) $recordKey, $expanded, true);

        // Against a default-expanded baseline the list tracks *collapsed* rows.
        return $this->expandsSubRowsByDefault() ? ! $isException : $isException;
    }

    /**
     * Whether answering a write with row partials for these keys leaves the
     * expander column where the last full render put it.
     *
     * The column is a property of the page ({@see Table::showsExpanderColumnFor()}),
     * but a row partial redraws one row and leaves the header, the filter row
     * and the footer alone. That is only safe while the answer cannot move:
     * the table decides sub-rows the same way for every record, or some row
     * this write did NOT touch still has them — then the column was there
     * before and is there after. Otherwise the changed rows may be the ones
     * deciding it (a subRowsVisible() closure over the edited attribute), and
     * the caller renders the region instead, the way it does for an edit to the
     * column the table groups by.
     *
     * @param  iterable<mixed>  $records  The page.
     * @param  array<int, int|string>  $changedKeys
     */
    protected function rowPartialsKeepExpanderColumn(iterable $records, array $changedKeys): bool
    {
        $table = $this->getTable();

        if (! $table->hasSubRows() || ! $table->decidesSubRowsPerRecord()) {
            return true;
        }

        $changed = array_flip(array_map('strval', $changedKeys));
        $key = $table->getPrimaryKey();

        foreach ($records as $record) {
            if (! isset($changed[(string) $record->{$key}]) && $table->hasSubRowsFor($record)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Get sub-rows for a parent record.
     * Applies sub-row filters if enabled.
     * When no relation is set, returns the record itself as a single-item collection.
     */
    #[ServerOnly]
    public function getSubRows(mixed $record): Collection
    {
        $table = $this->getTable();

        // hasSubRowsFor() folds in hasSubRows(); it also stops detail-row mode
        // from handing back the record itself for a rejected parent.
        if (! $table->hasSubRowsFor($record)) {
            return collect();
        }

        // No relation — detail row mode: show the record itself
        if ($table->getSubRowRelation() === null) {
            return collect([$record]);
        }

        // Resolve active sort and "show all" flag for this specific parent.
        $relation = $table->getSubRowRelation();
        $sort = $this->getSubRowSort();
        $parentKey = $record->getKey();
        $showAll = (bool) ($this->tableState->get('rows.subRowsShowAll', [])[$parentKey] ?? false);

        // Fast path: sub-rows were eager-loaded for the whole page in one query
        // (see eagerLoadSubRows). Read from memory instead of querying per parent.
        //
        // Only safe when no sub-row filters are active. The relation may also be
        // eager-loaded by the caller's base query (e.g. Invoice::with('items')),
        // in which case the loaded set is unfiltered — fall through to the query
        // path so active rows.subRowFilters are honoured.
        if ($record->relationLoaded($relation) && ! $this->hasActiveSubRowFilters()) {
            $items = $record->getRelation($relation);

            // A limited eager load (subRowsLimit) ships a loadCount alongside.
            // If show-all was enabled after loading, memory holds only `limit`
            // rows — fall through to the query for this parent's full set.
            $loadedCount = $this->getLoadedSubRowCount($record);
            $isPartialLoad = $loadedCount !== null && $items->count() < $loadedCount;

            if (! ($showAll && $isPartialLoad)) {
                if (! $showAll && $table->getSubRowsLimit()) {
                    $items = $items->take($table->getSubRowsLimit());
                }

                return $items->values();
            }
        }

        $query = $table->getSubRowsQuery($record, $sort, applyLimit: ! $showAll);

        // Main-table filters scoped to sub-rows (Filter::subRows()) constrain
        // the displayed children the same way they constrained the parents.
        $query = $this->applySubRowScopedFilters($query);

        // Apply sub-row filters
        $query = $this->applyInteractiveSubRowFilters($query);

        return $query->get();
    }

    /**
     * Eager-load sub-rows for the records that will actually render them
     * (expanded rows, or every row in flatten mode), in a single query —
     * replacing the per-parent N+1 queries.
     *
     * Skipped when sub-row filters are active, since per-parent filtering with
     * custom filter callbacks can't be expressed safely inside one eager-load
     * closure; those fall back to the per-parent query path in getSubRows().
     *
     * @param  LengthAwarePaginator<int, Model>|Paginator<int, Model>|CursorPaginator<int, Model>|Collection<int, Model>  $records
     */
    protected function eagerLoadSubRows(LengthAwarePaginator|Paginator|CursorPaginator|Collection $records): void
    {
        $table = $this->getTable();

        if (! $table->hasSubRows() || $table->getSubRowRelation() === null) {
            return;
        }

        // Don't eager-load when sub-row filters are active (correctness over speed).
        if ($this->hasActiveSubRowFilters()) {
            return;
        }

        $collection = $records instanceof Collection ? $records : $records->getCollection();
        if ($collection->isEmpty()) {
            return;
        }

        // Only load sub-rows that will be displayed. isRowExpanded() already
        // folds in the baseline, so an "everything open" table naturally
        // targets the whole page — hasSubRowsFor() then drops the parents whose
        // panel that baseline would open but subRowsVisible() never renders.
        $target = $collection->filter(
            fn ($record) => $this->isRowExpanded($record->getKey()) && $table->hasSubRowsFor($record),
        );

        if ($target->isEmpty()) {
            return;
        }

        $relation = $table->getSubRowRelation();
        $sort = $this->getSubRowSort();
        $callback = $table->getSubRowQueryCallback();
        $limit = $table->getSubRowsLimit();

        $constrain = function ($query) use ($table, $sort, $callback) {
            if ($callback) {
                $query = $callback($query) ?? $query;
            }

            // Sub-row scoped main filters are global (same constraint for every
            // parent), so unlike interactive per-parent filters they are safe
            // to express inside the single eager-load closure.
            $this->applySubRowScopedFilters($query);

            $sortColumn = $sort['column'] ?? $table->getSubRowsDefaultSort();
            $sortDirection = $sort['direction'] ?? $table->getSubRowsDefaultSortDirection();

            if ($sortColumn !== null && $table->isSubRowColumnSortable($sortColumn)) {
                $query->orderBy($sortColumn, $sortDirection === 'desc' ? 'desc' : 'asc');
            }
        };

        // No display limit, or the framework can't limit an eager load per
        // parent (Laravel < 11): load the full sets in one query. getSubRows()
        // applies the display limit in memory and counts the loaded relation,
        // so behaviour stays correct — only the memory win is lost.
        if (! $limit || ! $this->supportsPerParentEagerLimit()) {
            $target->load([$relation => $constrain]);

            return;
        }

        // With a limit, loading full child sets just to count them wastes
        // memory on large relations. Parents flagged "show all" still need the
        // full set; the rest load only `limit` rows per parent (native
        // eager-load limit — window function) plus an exact count for the
        // "show more" affordance (read via getSubRowsTotalCount()).
        $showAll = $this->tableState->get('rows.subRowsShowAll', []);

        [$fullTargets, $limitedTargets] = $target->partition(
            fn ($record) => (bool) ($showAll[$record->getKey()] ?? false),
        );

        if ($fullTargets->isNotEmpty()) {
            $fullTargets->load([$relation => $constrain]);
        }

        if ($limitedTargets->isNotEmpty()) {
            $limitedTargets->load([$relation => function ($query) use ($constrain, $limit) {
                $constrain($query);
                $query->limit($limit);
            }]);

            // Counts ignore ordering — apply only the row constraints.
            $limitedTargets->loadCount([$relation => function ($query) use ($callback) {
                if ($callback) {
                    $query = $callback($query) ?? $query;
                }

                $this->applySubRowScopedFilters($query);
            }]);
        }
    }

    /**
     * Whether the framework can limit an eager load per parent.
     *
     * Per-parent eager-load limits (a window function under the hood) arrived
     * in Laravel 11 via Query\Builder::groupLimit(). On Laravel 10 calling
     * ->limit() inside an eager-load closure applies a single global LIMIT
     * across all parents, so the limited fast path must be skipped there.
     */
    protected function supportsPerParentEagerLimit(): bool
    {
        return method_exists(\Illuminate\Database\Query\Builder::class, 'groupLimit');
    }

    /**
     * Reset sub-row filters.
     *
     * Clears each slot back to its empty value rather than dropping the keys —
     * emptying the array would undo the mount-time seed, and a select control
     * whose entangled path no longer exists silently stops writing (the same
     * entangle-no-op the seed exists to avoid).
     */
    public function resetSubRowFilters(): void
    {
        $table = $this->getTable();

        if (! $table->isSubRowsFilterable()) {
            $this->tableState->set('rows.subRowFilters', []);

            return;
        }

        $cleared = [];
        foreach ($table->getSubRowColumns() as $column) {
            if ($column->isFilterable()) {
                $cleared[$column->getName()] = $column->filterExpectsArray() ? [] : null;
            }
        }

        $this->tableState->set('rows.subRowFilters', $cleared);
    }

    /**
     * Main-table filters scoped to the sub-row relation (Filter::subRows())
     * paired with their active values.
     *
     * @return array<int, array{0: Filter, 1: mixed}>
     */
    protected function getActiveSubRowScopedFilters(): array
    {
        return app(SubRowFilters::class)->activeScoped($this->getTable(), $this->tableState->get('filters', []));
    }

    /**
     * Constrain a child query by the active sub-row scoped main filters.
     *
     * @template TQuery of Builder<Model>|EloquentRelation<Model, Model, mixed>
     *
     * @param  TQuery  $query
     * @return TQuery
     */
    protected function applySubRowScopedFilters(Builder|EloquentRelation $query): Builder|EloquentRelation
    {
        return app(SubRowFilters::class)->applyScoped($query, $this->getTable(), $this->tableState->get('filters', []));
    }

    /**
     * Constrain a child query by the interactive sub-row filter bar values.
     *
     * @param  Builder<Model>  $query
     * @return Builder<Model>
     */
    protected function applyInteractiveSubRowFilters(Builder $query): Builder
    {
        return app(SubRowFilters::class)->applyInteractive($query, $this->getTable(), $this->getSubRowFilterValues());
    }

    /**
     * The interactive sub-row filter bar's raw state.
     *
     * Public because the panel that renders the bar has to know what is in the
     * slots, and reaching into `tableState` from a view is how the rule for
     * reading them ended up written twice.
     *
     * @return array<string, mixed>
     */
    #[ServerOnly]
    public function getSubRowFilterValues(): array
    {
        return $this->tableState->get('rows.subRowFilters', []) ?? [];
    }

    /**
     * Whether at least one interactive sub-row filter is active. Disables the
     * eager-load / in-memory fast paths, which would bypass per-parent filtering.
     */
    #[ServerOnly]
    public function hasActiveSubRowFilters(): bool
    {
        return app(SubRowFilters::class)->hasActiveInteractive($this->getTable(), $this->getSubRowFilterValues());
    }

    /**
     * Livewire hook for sub-row filter updates.
     */
    public function updatedSubRowFilters(): void
    {
        // Sub-row filters don't need pagination reset
    }

    /**
     * Current sub-row sort state, or null when none is active.
     *
     * @return array{column: string, direction: string}|null
     */
    #[ServerOnly]
    public function getSubRowSort(): ?array
    {
        $sort = $this->tableState->get('rows.subRowSort');

        if (! is_array($sort) || empty($sort['column'])) {
            return null;
        }

        return [
            'column' => (string) $sort['column'],
            'direction' => ($sort['direction'] ?? 'asc') === 'desc' ? 'desc' : 'asc',
        ];
    }

    /**
     * Toggle sub-row sorting by a column. Clicking the active column flips the
     * direction; clicking a new column sorts it ascending.
     */
    public function sortSubRows(string $column): void
    {
        $table = $this->getTable();

        // isSubRowColumnSortable() also allows the configured default column, so
        // getSubRowsQuery() can apply the default sort on a table whose headers
        // are not clickable. A user-triggered sort must not ride that leniency:
        // if the table is not interactively sortable, refuse it outright, or a
        // crafted request could flip the direction of a "non-sortable" table.
        if (! $table->isSubRowsSortable() || ! $table->isSubRowColumnSortable($column)) {
            return;
        }

        $current = $this->getSubRowSort();

        if ($current !== null && $current['column'] === $column) {
            $direction = $current['direction'] === 'asc' ? 'desc' : 'asc';
        } else {
            $direction = 'asc';
        }

        $this->tableState->set('rows.subRowSort', ['column' => $column, 'direction' => $direction]);
    }

    /**
     * Reveal all sub-rows for a parent, bypassing the configured subRowsLimit.
     */
    public function showAllSubRows(string|int $parentKey): void
    {
        $showAll = $this->tableState->get('rows.subRowsShowAll', []);
        $showAll[$parentKey] = true;
        $this->tableState->set('rows.subRowsShowAll', $showAll);
    }

    /**
     * Whether a parent currently has its sub-rows fully expanded (show-all).
     */
    #[ServerOnly]
    public function isSubRowsShowAll(string|int $parentKey): bool
    {
        return (bool) ($this->tableState->get('rows.subRowsShowAll', [])[$parentKey] ?? false);
    }

    /**
     * Total (unlimited) count of a parent's sub-rows, honouring sub-row filters.
     * Used to decide whether a "show more" affordance is needed.
     */
    #[ServerOnly]
    public function getSubRowsTotalCount(mixed $record): int
    {
        $table = $this->getTable();

        if (! $table->hasSubRowsFor($record) || $table->getSubRowRelation() === null) {
            return 0;
        }

        // Use the eager-loaded relation when present — no extra count query.
        // Skipped when sub-row filters are active: a caller-eager-loaded relation
        // (e.g. Invoice::with('items')) is unfiltered, so counting it would ignore
        // rows.subRowFilters and over-count the "show more" affordance.
        $relation = $table->getSubRowRelation();
        if ($record->relationLoaded($relation) && ! $this->hasActiveSubRowFilters()) {
            // Limited eager loads (subRowsLimit) ship an exact loadCount
            // alongside — getLoadedSubRowCount() prefers it; the loaded relation
            // itself holds only `limit` rows, so counting it would always cap at
            // the limit. Inside this branch the relation *is* loaded, so the
            // count is never null.
            return $this->getLoadedSubRowCount($record) ?? 0;
        }

        $query = $table->getSubRowsQuery($record, $this->getSubRowSort(), applyLimit: false);

        // Honour the same constraints used when listing.
        $query = $this->applySubRowScopedFilters($query);
        $query = $this->applyInteractiveSubRowFilters($query);

        return $query->count();
    }

    /**
     * How many children this parent has **without asking the database** — or
     * null when nothing in memory can answer.
     *
     * Two things can answer, and the order between them is the rule: a
     * `*_count` attribute (shipped by the limited eager load's loadCount, or by
     * a consumer's own `->withCount()`) is exact, while a loaded relation holds
     * only as many rows as it was allowed to load — so counting it under a
     * `subRowsLimit` would always report the limit.
     *
     * It is *not* the authoritative total: a `withCount()` the consumer wrote
     * is unconstrained by `subRowQuery()` and by scoped sub-row filters, which
     * is why {@see getSubRowsTotalCount()} only trusts this once the relation is
     * loaded — the state the framework's own constrained eager load leaves
     * behind. A caller that wants a cheap hint rather than a total (the stacked
     * card's collapsed "N items" label) asks this directly and renders nothing
     * when the answer is null.
     */
    #[ServerOnly]
    public function getLoadedSubRowCount(mixed $record): ?int
    {
        $relation = $this->getTable()->getSubRowRelation();

        if ($relation === null || ! $record instanceof Model) {
            return null;
        }

        $countAttribute = $record->getAttribute(Str::snake($relation).'_count');

        if ($countAttribute !== null) {
            return (int) $countAttribute;
        }

        return $record->relationLoaded($relation)
            ? $record->getRelation($relation)->count()
            : null;
    }
}
