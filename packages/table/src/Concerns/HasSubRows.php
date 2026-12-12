<?php

declare(strict_types=1);

namespace NyonCode\WireTable\Concerns;

use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Str;
use NyonCode\WireCore\Actions\ActionGroup;
use NyonCode\WireCore\Actions\BaseAction;
use NyonCode\WireTable\Columns\Column;
use NyonCode\WireTable\Exceptions\TableConfigurationException;

/**
 * Trait HasSubRows
 *
 * Enables expandable sub-rows in the table. Each parent row can expand
 * to show related child records from an Eloquent relationship.
 *
 * Usage in Table definition:
 *
 *   $table->subRows('invoiceItems')                     // relation name
 *         ->subRowColumns([                              // columns for child rows
 *             Column::make('product_name'),
 *             Column::make('quantity'),
 *             Column::make('price')->summarize('sum'),
 *         ])
 *         ->subRowsDefaultExpanded(false)                // collapsed by default
 *         ->subRowsExpandable(true)                      // user can toggle
 *         ->subRowsFilterable(true)                      // enable sub-row filtering
 *
 * subRowsDefaultExpanded() only sets the starting point: the master chevron in
 * the expander column header moves that baseline at runtime, and the choice is
 * remembered per user alongside the column layout (rememberColumns()).
 */
trait HasSubRows
{
    /**
     * Alias of the presence count the query planner adds for
     * {@see subRowsHideWhenEmpty()}.
     *
     * Deliberately not the default `{relation}_count`: a rollup column may
     * already own that alias with a different constraint (rollups honour the
     * scoped filters but not subRowQuery()), and two selects under one name
     * would make which one wins a matter of ordering.
     */
    public const SUB_ROWS_PRESENCE_COUNT = 'wire_sub_rows_count';

    /** Eloquent relationship name for sub-rows */
    protected ?string $subRowRelation = null;

    /**
     * Columns to display in sub-rows
     *
     * @var array<int, Column>
     */
    protected array $subRowColumns = [];

    /** Custom query modifier for sub-rows */
    protected ?Closure $subRowQueryCallback = null;

    /** Whether a given record may have sub-rows at all (bool or Closure(record)) */
    protected Closure|bool $subRowsVisible = true;

    /** Whether records with no children lose their expander */
    protected bool $subRowsHideWhenEmpty = false;

    /**
     * Memoized per-record results of {@see hasSubRowsFor()}, keyed by
     * class:key. Both layouts are in the document at every width, so the
     * condition is asked 2-3 times per record per render — a callback doing
     * `$record->items()->exists()` would otherwise be that many queries.
     *
     * @var array<string, bool>
     */
    protected array $subRowsVisibleCache = [];

    /** Whether sub-rows are expanded by default */
    protected bool $subRowsDefaultExpanded = false;

    /** Whether sub-rows can be expanded/collapsed */
    protected bool $subRowsExpandable = true;

    /** Whether sub-rows are independently filterable */
    protected bool $subRowsFilterable = false;

    /** Label for the expand/collapse toggle column */
    protected ?string $subRowsToggleLabel = null;

    /** Max sub-rows to show before "show more" */
    protected ?int $subRowsLimit = null;

    /** Custom sub-row Blade view */
    protected ?string $subRowView = null;

    /** Whether sub-row columns can be sorted by clicking their headers */
    protected bool $subRowsSortable = false;

    /** Default sort column for sub-rows (applied until the user clicks a header) */
    protected ?string $subRowsDefaultSort = null;

    /** Default sort direction for sub-rows */
    protected string $subRowsDefaultSortDirection = 'asc';

    /**
     * Per-child-row actions, rendered in a trailing actions cell.
     *
     * @var array<int, BaseAction|ActionGroup>
     */
    protected array $subRowActions = [];

    // ─── Fluent API ─────────────────────────────────────

    /**
     * Enable sub-rows via an Eloquent relationship.
     *
     * @param  string  $relation  Eloquent relationship method name (e.g. 'items', 'children')
     */
    public function subRows(string $relation): static
    {
        $this->subRowRelation = $relation;

        return $this;
    }

    /**
     * Set columns to display in sub-rows.
     * These can differ from the parent table columns.
     *
     * @param  array<int, Column>  $columns
     */
    public function subRowColumns(array $columns): static
    {
        $this->subRowColumns = $columns;

        return $this;
    }

    /**
     * Modify the sub-row query (add scopes, ordering, etc).
     *
     * Example:
     *   ->subRowQuery(fn($query) => $query->orderBy('sort_order')->where('active', true))
     */
    public function subRowQuery(Closure $callback): static
    {
        $this->subRowQueryCallback = $callback;

        return $this;
    }

