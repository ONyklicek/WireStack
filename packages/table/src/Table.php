<?php

declare(strict_types=1);

namespace NyonCode\WireTable;

use Closure;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Model as EloquentModel;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\HtmlString;
use Illuminate\Support\Str;
use Illuminate\Support\Traits\Macroable;
use NyonCode\WireCore\Actions\Action;
use NyonCode\WireCore\Actions\ActionGroup;
use NyonCode\WireCore\Actions\Contracts\ResolvesActionClick;
use NyonCode\WireCore\Actions\Support\MenuDividers;
use NyonCode\WireCore\Core\Plugin\PluginManager;
use NyonCode\WireCore\Core\Query\Search\SearchConfig;
use NyonCode\WireCore\Core\Support\Trans;
use NyonCode\WireCore\Foundation\Concerns\HasColor;
use NyonCode\WireCore\Foundation\Concerns\HasEmptyStateHeading;
use NyonCode\WireCore\Foundation\Concerns\HasSheetOnMobile;
use NyonCode\WireCore\Foundation\Contracts\Polls;
use NyonCode\WireCore\Foundation\Icons\Icon;
use NyonCode\WireCore\Foundation\Icons\IconManager;
use NyonCode\WireCore\Foundation\Preferences\Contracts\PreferenceDriver;
use NyonCode\WireCore\Foundation\Routing\ClientNavigation;
use NyonCode\WireCore\Foundation\Support\EvaluatesClosures;
use NyonCode\WireCore\Foundation\Support\IslandViewScope;
use NyonCode\WireCore\Foundation\ValueObjects\ShortcutHint;
use NyonCode\WireCore\Foundation\View\Markup;
use NyonCode\WireCore\Foundation\View\Palette;
use NyonCode\WireCore\Foundation\View\Skeleton;
use NyonCode\WireCore\Notifications\Contracts\NotificationDriver;
use NyonCode\WireTable\Actions\DelegatedTableActionClickResolver;
use NyonCode\WireTable\Actions\TableActionClickResolver;
use NyonCode\WireTable\Columns\Column;
use NyonCode\WireTable\Concerns\CanSelectRecords;
use NyonCode\WireTable\Concerns\HasSqlDebug;
use NyonCode\WireTable\Concerns\WithTable;
use NyonCode\WireTable\Data\OrderedChunks;
use NyonCode\WireTable\Exceptions\TableConfigurationException;
use NyonCode\WireTable\Exceptions\TableHasNoHostException;
use NyonCode\WireTable\Exceptions\TableIntrospectionException;
use NyonCode\WireTable\Filters\Filter;
use NyonCode\WireTable\Filters\SelectFilter;
use NyonCode\WireTable\Preferences\TableViewPayload;
use NyonCode\WireTable\Services\TableIntrospector;
use NyonCode\WireTable\Support\ColumnSet;
use NyonCode\WireTable\Support\TableShortcutLegend;
use Throwable;

/** @phpstan-consistent-constructor */
#[\AllowDynamicProperties]
class Table implements Htmlable, Polls
{
    use Concerns\CollapsesActionsOnMobile;
    use Concerns\HasColumnFilterLayout;
    use Concerns\HasColumnLayout;
    use Concerns\HasDataSource;
    use Concerns\HasFiltersPanel;
    use Concerns\HasGestures;
    use Concerns\HasGrouping;
    use Concerns\HasInactiveRecords;
    use Concerns\HasPolling;
    use Concerns\HasRecordActions;
    use Concerns\HasSubRows;
    use Concerns\HasTableActions;
    use Concerns\StacksOnMobile;
    use EvaluatesClosures;
    use HasEmptyStateHeading;
    use HasSheetOnMobile;
    use HasSqlDebug;
    use Macroable;

    protected ?ColumnSet $columns = null;

    /** @var array<int, Filter> */
    protected array $filters = [];

    /** Resolved lazily from `config('wire-table.defaults.per_page')`. */
    protected ?int $perPage = null;

    /**
     * Resolved lazily from `config('wire-table.defaults.per_page_options')`.
     *
     * @var array<int, int>|null
     */
    protected ?array $perPageOptions = null;

    /** Whether the footer draws the page-size control. See {@see perPageSelector()}. */
    protected bool $showPerPageSelector = true;

    /** Resolved lazily from `config('wire-table.defaults.searchable')`. */
    protected ?bool $searchable = null;

    protected ?SearchConfig $searchConfig = null;

    protected bool $queryString = false;

    protected string $queryStringPrefix = '';

    /** Resolved lazily from `config('wire-table.defaults.sortable')`. */
    protected ?bool $sortable = null;

    protected bool $paginated = true;

    protected bool $selectable = false;

    /**
     * Pin the bulk bar to the bottom edge on a phone. Null defers to
     * `wire-table.defaults.bulk_bar_at_bottom_on_mobile`. See {@see bulkBarAtBottomOnMobile()}.
     */
    protected ?bool $bulkBarAtBottomOnMobile = null;

    /**
     * The selection cell's compiled markup — {@see getSelectionCellSkeleton()} —
     * keyed by its one shape beyond the record key: live or inert.
     *
     * @var array<string, Skeleton>
     */
    protected array $selectionCellSkeletons = [];

    /** The context-menu panel's compiled markup — {@see getRowContextMenuSkeleton()}. */
    protected ?Skeleton $rowContextMenuSkeleton = null;

    /**
     * The record link's compiled markup, one per navigate flag — {@see getRecordLinkSkeleton()}.
     *
     * @var array<int, Skeleton>
     */
    protected array $recordLinkSkeletons = [];

    /**
     * The sub-row expander cell, one compiled shape per state.
     *
     * @var array<string, Skeleton>
     */
    protected array $subRowCellSkeletons = [];

    /**
     * The group header row's compiled markup, one per shape.
     *
     * {@see getGroupHeaderRow()}
     *
     * @var array<string, Skeleton>
     */
    protected array $groupHeaderSkeletons = [];

    // Policy-based authorization
    protected bool $usePolicy = false;

    protected bool|Closure|null $authorizeCreate = null;

    protected bool|Closure|null $authorizeUpdate = null;

    protected bool|Closure|null $authorizeDelete = null;

    protected bool|Closure|null $authorizeView = null;

    protected ?string $defaultSort = null;

    protected string $defaultSortDirection = 'asc';

    // $emptyStateHeading comes from Foundation\Concerns\HasEmptyStateHeading.

    protected string|Closure|null $emptyStateDescription = null;

    protected string|Closure|null $emptyStateIcon = null;

    /** Resolved lazily from `config('wire-table.defaults.striped')`. */
    protected ?bool $striped = null;

    /** Resolved lazily from `config('wire-table.defaults.hoverable')`. */
    protected ?bool $hoverable = null;

    protected ?string $recordUrl = null;

    protected ?Closure $recordUrlCallback = null;

    /** The record links' own say in `wire:navigate`, or null to follow `wire-core.navigate`. */
    protected ?bool $recordUrlNavigate = null;

    protected mixed $livewireComponent = null;

    protected string $primaryKey = 'id';

    // Table styling
    protected bool $compact = false;

    protected bool $bordered = false;

    protected bool $stickyHeader = false;

    /** @var ?string A CSS length capping the scroll region the header pins in; null pins it to the page. */
    protected ?string $stickyHeaderMaxHeight = null;

    protected ?string $tableClass = null;

    protected ?string $headerClass = null;

    /** @var string|Closure|null Extra row class(es); a Closure receives the record. */
    protected string|Closure|null $rowClass = null;

    /** @var string|Closure|null Semantic/hue color tint for a whole row; a Closure receives the record. */
    protected string|Closure|null $rowColor = null;

    // Lazy loading
    protected bool $lazy = false;

    protected ?string $lazyPlaceholder = null;

    // Pagination mode: 'standard' | 'simple' | 'cursor'
    protected string $paginationMode = 'standard';

    // Query caching
    protected ?int $queryCacheTtl = null;

    protected ?string $queryCacheKey = null;

    // Notification driver
    protected ?NotificationDriver $notificationDriver = null;

    // Per-user column preferences: stable key (null = disabled) + optional driver.
    protected ?string $rememberColumnsKey = null;

    /** Saved-views key; null = off, '' = opted in with nothing to key on. */
    protected ?string $savedViewsKey = null;

    protected ?PreferenceDriver $preferenceDriver = null;

    /** @var array<int, Action|ActionGroup> Dedicated actions for the row right-click menu. */

    /** Extra class(es) for the keyboard-active row (null keeps the built-in active style). */
    protected ?string $activeRowClass = null;

    // Also send a notification (toast) when an inline edit hits an optimistic-lock
    // conflict. Off by default — the conflict is always shown inline on the cell,
    // so this needs no notification setup; opt in for a more prominent toast.
    protected bool $notifyEditConflicts = false;

    // Re-render the table in the response that writes an inline edit, so summaries,
    // rollups and anything derived from the edited value move with it.
    protected bool $refreshAfterEdit = true;

    /** Opt-in row-granular rendering — {@see rowPartials()}. */
    protected bool $rowPartials = false;

    /** Null until set: falls back to `config('wire-table.defaults.lean_rows')`. */
    protected ?bool $leanRows = null;