    /**
     * Set sub-rows to be expanded by default.
     */
    public function subRowsDefaultExpanded(bool $expanded = true): static
    {
        $this->subRowsDefaultExpanded = $expanded;

        return $this;
    }

    /**
     * Restrict sub-rows to the records that can actually have children.
     *
     * Without it, a table mixing record kinds gives an expand chevron to every
     * row, including ones whose panel can only ever say "no sub-rows". The
     * callback receives the record; the chevron, the child panel and the
     * eager load all disappear for records it rejects.
     *
     *   ->subRows('items')
     *   ->subRowsVisible(fn (Model $record) => $record->isPiecework())
     *
     * The result is memoized per record for the duration of the request, so a
     * callback may touch the database — but prefer a value already on the
     * record (a `withCount` attribute, a column) over a query per row.
     */
    public function subRowsVisible(Closure|bool $condition = true): static
    {
        $this->subRowsVisible = $condition;
        $this->subRowsVisibleCache = [];

        return $this;
    }

    /**
     * Drop the expander from records that have no children right now.
     *
     * The common case {@see subRowsVisible()} would otherwise cost a query per
     * row: with this on, the table's own query carries a constrained count of
     * the sub-row relation, so the check is an attribute read. Records the
     * table did not fetch (an off-page record handed straight to
     * hasSubRowsFor()) fall back to one EXISTS.
     *
     *   ->subRows('items')->subRowsHideWhenEmpty()
     *
     * The count is constrained exactly as the panel is — subRowQuery() and any
     * Filter::subRows() — so a parent whose children are all filtered out
     * loses its expander rather than opening onto the empty-state message.
     * Interactive per-parent filters (subRowsFilterable()) are not folded in:
     * they change per parent and would make the expander flicker as the user
     * types.
     */
    public function subRowsHideWhenEmpty(bool $hide = true): static
    {
        $this->subRowsHideWhenEmpty = $hide;
        $this->subRowsVisibleCache = [];

        return $this;
    }

    /**
     * Enable/disable expand/collapse toggle for sub-rows.
     */
    public function subRowsExpandable(bool $expandable = true): static
    {
        $this->subRowsExpandable = $expandable;

        return $this;
    }

    /**
     * Enable independent filtering of sub-rows.
     */
    public function subRowsFilterable(bool $filterable = true): static
    {
        $this->subRowsFilterable = $filterable;

        return $this;
    }

    /**
     * Set label for the expand/collapse toggle column.
     */
    public function subRowsToggleLabel(?string $label): static
    {
        $this->subRowsToggleLabel = $label;

        return $this;
    }

    /**
     * Limit number of sub-rows shown (null = show all).
     */
    public function subRowsLimit(?int $limit): static
    {
        $this->subRowsLimit = $limit;

        return $this;
    }

    /**
     * Set a custom Blade view for rendering sub-rows.
     */
    public function subRowView(string $view): static
    {
        $this->subRowView = $view;

        return $this;
    }

    /**
     * Enable click-to-sort on sub-row column headers, with an optional default
     * sort applied before the user interacts.
     *
     * Example:
     *   ->subRowsSortable(default: 'created_at', direction: 'desc')
     */
    public function subRowsSortable(bool $sortable = true, ?string $default = null, string $direction = 'asc'): static
    {
        $this->subRowsSortable = $sortable;
        $this->subRowsDefaultSort = $default;
        $this->subRowsDefaultSortDirection = strtolower($direction) === 'desc' ? 'desc' : 'asc';

        return $this;
    }

    /**
     * Set per-child-row actions. Each action renders against the sub-row record,
     * the same way main-table actions render against a parent record.
     *
     * @param  array<int, BaseAction|ActionGroup>  $actions
     */
    public function subRowActions(array $actions): static
    {
        $this->subRowActions = $actions;
        $this->handRecordAuthorityTo($actions);

        return $this;
    }

    // ─── Getters ────────────────────────────────────────

    public function hasSubRows(): bool
    {
        return $this->subRowRelation !== null
            || ! empty($this->subRowColumns)
            || $this->subRowView !== null;
    }

    /**
     * Whether this specific record gets sub-rows: the table has them at all,
     * the record passes {@see subRowsVisible()}, and — with
     * {@see subRowsHideWhenEmpty()} — it actually has children.
     *
     * The structural counterpart is {@see hasSubRows()} — that one decides
     * whether the expander column exists, and is evaluated once without a
     * record. This one runs per row and only decides that row's chevron and
     * panel, so the cell itself must still render (empty) to keep the columns
     * aligned.
     */
    public function hasSubRowsFor(mixed $record): bool
    {
        if (! $this->hasSubRows()) {
            return false;
        }

        $needsRecord = $this->subRowsVisible instanceof Closure
            || ($this->subRowsHideWhenEmpty && $this->subRowRelation !== null);

        if (! $needsRecord) {
            return $this->subRowsVisible;
        }

        $cacheKey = $record instanceof Model && $record->getKey() !== null
            ? $record::class.':'.$record->getKey()
            : 'obj:'.spl_object_id($record);

        return $this->subRowsVisibleCache[$cacheKey] ??= $this->resolveSubRowsFor($record);
    }