    // Excel-style fill handle on editable cells. Opt-in: dragging it overwrites
    // rows, which would be a silent behaviour change for every existing table
    // with an editable column.
    protected bool $fillHandle = false;

    // Ceiling on the rows one fill may write. A vertical drag can only reach
    // rendered rows, so this normally sits far above any real fill — it is a
    // bound on a forged request, not a UX limit.
    protected int $fillMaxRecords = 500;

    // Ceiling on the rows one bulk action may load at once. "Select all matching"
    // can mean a hundred thousand records; materialising those into models is an
    // out-of-memory error, so past this the action refuses out loud instead.
    // null lifts the cap for a table whose actions are known to stream.
    protected ?int $bulkMaxRecords = 1000;

    public static function make(): static
    {
        return new static;
    }

    /**
     * Get raw SQL and bindings separately.
     *
     * @return array{sql: string, bindings: array<int, mixed>}
     */
    public function toRawSql(): array
    {
        $query = $this->getQuery();

        return [
            'sql' => $query->toSql(),
            'bindings' => $query->getBindings(),
        ];
    }

    /**
     * Get the SQL query string with bindings replaced.
     * Useful for debugging.
     *
     * @return string The SQL query with values
     */
    public function toSql(): string
    {
        return static::builderToSql($this->getQuery());
    }

    /**
     * Dump the query and continue execution.
     */
    public function dump(): static
    {
        dump([
            'sql' => $this->toSql(),
            'raw_sql' => $this->getQuery()->toSql(),
            'bindings' => $this->getQuery()->getBindings(),
        ]);

        return $this;
    }

    /**
     * Dump the query and stop execution.
     */
    public function dd(): never
    {
        dd([
            'sql' => $this->toSql(),
            'raw_sql' => $this->getQuery()->toSql(),
            'bindings' => $this->getQuery()->getBindings(),
        ]);
    }

    /**
     * Get column names only.
     *
     * @return array<int, string>
     */
    public function getColumnNames(): array
    {
        return $this->columnSet()->names();
    }

    /**
     * Dump all columns info and continue.
     */
    public function dumpColumns(): static
    {
        dump([
            'defined_columns' => $this->getColumnsInfo(),
            'database_columns' => $this->getDatabaseColumns(),
        ]);

        return $this;
    }

    /**
     * Get all defined table columns with their configuration.
     *
     * @return array<string, array<string, mixed>>
     */
    public function getColumnsInfo(): array
    {
        return app(TableIntrospector::class)->columns($this);
    }

    public function isSortable(): bool
    {
        return $this->sortable ?? (bool) config('wire-table.defaults.sortable', true);
    }

    public function isSearchable(): bool
    {
        return $this->searchable ?? (bool) config('wire-table.defaults.searchable', true);
    }

    /**
     * Get database table columns (from the model's table).
     */
    /**
     * @return array<int, string>
     */
    public function getDatabaseColumns(): array
    {
        return app(TableIntrospector::class)->databaseColumns($this);
    }

    /**
     * Dump all columns info and stop.
     */
    public function ddColumns(): never
    {
        dd([
            'defined_columns' => $this->getColumnsInfo(),
            'database_columns' => $this->getDatabaseColumns(),
            'database_columns_info' => $this->getDatabaseColumnsInfo(),
        ]);
    }

    /**
     * Get detailed database column information.
     */
    /**
     * @return array<string, array{name: string, type: string}>
     */
    public function getDatabaseColumnsInfo(): array
    {
        return app(TableIntrospector::class)->databaseColumnTypes($this);
    }

    /**
     * Get debug information about the table configuration.
     *
     * @return array<string, mixed>
     */
    public function debug(): array
    {
        return app(TableIntrospector::class)->configuration($this);
    }

    /**
     * Debug the QueryPlan for the current table configuration.
     *
     * Shows the planned joins, filters, search, sorting, eager loads, and aggregates
     * that the QueryPlanner would produce, for a simulated request.
     *
     * @param  string|null  $search  Simulated search term
     * @param  array<string, mixed>  $filterValues  Simulated filter values
     * @param  string|null  $sortColumn  Simulated sort column
     * @param  string  $sortDirection  Simulated sort direction
     * @return array<string, mixed> QueryPlan debug info
     *
     * @throws TableIntrospectionException When the query service produced no plan
     *                                     to report on — see that class; it cannot
     *                                     happen with the bundled service.
     */
    public function debugQueryPlan(
        ?string $search = null,
        array $filterValues = [],
        ?string $sortColumn = null,
        string $sortDirection = 'asc',
    ): array {
        return app(TableIntrospector::class)->queryPlan(
            $this,
            $search,
            $filterValues,
            $sortColumn,
            $sortDirection,
        );
    }

    /**
     * Declare the table's columns.
     *
     * @param  array<int, Column>  $columns
     */
    public function columns(array $columns): static
    {
        $this->columns = new ColumnSet($columns);

        // The row-level inactive rule (if any) has to reach these columns too,
        // and it may have been declared before them — see
        // {@see Concerns\HasInactiveRecords::shareInactiveStateWithColumns()}.
        $this->inactiveStatePending = true;

        return $this;
    }

    /**
     * @return array<int, Column>
     */
    public function getColumns(): array
    {
        return array_filter(
            $this->columnSet()->all(),
            static fn (Column $column): bool => ! $column->isFullyHidden(),
        );
    }

    /**
     * Every declared column, including those `hidden()` took out of the table.
     *
     * For tooling that describes the declaration; everything that renders,
     * queries, exports or restores state reads {@see getColumns()}, where a
     * fully hidden column does not exist.
     *
     * @return array<int, Column>
     */
    public function getDeclaredColumns(): array
    {
        return $this->columnSet()->all();
    }

    /**
     * The column with this name, or null. The canonical lookup — the Livewire
     * host and the fill writer both resolve a client-supplied column name here
     * rather than scanning getColumns() themselves.
     */
    public function findColumn(string $name): ?Column
    {
        $column = $this->columnSet()->find($name);

        return $column === null || $column->isFullyHidden() ? null : $column;
    }

    /** This table's columns as a set, empty until {@see columns()} says otherwise. */
    protected function columnSet(): ColumnSet
    {
        $set = $this->columns ??= new ColumnSet;

        // The one place every consumer of a column passes through — the render,
        // the Livewire host's `findColumn()`, the fill writer — so the table's
        // row-level state reaches an editable column exactly once, whichever
        // order the two were declared in.
        $this->shareInactiveStateWithColumns($set);

        return $set;
    }

    /**
     * @param  array<int, Filter>  $filters
     */
    public function filters(array $filters): static
    {
        $this->filters = $filters;

        return $this;
    }

    /**
     * @return array<int, Filter>
     */
    public function getFilters(): array
    {
        // A filter draws its own control, so it has to know whether the panel
        // applies on Apply or on every change; the table is what decides. A
        // deferred panel's controls write to a draft rather than to the filters
        // the query reads, so no other request — a page, a sort, a poll —
        // carries a half-made choice into the rows before Apply.
        $deferred = $this->hasDeferredFilters();

        foreach ($this->filters as $filter) {
            $filter->deferred($deferred)
                ->statePathPrefix($deferred ? 'tableState.filterDraft' : 'tableState.filters');
        }

        return $this->filters;
    }

    /**
     * Whether any select filter — in the panel or a column header — counts its
     * options. Those counts are cached, so a write through this table has
     * someone to tell (see WithTable::recordTableWrite()).
     */
    public function hasFilterFacets(): bool
    {
        foreach ($this->filters as $filter) {
            if ($filter instanceof SelectFilter && $filter->wantsFacets()) {
                return true;
            }
        }

        foreach ($this->getColumns() as $column) {
            $filter = $column->getFilter();

            if ($filter instanceof SelectFilter && $filter->wantsFacets()) {
                return true;
            }
        }

        return false;
    }

    /**
     * How many rows a page holds.
     *
     * @throws TableConfigurationException on a size that is not a positive whole number
     */
    public function perPage(int $perPage): static
    {
        $this->perPage = $this->normalizePerPageOption($perPage);

        return $this;
    }

    public function getPerPage(): int
    {
        return $this->perPage ??= $this->normalizePerPageOption(
            config('wire-table.defaults.per_page') ?? 10,
        );
    }

    /**
     * The page sizes the per-page select offers.
     *
     *   ->perPageOptions([10, 25, 50])
     *
     * @param  array<int, int>  $options
     *
     * @throws TableConfigurationException on a size that is not a positive whole number
     */
    public function perPageOptions(array $options): static
    {
        $this->perPageOptions = array_map($this->normalizePerPageOption(...), array_values($options));

        return $this;
    }

    /**
     * Whether the footer offers a page-size `<select>`.
     *
     * On a grid of columns it is a genuine control: how many rows fit before
     * you scroll is the reader's business. On a **list** it is table furniture —
     * a reader of an inbox does not think in tens and fifties, and a
     * `Show [10] records` dropdown is the last thing that makes a list announce
     * itself as a table. Turning it off leaves the paging itself untouched; only
     * the control goes.
     */
    public function perPageSelector(bool $show = true): static
    {
        $this->showPerPageSelector = $show;

        return $this;
    }

    public function showsPerPageSelector(): bool
    {
        return $this->showPerPageSelector;
    }

    /**
     * The page sizes the per-page select offers.
     *
     * The configured perPage() is always one of them. Without this a table
     * declaring perPage(3) against the default [10, 25, 50, 100] renders a
     * select whose displayed value (10) contradicts the 3 rows on screen, and
     * whose "10" option cannot be chosen because the control already claims to
     * be on it.
     *
     * @return array<int, int>
     */
    public function getPerPageOptions(): array
    {
        $options = $this->perPageOptions ??= array_map(
            $this->normalizePerPageOption(...),
            array_values((array) config('wire-table.defaults.per_page_options', [10, 25, 50, 100])),
        );
        $perPage = $this->getPerPage();

        if (! in_array($perPage, $options, true)) {
            $options[] = $perPage;
        }

        sort($options);

        return $options;
    }

    /**
     * A page size as it is stored: a positive integer.
     *
     * The value travels to the client and back through a `wire:model` select, a
     * query-string parameter and the query cache key, all of which compare it
     * strictly as an integer. A numeric string is accepted because a config
     * value read from the environment is one; anything else — zero, a negative
     * count, a word — is refused rather than handed to the paginator.
     */
    protected function normalizePerPageOption(mixed $option): int
    {
        if (is_string($option) && ctype_digit(trim($option))) {
            $option = (int) trim($option);
        }

        if (! is_int($option) || $option < 1) {
            throw TableConfigurationException::invalidPerPageOption($option);
        }

        return $option;
    }

    public function searchable(bool $searchable = true): static
    {
        $this->searchable = $searchable;

        return $this;
    }

    /**
     * Configure how the search box interprets what is typed into it.
     *
     * Everything is off by default — the whole term is one substring match —
     * so each capability is opted into explicitly:
     *
     *     $table->search(fn (SearchConfig $s) => $s
     *         ->tokenize()   // spaces mean AND: "Ada Lovelace" spans two columns
     *         ->ranges()     // >100, <=20, 10..20, 2026-01-01..2026-03-31
     *         ->wildcards()  // nov* matches novak
     *     );
     *
     * @param  Closure(SearchConfig): (SearchConfig|null)|SearchConfig  $config
     */
    public function search(Closure|SearchConfig $config): static
    {
        if ($config instanceof SearchConfig) {
            $this->searchConfig = $config;

            return $this;
        }

        $resolved = SearchConfig::make();
        $this->searchConfig = $config($resolved) ?? $resolved;

        return $this;
    }

    /**
     * How this table's search term is parsed (literal when never configured).
     */
    public function getSearchConfig(): SearchConfig
    {
        return $this->searchConfig ??= SearchConfig::make();
    }

    /**
     * Persist search, sort, per-page, and filter state in the URL query string.
     *
     * Pass a string to prefix every parameter name — required when multiple
     * tables with query-string persistence render on the same page:
     *
     *     $table->queryString();          // ?search=…&sort=…&filter_status=…
     *     $table->queryString('orders_'); // ?orders_search=…&orders_sort=…
     *
     * The current page is already tracked by Livewire's WithPagination.
     */
    public function queryString(bool|string $enabled = true): static
    {
        if (is_string($enabled)) {
            $this->queryString = true;
            $this->queryStringPrefix = $enabled;
        } else {
            $this->queryString = $enabled;
        }

        return $this;
    }

    public function hasQueryString(): bool
    {
        return $this->queryString;
    }

    public function getQueryStringPrefix(): string
    {
        return $this->queryStringPrefix;
    }

    public function sortable(bool $sortable = true): static
    {
        $this->sortable = $sortable;

        return $this;
    }

    public function paginated(bool $paginated = true): static
    {
        $this->paginated = $paginated;

        return $this;
    }

    public function isPaginated(): bool
    {
        return $this->paginated;
    }

    public function selectable(bool $selectable = true): static
    {
        $this->selectable = $selectable;
        // The default record-action trigger is selection-aware, so the resolver's
        // memo must be dropped when selection changes.
        $this->recordActionResolver = null;

        return $this;
    }

    public function isSelectable(): bool
    {
        return $this->selectable || ! empty($this->bulkActions);
    }

    /**
     * Pin the bulk bar to the bottom edge of the screen below `sm`, where the
     * thumb is, instead of leaving it above the rows.
     *
     * Off by default: a fixed bar floats over the records the user is still
     * ticking — with several actions it wraps and covers a third of a phone
     * screen — and it lands on whatever the application keeps at that edge
     * itself, a bottom navigation bar most of all. Above the rows it scrolls
     * away with the table instead, which is the trade this switch reverses.
     *
     * An application with its own bottom bar lifts the pinned bar above it
     * with `--wire-table-bulk-bar-offset` (any CSS length, `0px` by default).
     */
    public function bulkBarAtBottomOnMobile(?bool $atBottom = true): static
    {
        $this->bulkBarAtBottomOnMobile = $atBottom;

        return $this;
    }

    /** Whether the bulk bar is pinned to the bottom edge below `sm`. */
    public function hasBulkBarAtBottomOnMobile(): bool
    {
        return $this->bulkBarAtBottomOnMobile
            ?? (bool) config('wire-table.defaults.bulk_bar_at_bottom_on_mobile', false);
    }

    /**
     * The selection checkbox's tick, resolved once per request.
     *
     * Record-invariant chrome, so it goes through the canonical IconManager (which
     * memoises the rendered SVG by name+size+class) rather than being inlined — the
     * row echoes a string instead of re-entering the icon layer per row. Shared by
     * the row's cell, the header's select-all and the stacked card view's, so all
     * three marks stay one glyph.
     *
     * `table:checkbox-check`, not Heroicons' solid `check`: the latter is a filled
     * silhouette spanning its whole 20x20 viewBox, which inside a 16 px bordered box
     * came out as a ~1.2 px hairline pressed into the corners — unreadable next to
     * the native checkboxes the rest of the stack draws. See
     * `resources/icons/table.php`.
     *
     * No size class. `absolute inset-0` with no width or height stretches the SVG to
     * the button's CONTENT box, which is 14 px inside a 16 px border-box button — so
     * the mark centres itself exactly. The old `h-4 w-4` fought that: an explicit
     * 16 px box anchored at the padding edge sat a pixel down and right of centre and
     * overhung the border.
     */
    public function getSelectionCheckIcon(): string
    {
        return app(IconManager::class)->render('table:checkbox-check', '', 'absolute inset-0 text-white');
    }

    /**
     * The selection checkbox's partial-selection bar, resolved once per request.
     *
     * The tick's sibling, and resolved the same way for the same reasons. It exists
     * so the two states of one control are drawn at one weight: a 2 px tick beside
     * Heroicons' 1.2 px `minus` looked like two different checkboxes depending on
     * how much of the page was selected. Only the two select-all boxes draw it — a
     * row is selected or it is not — so unlike the tick it never reaches the row
     * loop.
     */
    public function getSelectionIndeterminateIcon(): string
    {
        return app(IconManager::class)->render('table:checkbox-indeterminate', '', 'absolute inset-0 text-white');
    }

    /**
     * The selection cell, rendered once and spliced per row.
     *
     * `tables.partials.selection-cell` is still the one source of this markup and
     * still the vendor:publish override point; what changed is that it is rendered
     * ONCE per table instead of once per row, with a {@see Skeleton} slot standing in
     * for the record key. The row loop then fills the key — the same "static once,
     * dynamic per row" move the `<tr>` and the `<td>` chrome already make.
     *
     * The inert copy is the second and last shape: an inactive row whose state
     * withholds the checkbox ({@see Support\InactiveRow::selectable()}) splices
     * that one instead. Still O(shapes), not O(rows).
     *
     * Worth it because this cell was the most expensive thing left in the row:
     * measured at 2 251 B and 10 whitespace text nodes per row, more than the entire
     * rest of a three-column row. Memoised per table instance, which is also per
     * render — Livewire rebuilds the Table on every request, so nothing goes stale.
     */
    public function getSelectionCellSkeleton(bool $inert = false): Skeleton
    {
        return $this->selectionCellSkeletons[$inert ? 'inert' : 'live'] ??= Skeleton::compile(
            Markup::squeeze(view('wire-table::tables.partials.selection-cell', [
                'cellPadding' => $this->getCellPadding(),
                'usesRangeSelection' => $this->usesRangeSelection(),
                'checkIcon' => $this->getSelectionCheckIcon(),
                'inert' => $inert,
                'keyJs' => Skeleton::slot('keyJs'),
                'key' => Skeleton::slot('key'),
            ])->render()),
            'keyJs',
            'key',
        );
    }

    /**
     * The link a record url puts around a cell, compiled once and spliced per
     * record.
     *
     * Both surfaces that offer the affordance fill this one skeleton — every
     * non-editable cell of a row ({@see Support\RowRenderer}) and the stacked
     * card's title ({@see Support\CardRenderer}) — so `tables.partials.record-link`
     * is the single source of the markup and the vendor:publish override point for
     * both, instead of an `<a>` written twice in PHP.
     *
     * Memoised per table instance, which is per render: a row wraps one link per
     * visible column, so a 10-column page would otherwise pay ten view renders per
     * row for markup that never changes.
     *
     * Two shapes rather than one: whether the link carries `wire:navigate` is
     * structure, not a value, and a slot substitutes values. In practice a table
     * uses one of them — every record url points into the same application.
     */
    public function getRecordLinkSkeleton(bool $navigate = false): Skeleton
    {
        return $this->recordLinkSkeletons[(int) $navigate] ??= Skeleton::compile(
            view('wire-table::tables.partials.record-link', [
                'url' => Skeleton::slot('url'),
                'navigate' => $navigate,
                // Lean rows: Alpine's `x-navigate`, which is what `wire:navigate`
                // binds anyway, without the attribute Livewire starts up over.
                'lean' => $this->usesLeanRows(),
                'content' => Skeleton::slot('content'),
            ])->render(),
            'url',
            'content',
        );
    }