    public function hidesSubRowsWhenEmpty(): bool
    {
        return $this->subRowsHideWhenEmpty;
    }

    /**
     * Whether {@see hasSubRowsFor()} can answer differently for two records —
     * a subRowsVisible() closure, or subRowsHideWhenEmpty() over a relation.
     * Without either, every record of a table with sub-rows has them.
     */
    public function decidesSubRowsPerRecord(): bool
    {
        return $this->subRowsVisible instanceof Closure
            || ($this->subRowsHideWhenEmpty && $this->subRowRelation !== null);
    }

    /**
     * Whether a page of records draws the expander column at all: the table has
     * sub-rows and at least one of these records gets them.
     *
     * A page where {@see subRowsVisible()} or {@see subRowsHideWhenEmpty()}
     * turns every record down would otherwise keep an empty column, with a
     * master chevron above it that opens nothing. The per-record answers are
     * the ones the chevrons ask anyway — memoized, and read off the planner's
     * presence count — so deciding the column costs no query of its own.
     *
     * @param  iterable<mixed>  $records
     */
    public function showsExpanderColumnFor(iterable $records): bool
    {
        if (! $this->hasSubRows()) {
            return false;
        }

        foreach ($records as $record) {
            if ($this->hasSubRowsFor($record)) {
                return true;
            }
        }

        return false;
    }

    /**
     * The uncached answer behind {@see hasSubRowsFor()}. The condition runs
     * first: a record it already rejected never needs counting.
     */
    protected function resolveSubRowsFor(mixed $record): bool
    {
        $allowed = $this->subRowsVisible instanceof Closure
            ? (bool) ($this->subRowsVisible)($record)
            : $this->subRowsVisible;

        if (! $allowed) {
            return false;
        }

        if (! $this->subRowsHideWhenEmpty || $this->subRowRelation === null) {
            return true;
        }

        return $this->recordHasChildren($record);
    }

    /**
     * Whether a record has at least one child, preferring anything already in
     * memory over a query.
     *
     * In a rendered table the first branch always hits: the planner adds the
     * presence count for exactly this reason (see SUB_ROWS_PRESENCE_COUNT). The
     * query is the fallback for a record that never came through it.
     */
    protected function recordHasChildren(mixed $record): bool
    {
        $relation = $this->subRowRelation;

        if ($relation === null) {
            return false;
        }

        if ($record instanceof Model) {
            $planned = $record->getAttribute(self::SUB_ROWS_PRESENCE_COUNT);

            if ($planned !== null) {
                return (int) $planned > 0;
            }

            // A caller's own withCount(), or the count a limited eager load
            // (subRowsLimit) ships alongside the children.
            $loaded = $record->getAttribute(Str::snake($relation).'_count');

            if ($loaded !== null) {
                return (int) $loaded > 0;
            }

            if ($record->relationLoaded($relation)) {
                return $record->getRelation($relation)->isNotEmpty();
            }
        }

        // EXISTS, not COUNT: nothing here needs the number.
        return $this->getSubRowsQuery($record, applyLimit: false)->exists();
    }

    public function getSubRowRelation(): ?string
    {
        return $this->subRowRelation;
    }

    /**
     * @return array<int, Column>
     */
    public function getSubRowColumns(): array
    {
        return $this->subRowColumns;
    }

    /**
     * The sub-row columns this viewer may actually see.
     *
     * canView() can hit the Gate, so it is resolved once per parent rather than
     * once per cell — and it is resolved *here*, because every renderer that
     * needs the list (the render plan, the desktop panel, the stacked card)
     * would otherwise carry its own array_filter and drift the moment the rule
     * grows a second clause.
     *
     * @return array<int, Column>
     */
    public function getViewableSubRowColumns(): array
    {
        return array_values(array_filter($this->subRowColumns, fn (Column $column) => $column->canView()));
    }

    public function getSubRowQueryCallback(): ?Closure
    {
        return $this->subRowQueryCallback;
    }

    public function isSubRowsDefaultExpanded(): bool
    {
        return $this->subRowsDefaultExpanded;
    }

    public function isSubRowsExpandable(): bool
    {
        return $this->subRowsExpandable;
    }