    /**
     * Enable model policy auto-resolution.
     *
     * When enabled, create/update/delete/view permissions are resolved
     * automatically from the model's Laravel Policy.
     */
    public function authorize(bool $usePolicy = true): static
    {
        $this->usePolicy = $usePolicy;

        return $this;
    }

    public function usesPolicy(): bool
    {
        return $this->usePolicy;
    }

    /**
     * Override create authorization (hides "New" button when denied).
     */
    public function authorizeCreate(bool|Closure $authorize = true): static
    {
        $this->authorizeCreate = $authorize;

        return $this;
    }

    /**
     * Override update authorization (per-row, hides edit action when denied).
     */
    public function authorizeUpdate(bool|Closure $authorize = true): static
    {
        $this->authorizeUpdate = $authorize;

        return $this;
    }

    /**
     * Override delete authorization (per-row, hides delete action when denied).
     */
    public function authorizeDelete(bool|Closure $authorize = true): static
    {
        $this->authorizeDelete = $authorize;

        return $this;
    }

    /**
     * Override view authorization (per-row, hides view action when denied).
     */
    public function authorizeView(bool|Closure $authorize = true): static
    {
        $this->authorizeView = $authorize;

        return $this;
    }

    /**
     * Check if the current user can create a new record.
     */
    public function canCreate(): bool
    {
        if ($this->authorizeCreate !== null) {
            return $this->authorizeCreate instanceof Closure
                ? (bool) ($this->authorizeCreate)()
                : $this->authorizeCreate;
        }

        if ($this->usePolicy && $this->model) {
            return Gate::allows('create', $this->model);
        }

        return true;
    }

    /**
     * Check if the current user can update the given record.
     */
    public function canUpdate(EloquentModel $record): bool
    {
        if ($this->authorizeUpdate !== null) {
            return $this->authorizeUpdate instanceof Closure
                ? (bool) ($this->authorizeUpdate)($record)
                : $this->authorizeUpdate;
        }

        if ($this->usePolicy) {
            return Gate::allows('update', $record);
        }

        return true;
    }

    /**
     * Check if the current user can delete the given record.
     */
    public function canDelete(EloquentModel $record): bool
    {
        if ($this->authorizeDelete !== null) {
            return $this->authorizeDelete instanceof Closure
                ? (bool) ($this->authorizeDelete)($record)
                : $this->authorizeDelete;
        }

        if ($this->usePolicy) {
            return Gate::allows('delete', $record);
        }

        return true;
    }

    /**
     * Check if the current user can view the given record.
     */
    public function canView(EloquentModel $record): bool
    {
        if ($this->authorizeView !== null) {
            return $this->authorizeView instanceof Closure
                ? (bool) ($this->authorizeView)($record)
                : $this->authorizeView;
        }

        if ($this->usePolicy) {
            return Gate::allows('view', $record);
        }

        return true;
    }

    public function defaultSort(?string $column, string $direction = 'asc'): static
    {
        $this->defaultSort = $column;
        $this->defaultSortDirection = $direction;

        return $this;
    }

    public function getDefaultSort(): ?string
    {
        return $this->defaultSort;
    }

    public function getDefaultSortDirection(): string
    {
        return $this->defaultSortDirection;
    }

    /** Set the empty state's heading, description and icon at once (each a value or a Closure). */
    public function emptyState(string|Closure|null $heading = null, string|Closure|null $description = null, string|Icon|Closure|null $icon = null): static
    {
        return $this->emptyStateHeading($heading)
            ->emptyStateDescription($description)
            ->emptyStateIcon($icon);
    }

    /** Set the line under the empty state's heading (a string or a Closure; null restores the default). */
    public function emptyStateDescription(string|Closure|null $description): static
    {
        $this->emptyStateDescription = $description;

        return $this;
    }

    /** Set the empty state's icon (an `Icon` enum, an icon name, or a Closure). */
    public function emptyStateIcon(string|Icon|Closure|null $icon): static
    {
        $this->emptyStateIcon = $icon instanceof Icon ? $icon->value() : $icon;

        return $this;
    }

    protected function getDefaultEmptyStateHeading(): ?string
    {
        return Trans::get('wire-table::messages.empty_heading');
    }

    public function getEmptyStateDescription(): ?string
    {
        return $this->evaluate($this->emptyStateDescription) ?? Trans::get('wire-table::messages.empty_description');
    }

    public function getEmptyStateIcon(): ?string
    {
        $icon = $this->evaluate($this->emptyStateIcon);

        return $icon instanceof Icon ? $icon->value() : $icon;
    }

    public function striped(bool $striped = true): static
    {
        $this->striped = $striped;

        return $this;
    }

    public function isStriped(): bool
    {
        return $this->striped ?? (bool) config('wire-table.defaults.striped', false);
    }

    public function hoverable(bool $hoverable = true): static
    {
        $this->hoverable = $hoverable;

        return $this;
    }

    public function isHoverable(): bool
    {
        return $this->hoverable ?? (bool) config('wire-table.defaults.hoverable', true);
    }

    /**
     * Link every row to its record: a URL with `{id}` in it, or a Closure that receives the record.
     *
     * `$navigate` is the links' own say in `wire:navigate` — null follows `wire-core.navigate`.
     */
    public function recordUrl(string|Closure $url, ?bool $navigate = null): static
    {
        if ($url instanceof Closure) {
            $this->recordUrlCallback = $url;
        } else {
            $this->recordUrl = $url;
        }

        $this->recordUrlNavigate = $navigate;

        return $this;
    }

    /** Whether a record link to `$url` is followed with `wire:navigate`. */
    public function shouldNavigateToRecordUrl(string $url): bool
    {
        return app(ClientNavigation::class)->shouldNavigate($url, $this->recordUrlNavigate);
    }

    public function getRecordUrl(Model $record): ?string
    {
        if ($this->recordUrlCallback) {
            return ($this->recordUrlCallback)($record);
        }

        if ($this->recordUrl) {
            return Str::replace('{id}', $record->getKey(), $this->recordUrl);
        }

        return null;
    }

    public function primaryKey(string $primaryKey): static
    {
        $this->primaryKey = $primaryKey;

        return $this;
    }

    public function getPrimaryKey(): string
    {
        return $this->primaryKey;
    }

    /**
     * Bind the host component a table renders through.
     *
     * @docs-ignore Plumbing, not configuration: `WithTable` calls this while
     * building the table, and a definition that has not been bound cannot render
     * at all (see {@see toHtml()}). Nothing an owner writes calls it.
     */
    public function livewireComponent(mixed $component): static
    {
        $this->livewireComponent = $component;

        return $this;
    }

    public function getLivewireComponent(): mixed
    {
        return $this->livewireComponent;
    }

    // Table styling methods

    /**
     * Set compact mode (smaller padding)
     */
    public function compact(bool $compact = true): static
    {
        $this->compact = $compact;

        return $this;
    }

    public function isCompact(): bool
    {
        return $this->compact;
    }

    /**
     * The body cell's padding utilities. One owner for the density map, so the row
     * view and anything that renders a cell outside it (the selection cell) cannot
     * drift apart.
     */
    public function getCellPadding(): string
    {
        return $this->compact ? 'px-4 py-2' : 'px-6 py-4';
    }

    /** The header cell's padding utilities — {@see getCellPadding()}. */
    public function getHeaderPadding(): string
    {
        return $this->compact ? 'px-4 py-2' : 'px-6 py-3';
    }

    /**
     * Keep the column headers in view while the rows scroll under them.
     *
     * By default the header pins to the page: scroll the page, and the header
     * stays at the top of the window — below any sticky chrome that declares
     * `--wire-sticky-top`, as the admin top bar does — until the last row goes
     * past. CSS `position: sticky` cannot do that here, because a sticky element
     * pins to its nearest scrolling ancestor and the table's own wrapper is one
     * (`overflow-x: auto` computes the other axis to `auto` too), so the header
     * follows the scroll from `wire-table-sticky.js` instead.
     *
     * Name a height and the table becomes its own scroll region instead: the
     * rows scroll inside a box of that height and the header pins to its top,
     * with plain CSS.
     *
     * ```php
     * ->stickyHeader()                    // pinned to the page
     * ->stickyHeader(maxHeight: '32rem')  // the rows scroll in a 32rem box
     * ```
     *
     * Any CSS length works; it is written as an inline style, not a class, so it
     * needs nothing from Tailwind's extractor.
     */
    public function stickyHeader(bool $sticky = true, ?string $maxHeight = null): static
    {
        $this->stickyHeader = $sticky;
        $this->stickyHeaderMaxHeight = $maxHeight;

        return $this;
    }

    public function hasStickyHeader(): bool
    {
        return $this->stickyHeader;
    }

    /** The cap on the scroll region, or null when the header pins to the page or does not pin. */
    public function getStickyHeaderMaxHeight(): ?string
    {
        return $this->stickyHeader ? $this->stickyHeaderMaxHeight : null;
    }

    /** Whether the header follows the page scroll rather than a capped region's. */
    public function hasPageStickyHeader(): bool
    {
        return $this->stickyHeader && $this->stickyHeaderMaxHeight === null;
    }

    /**
     * Set bordered mode
     */
    public function bordered(bool $bordered = true): static
    {
        $this->bordered = $bordered;

        return $this;
    }

    public function isBordered(): bool
    {
        return $this->bordered;
    }

    /**
     * Cap the rows a single bulk action may load into memory.
     *
     * A "select all matching" selection is a query, not a list, so it can be
     * arbitrarily large. Past this cap the action refuses and says so, rather
     * than materialising the set and dying halfway through it. Pass null to lift
     * the cap for a table whose bulk actions stream via
     * {@see CanSelectRecords::eachSelectedRecord()}.
     */
    public function bulkMaxRecords(?int $max): static
    {
        $this->bulkMaxRecords = $max === null ? null : max(1, $max);

        return $this;
    }

    public function getBulkMaxRecords(): ?int
    {
        return $this->bulkMaxRecords;
    }

    /**
     * Set custom table class
     */
    public function tableClass(?string $class): static
    {
        $this->tableClass = $class;

        return $this;
    }

    public function getTableClass(): ?string
    {
        return $this->tableClass;
    }

    /**
     * Set custom header class
     */
    public function headerClass(?string $class): static
    {
        $this->headerClass = $class;

        return $this;
    }

    public function getHeaderClass(): ?string
    {
        return $this->headerClass;
    }

    /**
     * Add extra class(es) to every row, or per-record via a Closure.
     *
     * The Closure receives the record and returns a class string (or null):
     * `->rowClass(fn ($record) => $record->is_flagged ? 'font-semibold' : null)`.
     */
    public function rowClass(string|Closure|null $class): static
    {
        $this->rowClass = $class;

        return $this;
    }

    /**
     * Resolve the custom row class for a record.
     *
     * Backwards compatible: with no record (or a static string) it returns the
     * plain string; a Closure is only invoked when a record is supplied.
     */
    public function getRowClass(?Model $record = null): ?string
    {
        if ($this->rowClass instanceof Closure) {
            return $record === null ? null : ($this->rowClass)($record);
        }

        return $this->rowClass;
    }

    /**
     * Tint a whole row with a semantic role or raw Tailwind hue, statically or
     * per-record via a Closure returning a color name (or null for no tint):
     * `->rowColor(fn ($record) => $record->isOverdue() ? 'danger' : null)`.
     *
     * The tint is resolved by the canonical {@see HasColor::getRowTintClasses()}
     * owner and replaces the neutral hover + zebra striping for that row.
     */
    public function rowColor(string|Closure|null $color): static
    {
        $this->rowColor = $color;

        return $this;
    }

    /**
     * Resolve the row color name for a record (null = no tint).
     */
    public function getRowColor(?Model $record = null): ?string
    {
        $color = $this->rowColor instanceof Closure
            ? ($record === null ? null : ($this->rowColor)($record))
            : $this->rowColor;

        // An inactive row's tint is resolved here rather than beside the strike
        // and the dimming, so it runs through the one row-tint owner every other
        // coloured row uses — and so an explicit rowColor() always wins, which is
        // what lets a table tint by status and still mark the cancelled ones.
        if (($color === null || $color === '') && $this->isRecordInactive($record)) {
            $color = $this->getInactiveRow()->getColor();
        }

        return $color === null || $color === '' ? null : (string) $color;
    }

    /**
     * Compose the full `<tr>` class string for a record: row tint (if any),
     * otherwise the neutral (or opt-in record-action) hover + zebra striping, a
     * `cursor-pointer` when the row is clickable, plus any custom row class.
     *
     * Centralizing this keeps the row view free of layered conditionals and lets
     * a colored row correctly suppress the gray hover / striping it would clash
     * with. A colored row still receives its own same-hue hover from the tint.
     */
    public function getRowClasses(?Model $record, int $rowIndex): string
    {
        $tint = $record === null ? null : $this->getRowColor($record);
        $clickable = $this->hasRecordActionPointer();

        if ($tint !== null) {
            // A tinted row keeps its own same-hue hover; the record-action hover
            // override applies only to otherwise-neutral rows.
            $base = Palette::getRowTintClasses($tint);
        } else {
            $stripe = $this->isStriped() && $rowIndex % 2 === 1 ? 'bg-gray-50/50 dark:bg-gray-800/30' : '';
            $base = trim($this->getRowHoverClasses().' '.$stripe);
        }

        $cursor = $clickable ? 'cursor-pointer' : '';

        return trim(
            "{$base} {$cursor} {$this->activeRowMarkerGutter()} {$this->getInactiveRowClasses($record)} "
            .((string) $this->getRowClass($record))
        );
    }

    /**
     * Positioning every grid row's leading cell needs so the active row can
     * draw its marker stripe inside it.
     *
     * The stripe is the marker's non-color half: a light background tint alone
     * carries roughly 1.1:1 against white, which is both under the 3:1 non-text
     * contrast floor and lost on anyone who cannot separate the two hues.
     *
     * It is drawn as a `::before` overlay rather than a border, for two
     * reasons. A border would shift the row's content by its own width, and
     * reserving that width up front means painting a transparent border the
     * active class then has to beat — which it cannot do reliably, since both
     * are plain utilities and the later one in the stylesheet wins regardless
     * of the order they appear in the class attribute. An overlay sets a
     * property (`background-color` on the pseudo-element) that resting rows
     * never set at all, so there is nothing to out-rank. `first-of-type`, not
     * `first-child`: a row's first child is the teleport `<template>` for its
     * context menu.
     */
    public function activeRowMarkerGutter(): string
    {
        return $this->usesActiveRowMarker() ? '[&>td:first-of-type]:relative' : '';
    }

    /**
     * The resting hover tint of a neutral (untinted) row: the record-action
     * hover override when the rows are clickable, otherwise the table's own
     * hoverable tint (empty when hovering is off).
     *
     * Canonical owner of the row hover vocabulary — {@see getRowClasses()}
     * paints it and {@see getActiveRowConfig()} hands the same string to the
     * delegated record-action controller, which switches it off on the active
     * row so a `hover:bg-*` utility cannot paint over the active marker.
     */
    public function getRowHoverClasses(): string
    {
        $recordHover = $this->getRecordActionHover();

        if ($this->hasRecordActionPointer() && $recordHover !== null) {
            return Palette::getRowHoverClasses($recordHover);
        }

        return $this->isHoverable() ? 'hover:bg-gray-50 dark:hover:bg-gray-700/30' : '';
    }

    /**
     * Active-row marker config for the delegated record-action controller: the
     * class(es) marking the row the pointer or the keyboard last landed on, plus
     * the hover class(es) the row carries at rest.
     *
     * The controller drops the hover classes from the active row, because a
     * `hover:bg-*` utility is emitted after the plain `bg-*` one and would
     * otherwise hide the marker for exactly as long as the pointer rests on the
     * row the user just clicked. A tinted row (`rowColor()`) keeps its own
     * same-hue hover instead — the marker reads through it as a shade change.
     *
     * The default marks the row twice over: a background tint AND a leading
     * stripe that colors in the gutter {@see activeRowMarkerGutter()} reserves.
     * The tint alone would be the only signal, and a faint one — color is not
     * available to every reader, and `primary-100` on white sits under the 3:1
     * non-text contrast floor. `activeRowClass()` replaces both halves, so an
     * override owns its own accessibility.
     *
     * @return array{class: string, hover: string}
     */
    public function getActiveRowConfig(): array
    {
        return [
            'class' => $this->getActiveRowClass()
                ?? "bg-primary-100 dark:bg-primary-900/30 [&>td:first-of-type]:before:absolute [&>td:first-of-type]:before:inset-y-0 [&>td:first-of-type]:before:left-0 [&>td:first-of-type]:before:w-1 [&>td:first-of-type]:before:content-[''] [&>td:first-of-type]:before:bg-primary-600 dark:[&>td:first-of-type]:before:bg-primary-400",
            'hover' => $this->getRowHoverClasses(),
        ];
    }

    /**
     * Whether this table is a grid in the ARIA sense — the single owner of
     * that decision, and one the gesture layer answers.
     *
     * A table is a grid once it says `gestures()` (or `keyboard()` on its own).
     * Nothing is a grid by accident: keyboard navigation puts the rows in the
     * tab order and starts answering arrows, which is an application idiom, not
     * something a table earns by being selectable.
     *
     * `keyboard(null)` hands the decision back here, and here it goes to any
     * table the keyboard could drive row by row — one with record actions, or
     * one whose rows can be selected ({@see isSelectable()}, which bulk actions
     * imply).
     */
    public function usesGridSemantics(): bool
    {
        return $this->getGestures()->allowsKeyboard()
            ?? ($this->hasRecordActions() || $this->isSelectable());
    }