    public function isSubRowsFilterable(): bool
    {
        return $this->subRowsFilterable;
    }

    public function getSubRowsToggleLabel(): ?string
    {
        return $this->subRowsToggleLabel;
    }

    public function getSubRowsLimit(): ?int
    {
        return $this->subRowsLimit;
    }

    public function getSubRowView(): ?string
    {
        return $this->subRowView;
    }

    public function isSubRowsSortable(): bool
    {
        return $this->subRowsSortable;
    }

    public function getSubRowsDefaultSort(): ?string
    {
        return $this->subRowsDefaultSort;
    }

    public function getSubRowsDefaultSortDirection(): string
    {
        return $this->subRowsDefaultSortDirection;
    }

    /**
     * @return array<int, BaseAction|ActionGroup>
     */
    public function getSubRowActions(): array
    {
        return $this->subRowActions;
    }

    public function hasSubRowActions(): bool
    {
        return ! empty($this->subRowActions);
    }

    /**
     * Build the sub-rows query for a parent record.
     *
     * @param  array{column: string, direction: string}|null  $sort  Active sort override
     * @param  bool  $applyLimit  When false, the configured subRowsLimit is skipped
     *                            (used by "show all" / show-more).
     * @return Builder<Model>
     */
    public function getSubRowsQuery(mixed $record, ?array $sort = null, bool $applyLimit = true): Builder
    {
        $relation = $this->subRowRelation;

        if ($relation === null) {
            throw TableConfigurationException::subRowsNotConfigured('getSubRowsQuery');
        }

        // A typo'd relation name would otherwise surface as a bare
        // "Call to undefined method Model::itemz()" that never mentions subRows().
        // isRelation() also sees relations registered via resolveRelationUsing(),
        // which a plain method_exists() would miss.
        $isRelation = $record instanceof Model
            ? $record->isRelation($relation)
            : method_exists($record, $relation);

        if (! $isRelation) {
            throw TableConfigurationException::subRowRelationMissing($relation, $record::class);
        }

        $query = $record->{$relation}();

        // A callback may mutate the builder and return nothing — the eager load
        // and the presence count already accept that, so the per-parent path
        // must too, or the same subRowQuery() works in one place and throws in
        // the other (an action on a child, a filtered panel, "show all").
        if ($this->subRowQueryCallback) {
            $query = ($this->subRowQueryCallback)($query) ?? $query;
        }

        // Apply sorting: an explicit user sort wins over the configured default.
        $sortColumn = $sort['column'] ?? $this->subRowsDefaultSort;
        $sortDirection = $sort['direction'] ?? $this->subRowsDefaultSortDirection;

        if ($sortColumn !== null && $this->isSubRowColumnSortable($sortColumn)) {
            $query->orderBy($sortColumn, $sortDirection === 'desc' ? 'desc' : 'asc');
        }

        if ($applyLimit && $this->subRowsLimit) {
            $query->limit($this->subRowsLimit);
        }

        // A relationship object proxies to its underlying Builder, but is not one;
        // hand back the Builder (constraints already applied) for a stable contract.
        if ($query instanceof Relation) {
            return $query->getQuery();
        }

        return $query;
    }

    /**
     * One child, found through its parent: the parent by the table's own lookup
     * ({@see findRecord()} — the table's query, its scopes and tenant), the child
     * among that parent's sub-rows ({@see getSubRowsQuery()} — the relation and
     * `subRowQuery()`, no limit). A key outside either — or under a parent
     * {@see hasSubRowsFor()} turns down — answers null, so a sub-row action
     * cannot reach a child the viewer's table would never draw.
     */
    public function findSubRowRecord(int|string $parentKey, int|string $childKey): ?Model
    {
        if ($this->subRowRelation === null) {
            return null;
        }

        $parent = $this->findRecord($parentKey);

        // A parent whose panel is never drawn — rejected by subRowsVisible(),
        // or childless under subRowsHideWhenEmpty() — has no children a click
        // could have come from.
        if ($parent === null || ! $this->hasSubRowsFor($parent)) {
            return null;
        }

        $query = $this->getSubRowsQuery($parent, applyLimit: false);

        return $query->whereKey($childKey)->first();
    }

    /**
     * Whether a given sub-row column name may be sorted.
     * Guards against ordering by arbitrary user-supplied strings.
     */
    public function isSubRowColumnSortable(string $columnName): bool
    {
        if (! $this->subRowsSortable && $columnName !== $this->subRowsDefaultSort) {
            return false;
        }

        foreach ($this->subRowColumns as $column) {
            if ($column->getName() === $columnName) {
                return true;
            }
        }

        return false;
    }
}