    /**
     * Whether keyboard navigation is active for this table.
     */
    public function keyboardNavEnabled(): bool
    {
        return $this->usesGridSemantics();
    }

    /**
     * ARIA role for the table element: `grid` only when keyboard navigation is
     * on, so a plain data table is never given grid semantics it does not use
     * (see ADR / plan decision — role is conditional, not always applied).
     */
    public function getTableRole(): ?string
    {
        return $this->keyboardNavEnabled() ? 'grid' : null;
    }

    /**
     * Remember each user's column layout under a stable key.
     *
     * When set, the table loads the user's saved hidden-column set on mount and
     * persists it whenever a column is toggled, via the configured
     * {@see PreferenceDriver} (see `config('wire-table.preferences')`). The
     * key identifies this table across the app — use a distinct, stable string
     * per table (e.g. `'users-index'`). Different users are scoped by the driver,
     * so one key serves everyone.
     */
    public function rememberColumns(string $key): static
    {
        $this->rememberColumnsKey = $key;

        return $this;
    }

    /**
     * The preferences key set by {@see rememberColumns()} (null = disabled).
     */
    public function getRememberColumnsKey(): ?string
    {
        return $this->rememberColumnsKey;
    }

    /**
     * Let a user save the current view under a name and switch between them.
     *
     * Saved views ride the same per-user preference store as
     * {@see rememberColumns()} — a saved view IS this table's preferences under
     * a name, and the layout being looked at right now is the unnamed one — so
     * they share its key by default. Pass one only when a table wants saved
     * views without remembering the current layout.
     *
     * What a view carries is {@see TableViewPayload::PATHS}: the sort, the page
     * size, the search, the filters, the hidden columns. Not the selection and
     * not an open modal.
     */
    public function savedViews(?string $key = null): static
    {
        $this->savedViewsKey = $key ?? $this->rememberColumnsKey ?? '';

        return $this;
    }

    /**
     * The key saved views are stored under, or null when they are off.
     *
     * Off is also what an opted-in table gets when it has no key to store them
     * under — `savedViews()` with no argument on a table that never called
     * `rememberColumns()`. Silently doing nothing beats inventing a key from the
     * component class, which would move the moment anyone renamed it and take
     * every saved view with it.
     */
    public function getSavedViewsKey(): ?string
    {
        return ($this->savedViewsKey ?? '') === '' ? null : $this->savedViewsKey;
    }

    /** Who may publish and delete views everyone sees; null when nobody may. */
    protected Closure|string|bool|null $shareViewsWith = null;

    /**
     * Let views be shared: saved once, listed for every user of the table.
     *
     * The argument says who may *publish* (and delete) one — everybody sees
     * them. `true` lets any signed-in user, a string is an ability asked of the
     * Gate (`'orders.share-views'`), a closure receives the user and answers.
     * Sharing needs a store that has an "everyone" — the database preference
     * driver; over the session driver it stays off.
     */
    public function shareViews(Closure|string|bool $who = true): static
    {
        $this->shareViewsWith = $who === false ? null : $who;

        return $this;
    }

    /** Whether this user may publish and delete shared views. */
    public function mayShareViews(mixed $user): bool
    {
        $who = $this->shareViewsWith;

        if ($who === null || $user === null || $this->getSavedViewsKey() === null) {
            return false;
        }

        if ($who === true) {
            return true;
        }

        if (is_string($who)) {
            try {
                return Gate::forUser($user)->allows($who);
            } catch (Throwable) {
                return false;
            }
        }

        return $who instanceof Closure && (bool) $who($user);
    }

    public function sharesViews(): bool
    {
        return $this->shareViewsWith !== null && $this->getSavedViewsKey() !== null;
    }

    /**
     * Persist this table's preferences through a specific driver, overriding the
     * configured default (e.g. force the database driver for one critical table).
     */
    public function preferenceDriver(?PreferenceDriver $driver): static
    {
        $this->preferenceDriver = $driver;

        return $this;
    }

    /**
     * The per-table preference driver override, if any.
     */
    public function getPreferenceDriver(): ?PreferenceDriver
    {
        return $this->preferenceDriver;
    }

    /**
     * Whether a row context menu exists — a dedicated `rowContextMenu()` list, or
     * a record action bound to the right-click trigger via `onContextMenu()`.
     *
     * Subject to the gesture layer: with `contextMenu` off the browser's own
     * menu is left alone, and the per-row panels are never rendered at all.
     */
    public function hasRowContextMenu(): bool
    {
        return $this->getGestures()->allowsContextMenu()
            && $this->getContextMenuActions() !== [];
    }

    /**
     * Render a record's context-menu items (same markup as the ActionGroup
     * dropdown). Returns empty HTML when the row has no visible action, so the
     * view can skip the menu entirely.
     *
     * Visibility is per record, so the dividers are settled per record too: an
     * `Action::divider()` between two groups is dropped where every item on one
     * side of it is hidden, exactly as an action-group dropdown drops it
     * ({@see MenuDividers}). A divider alone is never a menu.
     */
    public function getRowContextMenuHtml(Model $record): Htmlable
    {
        $html = '';
        $click = $this->getRowActionClick();

        // Rendered first, then settled: an item that renders nothing is hidden
        // for this record, and asking `canExecute()` up front as well would run
        // every `hidden()` closure twice per row.
        $rendered = [];

        foreach ($this->getContextMenuActions() as $action) {
            $item = $action instanceof ActionGroup
                ? $action->getDropdownItemsHtml($record, $click)->toHtml()
                : $action->renderForDropdown($record, $click);

            if ($item !== '') {
                $rendered[spl_object_id($action)] = [$action, $item];
            }
        }

        foreach (MenuDividers::clean(array_column($rendered, 0)) as $action) {
            $html .= $rendered[spl_object_id($action)][1];
        }

        return new HtmlString($html);
    }

    /**
     * A group's header row, rendered once for the table and spliced per group.
     *
     * Only the label varies, so this is a one-slot skeleton. It matters because group
     * count is not bounded by anything: grouped by a status there are three of these,
     * grouped by a date there is one per row — and it used to be a view render and six
     * DOM text nodes either way.
     *
     * The label is escaped here, at the one place that knows it is text content.
     */
    public function getGroupHeaderRow(Model $record, int $colSpan, bool $isCollapsed = false): string
    {
        if (! $this->hasCollapsibleGroups()) {
            $skeleton = $this->groupHeaderSkeletons['-'] ??= Skeleton::compile(
                view('wire-table::tables.partials.group-header', [
                    'colSpan' => $colSpan,
                    'cellPadding' => $this->getCellPadding(),
                    'label' => Skeleton::slot('label'),
                ])->render(),
                'label',
            );

            return $skeleton->fill(['label' => e((string) $this->resolveGroupLabel($record))]);
        }

        // Two shapes, because the chevron's rotation and `aria-expanded` are
        // baked into the compiled markup: every group is one of them, so this
        // renders a view twice per table rather than once per group.
        $shape = $isCollapsed ? 'c' : 'e';

        $skeleton = $this->groupHeaderSkeletons[$shape] ??= Skeleton::compile(
            view('wire-table::tables.partials.group-header-collapsible', [
                'colSpan' => $colSpan,
                'cellPadding' => $this->getCellPadding(),
                'isCollapsed' => $isCollapsed,
                'label' => Skeleton::slot('label'),
                'group' => Skeleton::slot('group'),
                'groupJs' => Skeleton::slot('groupJs'),
            ])->render(),
            'label',
            'group',
            'groupJs',
        );

        $group = (string) $this->getGroupComparisonKey($record);

        return $skeleton->fill([
            'label' => e((string) $this->resolveGroupLabel($record)),
            'group' => e($group),
            // The toggle names its own group three times — the click, the
            // loading gate and the spinner target — so it is encoded once here
            // rather than spelled in the view three times.
            //
            // Single-quoted and HTML-escaped, not json_encode()'d: a skeleton
            // slot is spliced in raw, so a JSON string's double quotes would end
            // the `wire:target="…"` attribute they sit inside. Same spelling
            // every other Livewire expression in the framework renders as.
            'groupJs' => e("'".addslashes($group)."'"),
        ]);
    }

    /**
     * The sub-row expander cell for one row, rendered once per shape and spliced.
     *
     * The cell has exactly three shapes — no toggle, toggle collapsed, toggle expanded
     * — and every row is one of them, so `tables.partials.sub-row-cell` is rendered at
     * most three times per table instead of once per row. Before this it was an
     * `@include` inside the row loop, which is the N×View anti-pattern the render fuse
     * exists to catch: 1 044 B, 8 whitespace text nodes and a view render per row.
     *
     * A record with no sub-rows still gets the cell, empty — drop it and the columns
     * stop lining up.
     *
     * @param  string  $keyJs  the record key, already encoded for an Alpine expression
     * @param  string  $key  the same key, escaped for an HTML attribute
     */
    public function getSubRowCell(string $keyJs, string $key, bool $hasToggle, bool $isExpanded): string
    {
        $shape = ($hasToggle ? 't' : '-').($isExpanded ? 'e' : '-');

        $skeleton = $this->subRowCellSkeletons[$shape] ??= Skeleton::compile(
            view('wire-table::tables.partials.sub-row-cell', [
                'cellPadding' => $this->getCellPadding(),
                'borderClass' => $this->isBordered() ? 'border border-gray-200 dark:border-gray-700' : '',
                'hasToggle' => $hasToggle,
                'isExpanded' => $isExpanded,
                'keyJs' => Skeleton::slot('keyJs'),
                'key' => Skeleton::slot('key'),
            ])->render(),
            'keyJs',
            'key',
        );

        return $skeleton->fill(['keyJs' => $keyJs, 'key' => $key]);
    }

    /**
     * The row's action cell, compiled once for the table and filled per row.
     *
     * The `<td>`/`<div>` wrapper never varies — its padding, border and
     * justification are table-level — so it is one shape with one hole: the
     * buttons, which this row's records renders into it. Before the row body
     * moved into PHP this was inline in the loop, where Blade re-decided both
     * classes and emitted `@foreach` markers on every row.
     */
    /**
     * Send back only the rows a write changed, instead of the table.
     *
     * Opt-in, and it stays opt-in because it trades a real thing away: a row
     * re-rendered on its own keeps its position, so a cell edit that would move
     * the record under the current sort leaves it where it is until the next full
     * render. On the tables this is for — a wide editable grid where the edit is
     * the work — that is the right trade and the win is large: a cell save on a
     * 25-column, 20-row page costs 3.2 ms and 26 kB as one row against 49.3 ms and
     * 556 kB as the whole data region.
     *
     * {@see usesRowPartials()} is the honest answer to whether it is on, because
     * three shapes of table cannot use it.
     */
    public function rowPartials(bool $condition = true): static
    {
        $this->rowPartials = $condition;

        return $this;
    }

    /**
     * Whether a write may answer with rows rather than the table.
     *
     * Everything that moves with a row now has an anchor of its own, so nothing
     * refuses any more:
     *
     *  - **stacked cards**, the same record rendered again for a narrow width;
     *  - **summaries**, computed over the whole set and living outside every row;
     *  - **group subtotals**, moved by a write to any member of the group. Each
     *    subtotal ROW is anchored rather than the group, because a subtotal is
     *    several `<tr>`s and `wire:partial` addresses one element — the
     *    alternative, a `<tbody>` per group, would break the invariant that the
     *    delegated record-actions controller has exactly one root.
     *
     * One thing still takes the full render, and it is a property of the write
     * rather than of the table: editing the column the table groups BY moves the
     * record to another group, which is a change to the page's shape.
     */
    public function usesRowPartials(): bool
    {
        return $this->rowPartials;
    }

    /**
     * Rows that carry no Livewire attribute but their own key.
     *
     * Livewire looks up the component of every element with a `wire:` attribute
     * when it starts, and walks back over the element's previous siblings at
     * every level on the way — so a button in row 400 walks over the 399 rows
     * before it, and start-up grows with the square of the rows. With this on,
     * a row's action buttons, menu items and record link carry what their
     * call is about as data ({@see DelegatedTableActionClickResolver}), sealed
     * for this component ({@see getLeanRowSeal()}), and the table's listener
     * makes the call; the row keeps its own morph keys and partial anchor, and
     * nothing else in it has a `wire:` attribute. Measured on a 500-row, 40-column table: Livewire's
     * start-up from 6.7 s to about 4 s.
     *
     * Opt-in because the markup changes, not the behaviour: the same requests
     * go out, aimed at the same islands. An action that needs Livewire's own
     * attributes — a loading indicator, `wire:click` modifiers — keeps them.
     * Project-wide default in `config('wire-table.defaults.lean_rows')`.
     */
    public function leanRows(bool $condition = true): static
    {
        $this->leanRows = $condition;

        return $this;
    }

    /** Whether rows carry their calls as data ({@see leanRows()}). */
    public function usesLeanRows(): bool
    {
        return $this->leanRows ?? (bool) config('wire-table.defaults.lean_rows', false);
    }

    /**
     * How a row's actions reach the host — the one place that decides, so the
     * action column, the context menu and the touch menu agree.
     */
    public function getRowActionClick(): ResolvesActionClick
    {
        return $this->usesLeanRows()
            ? new DelegatedTableActionClickResolver($this->getLeanRowSeal())
            : new TableActionClickResolver;
    }

    /**
     * What a lean row's elements carry to prove the table rendered them.
     *
     * The table's listener acts on an element only when this matches the seal
     * the table registered for its component, so HTML that reaches the page
     * from elsewhere with the same `data-*` attributes — rich content, an HTML
     * column — does nothing: whoever wrote it could not know the seal.
     *
     * A keyed hash (`app.key`) of the visitor's session and the component's
     * name: secret from anyone who is not that visitor, and the same across a
     * reload and every update, so a row rendered on its own is the row a fresh
     * page draws. Without a session it falls back to the component's id, which
     * is new with every mount.
     */
    public function getLeanRowSeal(): string
    {
        $component = $this->getLivewireComponent();
        $session = app()->bound('session.store') && app('session.store')->isStarted() ? app('session.store')->getId() : null;

        $scope = $session !== null
            ? 'session|'.$session.'|'.(is_object($component) && method_exists($component, 'getName') ? (string) $component->getName() : '')
            : 'mount|'.(is_object($component) && method_exists($component, 'getId') ? (string) $component->getId() : '');

        return substr(hash_hmac('sha256', 'wire-table.lean-rows|'.$scope, (string) config('app.key')), 0, 20);
    }

    /**
     * The teleported context-menu panel, rendered once and spliced per row.
     *
     * The panel is pure scaffolding — position, colours, `role="menu"` — and it holds
     * no per-row Alpine state, because one `wireRecordActions` controller on the
     * `<tbody>` drives every row's menu by record key. So the whole thing is one shape
     * with two holes: the key, and the item markup {@see getRowContextMenuHtml()}
     * already renders per record.
     *
     * Rendering the scaffolding per row cost a measured 1 659 B and 14 whitespace text
     * nodes per row for a one-item menu, most of it identical on every row.
     *
     * Memoised per table instance, which is per render — Livewire rebuilds the Table on
     * every request, so nothing goes stale.
     */
    public function getRowContextMenuSkeleton(): Skeleton
    {
        // The touch block is compiled in only where there is something to put in
        // it, so a table without touch-menu items carries none of it per row.
        $touch = $this->hasTouchMenu();

        return $this->rowContextMenuSkeleton ??= Skeleton::compile(
            Markup::squeeze(view('wire-table::tables.partials.record-context-menu', [
                'key' => Skeleton::slot('key'),
                'menu' => Skeleton::slot('menu'),
                'touch' => $touch
                    ? trim(view('wire-table::tables.partials.record-touch-menu', ['items' => Skeleton::slot('touch')])->render())
                    : '',
            ])->render()),
            'key',
            'menu',
            ...($touch ? ['touch'] : []),
        );
    }

    /**
     * This record's context-menu panel, or an empty string when the row has no visible
     * action.
     *
     * The caller still wraps the echo in an `@if`, and must: the morph markers that
     * conditional emits are what let morphdom pair a row's children when the cell list
     * changes under it (a column reorder). See the note at the call site.
     */
    public function getRowContextMenuPanel(Model $record): string
    {
        $menu = $this->hasRowContextMenu() ? trim($this->getRowContextMenuHtml($record)->toHtml()) : '';
        $touch = $this->hasTouchMenu() ? trim($this->getRowTouchMenuHtml($record)->toHtml()) : '';

        if ($menu === '' && $touch === '') {
            return '';
        }

        return $this->getRowContextMenuSkeleton()->fill([
            'key' => e((string) $record->{$this->getPrimaryKey()}),
            'menu' => $menu,
            'touch' => $touch,
        ]);
    }

    /**
     * The items the row's menu adds when a finger opened it — see
     * {@see getTouchMenuActions()}. Same markup as the right-click items.
     */
    public function getRowTouchMenuHtml(Model $record): Htmlable
    {
        $html = '';
        $click = $this->getRowActionClick();

        foreach ($this->getTouchMenuActions() as $action) {
            $html .= $action->renderForDropdown($record, $click);
        }

        return new HtmlString($html);
    }

    // Record actions (row-level interaction: click, double-click, right-click, keys)

    /**
     * The keyboard-gesture legend assembled from this table's configuration —
     * localized {@see ShortcutHint}
     * sections the `?` help modal renders. Empty for tables without grid
     * semantics.
     */
    public function shortcutLegend(): TableShortcutLegend
    {
        return TableShortcutLegend::for($this);
    }

    /**
     * Override the class(es) applied to the keyboard-active row (null keeps the
     * built-in active style).
     */
    public function activeRowClass(?string $class): static
    {
        $this->activeRowClass = $class === '' ? null : $class;

        return $this;
    }

    public function getActiveRowClass(): ?string
    {
        return $this->activeRowClass;
    }

    // Lazy loading methods

    /**
     * Enable lazy loading - table loads after page render
     */
    public function lazy(bool $lazy = true): static
    {
        $this->lazy = $lazy;

        return $this;
    }

    public function isLazy(): bool
    {
        return $this->lazy;
    }

    /**
     * Set custom placeholder text/HTML for lazy loading
     */
    public function lazyPlaceholder(?string $placeholder): static
    {
        $this->lazyPlaceholder = $placeholder;

        return $this;
    }

    public function getLazyPlaceholder(): ?string
    {
        return $this->lazyPlaceholder;
    }

    // ==========================================
    // Pagination Mode
    // ==========================================

    /**
     * Use simple pagination (no total count query).
     *
     * More efficient for large datasets where you don't need to know
     * the total number of records.
     */
    public function simplePagination(): static
    {
        $this->paginationMode = 'simple';

        return $this;
    }

    /**
     * Use cursor-based pagination.
     *
     * Most efficient for very large datasets with sequential access.
     * Note: cursor pagination does not support jumping to arbitrary pages.
     */
    public function cursorPagination(): static
    {
        $this->paginationMode = 'cursor';

        return $this;
    }

    /**
     * Use standard pagination (default).
     */
    public function standardPagination(): static
    {
        $this->paginationMode = 'standard';

        return $this;
    }

    public function getPaginationMode(): string
    {
        return $this->paginationMode;
    }

    // ==========================================
    // Query Caching
    // ==========================================

    /**
     * Cache query results for the given TTL (seconds).
     *
     * Uses Laravel's query cache via remember().
     *
     * @param  int  $ttl  Cache duration in seconds
     * @param  string|null  $key  Custom cache key (auto-generated if null)
     */
    public function cacheQuery(int $ttl, ?string $key = null): static
    {
        $this->queryCacheTtl = $ttl;
        $this->queryCacheKey = $key;

        return $this;
    }

    public function getQueryCacheTtl(): ?int
    {
        return $this->queryCacheTtl;
    }

    public function getQueryCacheKey(): ?string
    {
        return $this->queryCacheKey;
    }

    public function isQueryCached(): bool
    {
        return $this->queryCacheTtl !== null;
    }

    // ==========================================
    // Chunking for Bulk Operations
    // ==========================================

    /**
     * Process all matching records in chunks.
     *
     * Useful for exports, bulk updates, or any operation that
     * needs to process all records without loading them all at once.
     *
     * @param  int  $chunkSize  Number of records per chunk
     * @param  Closure  $callback  Receives Collection of records per chunk
     */
    public function chunk(int $chunkSize, Closure $callback): bool
    {
        // In the query's order, every row once: chunkById() over a sorted query
        // skips and repeats rows.
        app(OrderedChunks::class)->each($this->getQuery(), $chunkSize, $callback);

        return true;
    }

    // ==========================================
    // Notification Driver
    // ==========================================

    /**
     * Set a per-table notification driver.
     *
     * Overrides the global default from NotificationManager.
     *
     * Example:
     *   $table->notificationDriver(new LivewireEventDriver('my-toast'));
     *   $table->notificationDriver(new FlasherDriver('toastr'));
     */
    public function notificationDriver(NotificationDriver $driver): static
    {
        $this->notificationDriver = $driver;

        return $this;
    }

    /**
     * Get the per-table notification driver: this table's own, else the class
     * `config('wire-table.notification_driver')` names, else null — which means
     * the global default (`wire-core.notifications.default`).
     */
    public function getNotificationDriver(): ?NotificationDriver
    {
        if ($this->notificationDriver !== null) {
            return $this->notificationDriver;
        }

        $configured = config('wire-table.notification_driver');

        if ($configured === null || $configured === '') {
            return null;
        }

        $driver = is_string($configured) ? app($configured) : $configured;

        if (! $driver instanceof NotificationDriver) {
            throw TableConfigurationException::invalidNotificationDriver($configured);
        }

        return $driver;
    }

    /**
     * Also surface an optimistic-lock edit conflict as a notification (toast),
     * on top of the inline message shown on the cell. Opt-in — requires the
     * notification system to be wired up (e.g. a toast container).
     *
     * Example:
     *   $table->notifyEditConflicts();
     */
    public function notifyEditConflicts(bool $condition = true): static
    {
        $this->notifyEditConflicts = $condition;

        return $this;
    }

    public function shouldNotifyEditConflicts(): bool
    {
        return $this->notifyEditConflicts;
    }

    /**
     * Re-render the table in the same response that writes an inline edit.
     *
     * On by default, because a cell edit is rarely only about that cell: a
     * summary row, a footer total, a group rollup, a badge coloured from the
     * column next to it and any derived state all read the value that just
     * changed, and without a render they keep showing the previous one until
     * something else happens to re-render the page.
     *
     * It used to be unconditional the other way — every inline-edit response
     * skipped the render, to protect the optimistic state the cell was holding
     * from the morph. That protection now lives where it belongs: the cell keeps
     * its own state behind `wire:ignore.self` and reconciles through its sync
     * node, which refuses to touch a value being typed or a write in flight.
     *
     * Turn it off for a wide table where a per-edit query is not worth it and
     * nothing on screen derives from the edited value:
     *
     *   $table->refreshAfterEdit(false);
     */
    public function refreshAfterEdit(bool $condition = true): static
    {
        $this->refreshAfterEdit = $condition;

        return $this;
    }

    public function shouldRefreshAfterEdit(): bool
    {
        return $this->refreshAfterEdit;
    }

    /**
     * Show the Excel-style fill handle on editable cells, so a value can be
     * dragged down over the rows below it.
     *
     * Opt-in, and the server honours it: `fillTableCells()` refuses outright
     * unless this is on, so the endpoint cannot be driven by a forged request
     * against a table that never offered the affordance.
     *
     * Example:
     *   $table->fillHandle();
     */
    public function fillHandle(bool $condition = true): static
    {
        $this->fillHandle = $condition;

        return $this;
    }

    /**
     * Whether the fill handle is offered: asked for on this table, and allowed
     * by the gesture layer (`gestures(false)` takes it with the rest of the
     * desktop affordances). The server endpoint reads this too, so switching the
     * gestures off also closes `fillTableCells()`.
     */
    public function isFillHandleEnabled(): bool
    {
        return $this->fillHandle && $this->getGestures()->allowsFillHandle();
    }

    /** Cap the number of rows a single fill may write (default 500). */
    public function fillMaxRecords(int $max): static
    {
        $this->fillMaxRecords = $max;

        return $this;
    }

    public function getFillMaxRecords(): int
    {
        return $this->fillMaxRecords;
    }

    /**
     * @return array<int, Column>
     */
    public function getSearchableColumns(): array
    {
        return $this->columnSet()->searchable();
    }

    /**
     * @return array<int, Column>
     */
    public function getSortableColumns(): array
    {
        return $this->columnSet()->sortable();
    }

    // ==========================================
    // Plugin Type Resolution
    // ==========================================

    /**
     * Resolve a custom column class registered by a plugin.
     *
     * @return class-string|null
     */
    public static function resolveColumnType(string $type): ?string
    {
        if (! app()->bound(PluginManager::class)) {
            return null;
        }

        $types = app(PluginManager::class)->getColumnTypes();

        return $types[$type] ?? null;
    }

    /**
     * Resolve a custom filter class registered by a plugin.
     *
     * @return class-string|null
     */
    public static function resolveFilterType(string $type): ?string
    {
        if (! app()->bound(PluginManager::class)) {
            return null;
        }

        $types = app(PluginManager::class)->getFilterTypes();

        return $types[$type] ?? null;
    }

    /**
     * Resolve a custom action class registered by a plugin.
     *
     * @return class-string|null
     */
    public static function resolveActionType(string $type): ?string
    {
        if (! app()->bound(PluginManager::class)) {
            return null;
        }

        $types = app(PluginManager::class)->getActionTypes();

        return $types[$type] ?? null;
    }

    public function __toString(): string
    {
        return $this->toHtml();
    }

    /**
     * Render through the host, which is the only thing that can render a table.
     *
     * `AI_CODING_STANDARD.md` rule 3 is why this has to work rather than go away:
     * *components implement `Htmlable`; `{{ $component }}` must render without
     * helpers.* It did not. The method called
     * `view('wire-table::tables.index', ['table' => $this])` directly and had been
     * broken for as long as that view needed anything beyond the table — it left
     * `$component` and `$records` undefined, so `{{ $table }}` died on a method
     * call against null. Nothing caught it because nothing exercised it:
     * `relation-manager.blade.php` renders `{{ $this->table }}`, which is the
     * component's computed property and already goes through
     * {@see WithTable::getTableProperty()}.
     *
     * Delegating there fixes a second thing the direct call got wrong — the view
     * name. `getTableProperty()` honours `getTableView()`, so a reorderable table
     * renders wire-sortable's wrapper rather than the inner table stripped of its
     * drag controller.
     *
     * Reaching for the host sits uneasily beside rule 6 (a component knows only
     * itself and its configuration). The exception is deliberate and already
     * conceded by {@see livewireComponent()}: a table's *definition* cannot
     * produce a render, because the state, the page of records and the component
     * id every client binding is scoped to all live on the host.
     */
    public function toHtml(): string
    {
        $component = $this->getLivewireComponent();

        if (! is_object($component) || ! method_exists($component, 'getTableProperty')) {
            throw TableHasNoHostException::make();
        }

        // Rendering the view directly is not a Livewire render, so nothing shares
        // the component with the view factory — and the table's rows live in an
        // `@island`, which emits NOTHING without it rather than throwing. See
        // IslandViewScope::within().
        return IslandViewScope::within(
            $component,
            fn (): string => $component->getTableProperty()->render(),
        );
    }
}
