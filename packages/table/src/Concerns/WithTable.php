<?php

declare(strict_types=1);

namespace NyonCode\WireTable\Concerns;

use Exception;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Contracts\Pagination\CursorPaginator;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Contracts\Pagination\Paginator;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Livewire\Component;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\WithPagination;
use NyonCode\WireCore\Actions\Action;
use NyonCode\WireCore\Actions\Concerns\InteractsWithActions;
use NyonCode\WireCore\Core\Data\PagingMode;
use NyonCode\WireCore\Core\Data\PagingRequest;
use NyonCode\WireCore\Core\Events\CellUpdating;
use NyonCode\WireCore\Core\Plugin\HookDispatch;
use NyonCode\WireCore\Core\Plugin\Hooks\ExportConfiguringPayload;
use NyonCode\WireCore\Core\Plugin\Hooks\ImportConfiguringPayload;
use NyonCode\WireCore\Core\Plugin\Hooks\TableComposingPayload;
use NyonCode\WireCore\Core\Plugin\HookTarget;
use NyonCode\WireCore\Core\Query\QueryPlan;
use NyonCode\WireCore\Core\State\StateContainer;
use NyonCode\WireCore\Core\Support\Trans;
use NyonCode\WireCore\Foundation\Attributes\ServerOnly;
use NyonCode\WireCore\Foundation\Concerns\InteractsWithPartials;
use NyonCode\WireCore\Foundation\Enums\Hook;
use NyonCode\WireCore\Foundation\Preferences\Contracts\PreferenceDriver;
use NyonCode\WireCore\Foundation\Preferences\Contracts\SharesViews;
use NyonCode\WireCore\Foundation\Support\IslandRenderSkip;
use NyonCode\WireCore\Foundation\Support\QueuedInitiator;
use NyonCode\WireCore\Notifications\Notification;
use NyonCode\WireForms\Concerns\DispatchesStateUpdates;
use NyonCode\WireForms\Concerns\InteractsWithActionForms;
use NyonCode\WireForms\Concerns\InteractsWithFieldActions;
use NyonCode\WireForms\Concerns\InteractsWithFileUploads;
use NyonCode\WireForms\Concerns\InteractsWithRepeaters;
use NyonCode\WireForms\Concerns\InteractsWithSelectCreation;
use NyonCode\WireForms\Concerns\InteractsWithWizards;
use NyonCode\WireForms\Forms\Form;
use NyonCode\WireTable\Columns\Column;
use NyonCode\WireTable\Data\CollectionRow;
use NyonCode\WireTable\Data\EloquentDataSource;
use NyonCode\WireTable\Events\TableRecordsChanged;
use NyonCode\WireTable\Exceptions\CustomDataSourceException;
use NyonCode\WireTable\Exceptions\ExportException;
use NyonCode\WireTable\Exceptions\ImportException;
use NyonCode\WireTable\Export\ExportAction;
use NyonCode\WireTable\Export\ExportDownloads;
use NyonCode\WireTable\Export\ExportFormat;
use NyonCode\WireTable\Export\Jobs\RunExportJob;
use NyonCode\WireTable\Export\TableExport;
use NyonCode\WireTable\Filters\DateFilter;
use NyonCode\WireTable\Filters\Filter;
use NyonCode\WireTable\Filters\QueryBuilderFilter;
use NyonCode\WireTable\Filters\SelectFilter;
use NyonCode\WireTable\Import\ImportAction;
use NyonCode\WireTable\Import\ImportColumn;
use NyonCode\WireTable\Import\ImportResult;
use NyonCode\WireTable\Import\Jobs\RunImportJob;
use NyonCode\WireTable\Import\TableImport;
use NyonCode\WireTable\Preferences\TablePreferenceManager;
use NyonCode\WireTable\Preferences\TableViewPayload;
use NyonCode\WireTable\Services\CellEditPipeline;
use NyonCode\WireTable\Services\EditableRecords;
use NyonCode\WireTable\Services\FilterFacets;
use NyonCode\WireTable\Services\ResultSetStats;
use NyonCode\WireTable\Services\SubRowQuery;
use NyonCode\WireTable\Services\SummaryBatch;
use NyonCode\WireTable\Services\SummarySet;
use NyonCode\WireTable\Services\TableQueryCacheKey;
use NyonCode\WireTable\Services\TableQueryEvents;
use NyonCode\WireTable\Services\TableQueryService;
use NyonCode\WireTable\Services\WriteGeneration;
use NyonCode\WireTable\Support\CellEditOutcome;
use NyonCode\WireTable\Support\ColumnLayout;
use NyonCode\WireTable\Support\ModalStateWrites;
use NyonCode\WireTable\Support\PollCommit;
use NyonCode\WireTable\Support\QueuedTableHost;
use NyonCode\WireTable\Support\RowRenderer;
use NyonCode\WireTable\Support\RowStamps;
use NyonCode\WireTable\Support\StateInvalidation;
use NyonCode\WireTable\Support\TablePartials;
use NyonCode\WireTable\Support\TableRenderPlan;
use NyonCode\WireTable\Table;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

use function Livewire\store;

/** @phpstan-require-extends Component */
trait WithTable
{
    use CanExpandSubRows;
    use CanFillCells;
    use CanGroupRecords;
    use CanSelectRecords;
    use DispatchesStateUpdates;
    use HasSqlDebug;

    // Shared, form-agnostic action engine (wire-core) + the form-hosting bridge
    // (wire-forms). WithTable keeps thin, record-scoped wrappers on top; the
    // bridge overrides the engine's form extension points.
    // The last four lines were silent overrides while these methods lived in this
    // trait's own body: a method defined here beats an imported trait's without
    // any insteadof, and without any trace. Splitting them into
    // InteractsWithTableActions turned them into real collisions, which is an
    // improvement — the table's answers now say out loud that they replace the
    // engine's defaults.
    use InteractsWithActionForms, InteractsWithActions, InteractsWithTableActions {
        InteractsWithActionForms::validateMountedActionForm insteadof InteractsWithActions;
        InteractsWithActionForms::dehydrateMountedActionFormData insteadof InteractsWithActions;
        InteractsWithActionForms::resolveHaltModalForm insteadof InteractsWithActions;
        InteractsWithActionForms::getActionModalFormInstance insteadof InteractsWithActions;
        InteractsWithActionForms::getActionModalFormInstanceForDepth insteadof InteractsWithActions;
        InteractsWithTableActions::haltModalFormStatePath insteadof InteractsWithActionForms;
        InteractsWithTableActions::afterActionExecuted insteadof InteractsWithActions;
        InteractsWithTableActions::resolveActionRecordIds insteadof InteractsWithActions;
        InteractsWithTableActions::sendActionNotification insteadof InteractsWithActions;
        InteractsWithTableActions::offerActionUndo insteadof InteractsWithActions;
    }
    use InteractsWithColumnLayout;
    use InteractsWithFieldActions;
    use InteractsWithFileUploads;

    // Lets a write render the regions it touched instead of the whole table. The
    // engine is here; the table's own anchors and the flag that turns them on are
    // the next slice — nothing calls renderPartial() yet.
    use InteractsWithPartials;
    use InteractsWithQueryBuilderFilters;
    use InteractsWithRepeaters;
    use InteractsWithScopedActionAnswers;
    use InteractsWithSelectCreation;
    use InteractsWithTableModals;
    use InteractsWithWizards;

    // Aliased so setPage() below can drop the record memo and then delegate:
    // WithPagination is a trait, so there is no parent:: to call through.
    use WithPagination {
        setPage as protected paginatorSetPage;
    }
    use WithTableQueryString;

    /**
     * Unified state container replacing 26 individual public properties.
     *
     * All table state (sort, filters, selection, modal, halt, polling, etc.)
     * is stored in this single container and synchronized via TableStateSynthesizer.
     *
     * Access state via: $this->tableState->get('sort.column')
     * Legacy property access ($this->tableSortColumn) is supported via __get/__set.
     *
     * @see TableStateSchema for path definitions and defaults
     */
    public StateContainer $tableState;

    // $actionModalFormInstance and $haltModalFormInstance come from
    // InteractsWithActionForms; $actionModalInfolistInstance and
    // $actionModalConfigCache from InteractsWithActions. This trait used to
    // redeclare all four identically — legal, because PHP only rejects an
    // *incompatible* redeclaration, and therefore invisible.

    /**
     * Whether something that shapes what the table renders (per-page, search,
     * filters, sort, the page, which columns are visible) changed in this
     * request. Livewire merges everything queued for one component into a single
     * commit, so a wire:poll tick or an inline-edit call can share a request with
     * the user's change — and their "leave the DOM alone" verdict would then
     * throw away the render that change was made for. Every skip goes through
     * {@see skipTableRender()}, every change through {@see markTableViewChanged()}.
     */
    protected bool $tableStateChangedThisRequest = false;

    protected string $wireTableClass = Table::class;

    protected ?Table $tableInstance = null;

    /** @var LengthAwarePaginator|Paginator|CursorPaginator|Collection|null Cached records for current request lifecycle */
    protected LengthAwarePaginator|Paginator|CursorPaginator|Collection|null $cachedRecords = null;

    /**
     * @var TableRenderPlan|null What this render resolved, shared by the view and
     *                           any island body. Held for the length of ONE
     *                           render — see tableRenderPlan().
     */
    protected ?TableRenderPlan $renderPlan = null;

    /**
     * Totals resolved so far this render, keyed by scope.
     *
     * @var array<string, array<string, array<int, array<string, mixed>>>>
     */
    protected array $summaryMemo = [];

    /**
     * The filtered set's row count and footer totals, read once — see
     * {@see ResultSetStats}. Created on first use, forgotten on every write.
     */
    protected ?ResultSetStats $resultSetStats = null;

    /**
     * Whether this request draws the footer's whole-set totals, so the
     * paginator's COUNT can carry them in the same statement.
     */
    protected bool $drawsTableTotals = false;

    /**
     * Sub-row grand totals resolved so far this render, keyed by scope.
     *
     * @var array<string, array<string, array<int, array<string, mixed>>>>
     */
    protected array $subRowGrandTotalMemo = [];

    /** @var Builder<Model>|null Cached query builder so summaries don't re-plan the query */
    protected ?Builder $cachedQuery = null;

    /** @var TableQueryService|null Shared query service instance */
    protected ?TableQueryService $queryService = null;

    // $cachedSelectedRecords comes from CanSelectRecords.

    /**
     * Initialize table state via StateContainer.
     */
    public function mountWithTable(): void
    {
        // Seeded with the bare defaults before getTable(), because a consumer's
        // table() may read state while it configures — then replaced with what
        // this table's own configuration decides.
        $this->tableState = new StateContainer(TableStateSchema::defaults());

        $table = $this->getTable();

        $this->tableState->replace(TableStateSchema::initialFor($table));

        // Per-user view layout (columns, sub-row expansion): a saved preference
        // (if any) overrides the configured defaults above.
        $this->loadViewPreferences($table);

        // Query-string persistence: seed state from the URL (URL wins over
        // the defaults applied above) and register URL-tracking attributes.
        $this->initializeTableQueryString($table);
    }

    /**
     * Livewire lifecycle hook for StateContainer property updates.
     *
     * Called by Livewire when any nested path on $tableState changes.
     * Handles page resets for search/filter/sort/perPage changes.
     */
    /**
     * Livewire hook: snapshot a modal form field's previous value before it
     * changes, so updatedTableState() can pass `$old` to afterStateUpdated().
     */
    public function updatingTableState(mixed $value, string $path): void
    {
        // The modal's own decisions (which action, which record, the halt's
        // rules and redirect) are the server's; only the fields and the close
        // flags are the browser's to write.
        if (! ModalStateWrites::allows($path)) {
            throw new CannotUpdateLockedPropertyException('tableState.'.$path);
        }

        $this->rememberSelectionBeforeUpdate($path);

        $this->rememberActionFormStateBeforeUpdate('tableState.'.$path);
    }

    public function updatedTableState(mixed $value, string $path): void
    {
        // `mode` decides what `selection.records` means — an entangled write
        // outside the two known shapes is corruption ({@see normalizeSelectionMode}).
        if ($path === 'selection.mode') {
            $this->normalizeSelectionMode();
        }

        // Space, a range and the sweep write the list straight through the
        // entangle; a record the table keeps out of the selection is taken
        // back out here (InactiveRow::selectable(false)).
        $this->refuseLockedSelectionWrite();

        // A tick moves the totals and nothing else the server draws.
        $this->answerSelectionWithSummaries($path);

        // What the write invalidates is a decision about the path; doing the
        // resetting is this host's job. See StateInvalidation for the rules,
        // including why a re-sort leaves the selection alone and a filter does
        // not.
        if ($this->invalidateTableStateFor($path)) {
            return;
        }

        // A field inside an action/halt modal form changed — run its reactive
        // afterStateUpdated() callback against the live form-data bag. The
        // mapping from path to form is shared with the page host
        // (InteractsWithActionForms), which is why the path goes in absolute.
        $this->dispatchActionFormStateUpdate('tableState.'.$path);
    }

    /**
     * Coerce the page size the client just sent back into something the table
     * actually offers.
     *
     * The select posts its value as a numeric *string*, which would otherwise
     * travel all the way into the cache key and the query-string "except"
     * comparison as `"25" !== 25`. And nothing stops a crafted payload from
     * writing `perPage: 500000` over the wire, which is a page-sized read of
     * the whole table — so anything outside the offered options falls back to
     * the configured default.
     */
    protected function normalizePerPage(): void
    {
        $table = $this->getTable();
        $value = $this->tableState->get('pagination.perPage');

        $perPage = is_numeric($value) ? (int) $value : 0;

        if (! in_array($perPage, $table->getPerPageOptions(), true)) {
            $perPage = $table->getPerPage();
        }

        $this->tableState->set('pagination.perPage', $perPage);
    }

    // ==========================================
    // Table Configuration & Query Building
    // ==========================================

    /**
     * Get the configured table instance
     */
    #[ServerOnly]
    public function getTable(): Table
    {
        if ($this->tableInstance === null) {
            $this->tableInstance = $this->table(($this->wireTableClass)::make());
            $this->tableInstance->livewireComponent($this);
            $this->composeTableThroughPlugins($this->tableInstance);
        }

        return $this->tableInstance;
    }

    /**
     * Let anything installed change this table before anything reads it.
     *
     * Here rather than in the query service, and that placement is the whole
     * point: `table.configuring` runs inside `TableQueryService` on the arrays
     * the planner is about to consume, so a column added there is searched and
     * sorted on and never rendered. This runs on the composed instance, once,
     * next to the line that gives it its host — so a column added by a plugin is
     * a column the user sees.
     *
     * Guarded by `hasHook()` rather than by the payload's own early return: the
     * two setters below would otherwise re-wrap the column set on every table in
     * an application that installs no plugins at all. That guard is
     * {@see HookDispatch}'s since the surface grew to eight hooks — the check was
     * being written out at each new dispatch site, which is how one of them ends
     * up missing it.
     */
    private function composeTableThroughPlugins(Table $table): void
    {
        $payload = HookDispatch::typed(Hook::TableComposing, fn () => new TableComposingPayload(
            table: $table,
            columns: $table->getColumns(),
            filters: $table->getFilters(),
            target: HookTarget::for('table', $this, $table->getModelClass()),
        ));

        if ($payload === null) {
            return;
        }

        $table->columns($payload->columns)->filters($payload->filters);
    }

    /**
     * Abstract method - must be implemented in the component
     */
    abstract public function table(Table $table): Table;

    /**
     * Get or create the TableQueryService.
     */
    protected function getQueryService(): TableQueryService
    {
        if ($this->queryService === null) {
            // Resolved, not shared: the service memoises the last query plan, so
            // a container singleton would leak one table's plan into the next.
            $this->queryService = app(TableQueryService::class);
        }

        return $this->queryService;
    }

    // ==========================================
    // Table Polling
    // ==========================================

    /**
     * Refresh table data (called by wire:poll and by the live() nudge).
     *
     * **A tick refreshes the data and nothing else.** Whatever it answers with is
     * confined to the rows: changed rows as partials, nothing when nothing moved,
     * and when the page itself moved, the data region's island alone. The
     * toolbar, the filter panels, the modals and every floating panel opened from
     * them are left exactly as the user has them — a full render would morph them
     * mid-use, which is how an open date picker in a modal lost its position on
     * every tick.
     */
    public function refreshTable(): void
    {
        // Paused (the Stop control, pollWhen()): one ordinary render, which is
        // what takes the wire:poll wrapper out of the page.
        if (! $this->shouldPoll()) {
            return;
        }

        // Pooled with anything else — a field update in an open modal, a page
        // change, a cell save: that request renders anyway, and a skip from here
        // would swallow the render the other call needs. Let it, with fresh data.
        // A host that is no Livewire component has no request to share.
        $id = method_exists($this, 'getId') ? $this->getId() : null;

        if ($id !== null && ! PollCommit::isAlone($id, ['refreshTable'], component: $this instanceof Component ? $this : null)) {
            $this->tableInstance = null;

            return;
        }

        // A modal with a form is open: leave the page alone entirely. A tick
        // reaching the server before debounced wire:model.live values are synced
        // would morph over what the user is typing. wire:poll stays in the DOM, so
        // the data catches up on the first tick after the modal closes.
        if ($this->actionFrameCount() > 0 || $this->tableState->get('modal.halt.show')) {
            $this->skipTableRender();

            return;
        }

        // Opt-in change detection: skip the full render (query + summaries +
        // DOM morph) when a cheap checksum of the filtered data is unchanged.
        if ($this->shouldSkipPollRender()) {
            $this->skipTableRender();

            return;
        }

        // The table instance is recreated on each request, so dropping it is what
        // makes the poll fetch new data.
        $this->tableInstance = null;

        // …and where the table asked for row partials, send the rows that moved
        // rather than the page they sit in. This is the freshness half of the ERP
        // case: while several people edit one table, a colleague's write should
        // repaint their row and leave everything else — including whatever the
        // reader has half-typed in a cell of their own — untouched.
        if ($this->queueChangedRowPartials()) {
            return;
        }

        $this->renderTableDataRegionOnly();
    }

    /**
     * Answer this request with the data region's island and nothing around it.
     *
     * Unless the same request also changed what the table shows — a page size, a
     * sort, a filter Livewire pooled into the tick's commit — which the toolbar
     * and the filter chips have to reflect, so the full render stands.
     */
    protected function renderTableDataRegionOnly(): void
    {
        if ($this->tableStateChangedThisRequest || ! method_exists($this, 'getIslands')) {
            return;
        }

        // Only an island this component has rendered before can be sent alone;
        // without one, renderIsland() renders nothing and the skip would leave
        // the rows stale.
        $region = array_filter(
            $this->getIslands(),
            fn (array $island): bool => $island['name'] === 'data-region' && ! empty($island['token']),
        );

        if ($region === []) {
            return;
        }

        $this->renderIsland('data-region');
        $this->skipTableRender();
    }

    /**
     * Queue a partial for each row whose data moved since the last poll.
     *
     * Which rows changed is worked out **server-side, from this component's own
     * page**, and deliberately not carried on the broadcast: the channel is
     * scoped to a model class rather than to a viewer, so putting record keys on
     * it would tell every listener which records exist and change — including the
     * ones their own query would never return. The event stays a bare "something
     * moved" signal and each listener answers it for its own rows.
     *
     * A row is "the same row" by key and "unchanged" by a hash of its own
     * attributes. Deliberately not the `updated_at` the optimistic lock uses:
     * that column is stored to the second, so two writes inside one second look
     * identical and the second one would never be sent. Hashing what the record
     * holds costs nothing extra — the page is already in memory — and sees every
     * change to the record itself.
     *
     * It shares the blind spot of `pollChangeDetection()`'s default: a change
     * that never touches the parent row (a child-table rollup, a computed column)
     * is invisible to it, and a table that renders one should say so with a
     * `pollChangeDetection()` closure, which decides whether the poll renders at
     * all before this is reached.
     *
     * The hashes live in the poll state, which costs the snapshot a few bytes a
     * row and is why this only runs where row partials are on.
     *
     * **The key SET changing means the whole data region**, and that is not a
     * shortcut: a row that arrived, left, or moved under the sort is a change no
     * per-row partial can express — the page's shape moved, not a row's contents.
     *
     * Returns whether the request is answered (rows queued, or nothing moved);
     * false leaves the caller to render the region.
     */
    protected function queueChangedRowPartials(): bool
    {
        $table = $this->getTable();

        if (! $table->usesRowPartials() || ! method_exists($this, 'renderPartial')) {
            return false;
        }

        $ordered = $this->pageRecordsByKey();
        $stamps = RowStamps::of($ordered, $table->getPrimaryKey());
        $changed = RowStamps::changed($this->tableState->get('polling.rows'), $stamps);

        $this->tableState->set('polling.rows', $stamps);

        // Null, not empty: the page holds different rows than last time, so no
        // per-row partial can describe what happened and the region renders whole.
        if ($changed === null) {
            return false;
        }

        // The changed rows may decide whether the page has an expander column
        // at all, which lives in the header and footer too — see
        // rowPartialsKeepExpanderColumn().
        if ($changed !== [] && ! $this->rowPartialsKeepExpanderColumn($ordered, $changed)) {
            return false;
        }

        // Nothing moved, and this knew it per row rather than from a checksum over
        // the set — so the poll can answer with nothing at all. That is the common
        // case on a table nobody is editing, and the cheapest answer there is.
        if ($changed === []) {
            $this->skipTableRender();

            return true;
        }

        $partials = TablePartials::for($table, $this, $this->tableRenderPlan());
        $moved = array_intersect_key($ordered, array_flip($changed));

        foreach ($partials->rows($ordered, $changed) as $name => $html) {
            $this->renderPartial($name, $html);
        }

        foreach ($partials->satellites($moved) as $name => $html) {
            $this->renderPartial($name, $html);
        }

        return true;
    }

    /**
     * The page's records keyed by primary key, in display order.
     *
     * @return array<array-key, Model>
     */
    private function pageRecordsByKey(): array
    {
        $key = $this->getTable()->getPrimaryKey();
        $ordered = [];

        foreach ($this->getTableRecords() as $record) {
            $ordered[(string) $record->{$key}] = $record;
        }

        return $ordered;
    }

    /**
     * Remember the rows this render sends, as the poll would.
     *
     * The poll compares the page against the rows it last SENT, and a render
     * sends rows too — the first one of the page, a page-size change, a sort.
     * Stamped only on a tick, the first tick after any of those found nothing
     * to compare against, took the page for a different one and sent the whole
     * data region again: 3.9 MB a second after an order of a hundred rows
     * opened, on every visit, with nothing changed.
     */
    private function stampRenderedRows(): void
    {
        $table = $this->getTable();

        if (! $table->usesRowPartials() || ! $table->isPolling()) {
            return;
        }

        $this->tableState->set('polling.rows', RowStamps::of($this->pageRecordsByKey(), $table->getPrimaryKey()));
    }

    /**
     * Suppress this request's re-render — unless the request also changed what
     * the table renders.
     *
     * Several endpoints want the DOM left exactly as it is: a poll that found
     * nothing new, and every inline-edit call, whose optimistic cell state a
     * morph would reset. None of them may skip *unconditionally*, because
     * Livewire merges everything queued for one component into one commit: the
     * per-page select's update and an in-flight `updateTableCell()` arrive
     * together, updates applied first. Skipping there answers with no HTML at
     * all — the new page size is in the snapshot, so the server looks correct,
     * while the browser keeps the old rows until whatever the user does next
     * forces a render.
     *
     * The cell state a skip protects is moot in that case anyway: the rows it
     * belongs to are being replaced.
     */
    protected function skipTableRender(): void
    {
        if ($this->tableStateChangedThisRequest) {
            return;
        }

        if (method_exists($this, 'skipRender')) {
            $this->skipRender();

            // …and the data region, when the browser aimed the call at it —
            // Livewire renders a targeted island whatever the call decided.
            IslandRenderSkip::decline($this, 'data-region');
        }
    }

    /**
     * Record that this request changed what the table renders, and take back any
     * skip already granted for it.
     *
     * The taking-back is the point, and it is why this cannot be a bare flag.
     * A property update always reaches the component before any method call, so
     * the per-page select could be handled by having `skipTableRender()` consult
     * a flag. A *page* change cannot: `setPage()` is a method call like
     * `updateTableCell()`, they are ordered by when the browser queued them, and
     * the browser queues the edit FIRST — the input's blur fires on the way to
     * the pagination link that is about to be clicked. The skip was therefore
     * already applied by the time the page changed, and a flag consulted earlier
     * had nothing left to prevent.
     *
     * Same store `skipRender()` itself writes to, so this un-does exactly what
     * that did and nothing else — Livewire reads the value once, at render.
     */
    protected function markTableViewChanged(): void
    {
        $this->tableStateChangedThisRequest = true;

        // Guarded like skipTableRender(): WithTable is exercised on plain hosts
        // that are not Livewire components at all.
        if (method_exists($this, 'skipRender') && function_exists('Livewire\store')) {
            store($this)->set('skipRender', false);
            IslandRenderSkip::revoke($this);
        }
    }

    /**
     * The same verdict for a request that WRITES a cell — one the table usually
     * wants to render.
     *
     * An inline edit is rarely only about the cell it touched: summaries, group
     * rollups, footer totals and any column derived from the edited value all go
     * stale the moment the write lands, and skipping the render leaves them
     * showing the previous value until something else re-renders the page.
     *
     * The render used to be skipped to protect the cell's own optimistic state
     * from the morph. That protection is now the cell's: `wire:ignore.self` keeps
     * its root out of the morph, and it reconciles through its sync node, which
     * will not touch a value being typed or a write still in flight. So the
     * default flipped, and {@see Table::refreshAfterEdit()} is the way back for a
     * table where the extra query per edit is not worth it.
     */
    protected function skipTableRenderAfterWrite(): void
    {
        if ($this->getTable()->shouldRefreshAfterEdit()) {
            return;
        }

        $this->skipTableRender();
    }

    /**
     * Compare the poll checksum with the previous one; true = data unchanged.
     *
     * The new checksum is stored in state either way, so the next poll
     * compares against the latest observed data.
     */
    protected function shouldSkipPollRender(): bool
    {
        $detector = $this->getTable()->getPollChangeDetection();

        if ($detector === false) {
            return false;
        }

        // The user changed the view in this same pooled request. The data may
        // well be unchanged, but the rendering of it is not — skipping here
        // would swallow their per-page/sort/filter change until the next
        // roundtrip.
        if ($this->tableStateChangedThisRequest) {
            return false;
        }

        $checksum = $this->computePollChecksum($detector);

        // No checksum available (e.g. model without timestamps) — always render.
        if ($checksum === null) {
            return false;
        }

        $previous = $this->tableState->get('polling.checksum');
        $this->tableState->set('polling.checksum', $checksum);

        return $previous !== null && $previous === $checksum;
    }

    /**
     * Checksum of the current filtered data set.
     *
     * Default (true): COUNT(*) + MAX(updated_at) in one query. This misses
     * changes that don't touch the parent row (e.g. child-table rollups) —
     * pass a closure to pollChangeDetection() for those cases.
     */
    protected function computePollChecksum(bool|callable $detector): ?string
    {
        // No query to COUNT/MAX over; a null token makes the poll compare the
        // rows it drew instead, which is what a source's own changeToken() of
        // null already means.
        if ($this->getTable()->hasCustomDataSource()) {
            return null;
        }

        $query = $this->buildTableQuery()->reorder();

        if ($detector !== true) {
            return (string) $detector($query);
        }

        // The COUNT/MAX half belongs to whatever the rows come from, so it is
        // asked of the source rather than assembled here. Built over *this*
        // query — the narrowed one — because that is the set being polled, not
        // the table's base query.
        $token = (new EloquentDataSource($query))->changeToken(new QueryPlan);

        if ($token === null) {
            return null;
        }

        // The write generation is the third term, and it is what makes this
        // usable. `updated_at` is stored to the second, so an edit landing in the
        // same second as the tick that took the last checksum is indistinguishable
        // from no edit at all — and the change is then missed for good, not merely
        // shown late, because the next tick compares against that same second. The
        // counter moves on every write through a table whatever the clock says,
        // while COUNT and MAX still catch a write that never went through one.
        // It is the half no data source can answer for: it is about this
        // application's writes, not about the dataset.
        $generation = app(WriteGeneration::class)->current($this->queryCacheScope($this->getTable()));

        return $token.'|'.$generation;
    }

    /**
     * Check if polling should be active.
     */
    #[ServerOnly]
    public function shouldPoll(): bool
    {
        if (! $this->tableState->get('polling.active')) {
            return false;
        }

        $table = $this->getTable();

        if (! $table->isPolling()) {
            return false;
        }

        $condition = $table->getPollingCondition();

        if ($condition) {
            return call_user_func($condition, $this);
        }

        return true;
    }

    /**
     * Pause table polling.
     */
    public function pauseTablePolling(): void
    {
        $this->tableState->set('polling.active', false);
    }

    /**
     * Resume table polling.
     */
    public function resumeTablePolling(): void
    {
        $this->tableState->set('polling.active', true);
    }

    /**
     * Toggle table polling.
     */
    public function toggleTablePolling(): void
    {
        $this->tableState->set('polling.active', ! $this->tableState->get('polling.active'));
    }

    /**
     * Get polling configuration for view.
     */
    #[ServerOnly]
    public function getTablePollingConfig(): array
    {
        $table = $this->getTable();

        if (! $table->isPolling()) {
            return ['enabled' => false];
        }

        return array_merge($table->getPollingConfig(), ['active' => $this->tableState->get('polling.active') && $this->shouldPoll()]);
    }

    /**
     * Get wire:poll attribute for table container.
     */
    #[ServerOnly]
    public function getTablePollingAttribute(): ?string
    {
        $table = $this->getTable();

        if (! $table->isPolling() || ! $this->shouldPoll()) {
            return null;
        }

        $directive = $table->getPollingDirective();

        if (! $directive) {
            return null;
        }

        // Add method name
        return $directive.'="refreshTable"';
    }

    /**
     * Load the table data (called when lazy loading is ready)
     */
    public function loadTable(): void
    {
        $this->tableState->set('ready', true);

        // This request is the table's arrival, and it has to render: the
        // placeholder asks once (`x-intersect.once`) and never again. Livewire
        // bundles every call made in the same tick into one request, so a
        // listener that ends in `skipRender()` — a status ping dispatched on page
        // load, say — rode along with this call and suppressed the render for
        // both. The state flipped to ready, no markup came back, and the
        // placeholder stayed up for good.
        //
        // Both halves are needed because the order inside the request is the
        // client's: clearing the store key undoes a skip that ran before this
        // call, and `forceRender()` turns one that runs after it into a no-op.
        // Guarded like markTableViewChanged(): WithTable runs on plain hosts too.
        if (method_exists($this, 'forceRender') && function_exists('Livewire\store')) {
            store($this)->set('skipRender', false);
            $this->forceRender();
        }
    }

    /**
     * What this render resolved — see {@see TableRenderPlan}.
     *
     * Deliberately NOT memoised across renders. The plan reads table state, and
     * a request is free to write state before it renders (a filter, a cell edit,
     * a page change); a memo living longer than one render would hand the second
     * render the first one's answers. {@see getTableProperty()} therefore drops
     * it as each render begins, and this rebuilds on demand — which is exactly
     * what the view's `@php` block used to do, so it costs nothing new.
     *
     * The memo is what makes it shareable WITHIN a render: the main view and
     * every island body resolve the same instance rather than each rebuilding.
     *
     * **Resolved on first use, not handed to the view.** That is load-bearing
     * rather than lazy for its own sake: a view is allowed to reconfigure the
     * table before the part that reads the plan renders, and one does —
     * `wire-sortable`'s table view applies the user's persisted column order by
     * calling `$table->columns(...)` in its own `@php` block, ahead of including
     * wire-table's view. A plan built in this method, when the innermost view
     * asks for it, sees that order; a plan built here in `getTableProperty()` saw
     * the order the component declared and silently undid the reorder.
     */
    #[ServerOnly]
    public function tableRenderPlan(): TableRenderPlan
    {
        // The records are sourced here rather than required as an argument so an
        // island body can ask for the plan with nothing but the component. They
        // are memoised by getTableRecords() for every path except lazy-not-ready,
        // which returns a fresh empty collection each call — value-identical, so
        // the plan agrees with the view either way.
        if ($this->renderPlan === null) {
            $this->resolveDatePresets();
            $this->syncTableFilterDraft();
            $this->countFilterOptions();
            $this->stampRenderedRows();
        }

        return $this->renderPlan ??= TableRenderPlan::build(
            $this->getTable(),
            $this,
            $this->getTableRecords(),
        );
    }

    /**
     * Write today's dates for every date range that holds a preset name.
     *
     * The name is what is kept (a saved view, a link: "last 7 days" stays
     * relative), but the picker shows — and the user edits — the two dates. A
     * state that arrives with the name alone, or with yesterday's dates, gets
     * them worked out again here, before the render the picker draws.
     */
    protected function resolveDatePresets(): void
    {
        $table = $this->getTable();

        $sources = ['filters' => $table->getFilters(), 'columnFilters' => array_filter(array_map(fn ($column) => $column->getFilter(), $table->getColumns()))];

        // A deferred panel's picker draws the draft, so a preset chosen there
        // needs its dates worked out there too.
        if ($table->hasDeferredFilters() && is_array($this->tableState->get('filterDraft'))) {
            $sources['filterDraft'] = $sources['filters'];
        }

        foreach ($sources as $key => $filters) {
            $state = $this->tableState->get($key, []);
            $changed = false;

            foreach ($filters as $name => $filter) {
                // At the filter's state path: a dotted (relation) name is nested
                // state, the way the filter binds it and the query reads it.
                $stateKey = $key === 'columnFilters' ? $table->getColumns()[$name]->getName() : $filter->getName();
                $value = data_get($state, $stateKey);

                if (! $filter instanceof DateFilter || $filter->presetFromState($value) === null) {
                    continue;
                }

                $range = $filter->resolveRange($value);

                if (($value['from'] ?? null) !== $range['from'] || ($value['to'] ?? null) !== $range['to']) {
                    data_set($state, $stateKey, array_merge($value, $range));
                    $changed = true;
                }
            }

            if ($changed) {
                $this->tableState->set($key, $state);
            }
        }
    }

    /**
     * Hand every select filter that counts its options (or reads them from the
     * data) this render's counts — see {@see FilterFacets}. Once per render,
     * with the plan: a count belongs to the state the rows were drawn from.
     */
    protected function countFilterOptions(): void
    {
        $table = $this->getTable();

        if (! $this->isTableReady()) {
            return;
        }

        $facets = null;
        $scope = $this->queryCacheScope($table);
        $ttl = $table->getQueryCacheTtl() ?? (int) config('wire-table.defaults.facet_cache_ttl', 60);
        // Kept for this component instance only — see FilterFacets.
        $owner = $this instanceof Component ? static::class.':'.$this->getId() : null;
        $filterValues = $this->tableState->get('filters', []);
        $columnFilterValues = $this->tableState->get('columnFilters', []);
        $search = $this->tableState->get('search');

        foreach ($table->getFilters() as $filter) {
            if ($filter instanceof SelectFilter && $filter->wantsFacets() && $filter->canView()) {
                $facets ??= app(FilterFacets::class);
                $filter->facets($facets->count($table, $filter, $filterValues, $columnFilterValues, $search, $filter->getName(), isColumnFilter: false, cacheScope: $scope, ttl: $ttl, cacheOwner: $owner));
            }

            // A query builder's select fields list and count their values too —
            // over the table as everything but the builder narrows it, the same
            // rule a panel filter is counted by.
            if ($filter instanceof QueryBuilderFilter && $filter->canView()) {
                foreach ($filter->getConstraints() as $constraint) {
                    if ($constraint instanceof SelectFilter && $constraint->wantsFacets()) {
                        $facets ??= app(FilterFacets::class);
                        $constraint->facets($facets->count($table, $constraint, $filterValues, $columnFilterValues, $search, $filter->getName(), isColumnFilter: false, cacheScope: $scope, ttl: $ttl, cacheOwner: $owner));
                    }
                }
            }
        }

        foreach ($table->getColumns() as $column) {
            $filter = $column->getFilter();

            // A column that hides its cell on some records would have those
            // values listed (and counted) here for anyone to read — no facets.
            if ($filter instanceof SelectFilter && $filter->wantsFacets() && $filter->canView() && $column->canView() && ! $column->hasRecordVisibility()) {
                $facets ??= app(FilterFacets::class);
                $filter->facets($facets->count($table, $filter, $filterValues, $columnFilterValues, $search, $column->getName(), isColumnFilter: true, cacheScope: $scope, ttl: $ttl, cacheOwner: $owner));
            }
        }
    }

    /**
     * Render the table view.
     */
    #[ServerOnly]
    public function getTableProperty(): View
    {
        $table = $this->getTable();

        $viewName = method_exists($this, 'getTableView')
            ? $this->getTableView()
            : (method_exists($table, 'getViewName') ? $table->getViewName() : 'wire-table::tables.index');

        // A new render, so a new plan. Dropped rather than built: the view
        // resolves it when it first needs it — see tableRenderPlan().
        $this->renderPlan = null;
        $this->summaryMemo = [];
        $this->subRowGrandTotalMemo = [];

        // Totals are read once per render, as they always were — the memo only
        // lets the paginator's COUNT and the footer share one statement.
        $this->forgetResultSetStats();
        $this->willDrawTableTotals();

        return view($viewName, [
            'table' => $table,
            'records' => $this->getTableRecords(),
            'component' => $this,
        ]);
    }

    // ==========================================
    // Query Building (delegated to TableQueryService)
    // ==========================================

    /**
     * Get paginated records for the table.
     *
     * Delegates query building to TableQueryService which uses
     * QueryPlanner + QueryExecutor from wire-core.
     *
     * Results are cached within the current request lifecycle to prevent
     * duplicate queries when areAllVisibleSelected() or selectAllRecords()
     * call this method after the initial render.
     */
    #[ServerOnly]
    public function getTableRecords(): LengthAwarePaginator|Paginator|CursorPaginator|Collection
    {
        if ($this->cachedRecords !== null) {
            return $this->cachedRecords;
        }

        // Allow plugin traits to intercept record fetching (e.g. reorder mode)
        if (method_exists($this, 'interceptTableRecords')) {
            $intercepted = $this->interceptTableRecords();
            if ($intercepted !== null) {
                $this->cachedRecords = $intercepted;

                // An intercepted set is still a page of records, and its sub-rows
                // still have to be batched. Returning without this sent reorder
                // mode down the per-parent N+1 the eager load exists to remove —
                // on the one mode that also drops pagination, so with the most
                // parents on the page. Pinned by wire-sortable's
                // ReorderSubRowLoadTest.
                $this->eagerLoadSubRows($this->cachedRecords);

                return $this->cachedRecords;
            }
        }

        $table = $this->getTable();

        // If lazy loading is enabled and not ready, return empty collection
        if ($table->isLazy() && ! $this->tableState->get('ready')) {
            return collect();
        }

        $records = $this->fetchTableRecords($table);

        // The stored page can point past the end of the result set — a shared
        // ?page=5 URL, a filter that shrank the set, or rows deleted by someone
        // else since the page was opened. Re-anchor to the last populated page
        // and fetch it, so an out-of-range page never renders as "no records".
        if ($this->rehomeOutOfRangePage($records)) {
            $records = $this->fetchTableRecords($table);
        }

        $this->cachedRecords = $records;

        // Eager-load sub-rows for the page in one query (avoids per-parent N+1).
        $this->eagerLoadSubRows($this->cachedRecords);

        return $this->cachedRecords;
    }

    /**
     * Livewire's page setter, with the record memo dropped.
     *
     * Paging normally arrives as a fresh request, where the memo is empty anyway.
     * Called within one request, though — which is what a "select this page"
     * after a programmatic setPage() does — the memo would still hold the
     * previous page and the caller would act on the wrong rows.
     */
    public function setPage($page, $pageName = 'page'): void
    {
        $this->paginatorSetPage($page, $pageName);

        // Every way to change page funnels through here — gotoPage(), nextPage(),
        // previousPage() and resetPage() all call it — so this is the one place
        // that has to say the rows on screen are no longer the right ones.
        $this->markTableViewChanged();

        $this->cachedRecords = null;
    }

    /**
     * Move a cursor-paginated table, which nothing else can do for it.
     *
     * Livewire's pagination is page-based — `previousPage()`, `nextPage()`,
     * `gotoPage()` — and offers no cursor equivalent, so a `CursorPaginator` had
     * no control that could drive it: the rows paged correctly but only through a
     * `cursor` query parameter nobody was setting. The cursor therefore lives in
     * table state, where the rest of this table's paging already lives, and the
     * pagination partial hands back the encoded cursor the paginator itself
     * produced.
     *
     * `null` returns to the first page, which is what the paginator means by an
     * absent cursor.
     */
    public function setTableCursor(?string $cursor = null): void
    {
        $this->tableState->set('pagination.cursor', $cursor);

        // Same reasoning as setPage(): the rows on screen are no longer the ones
        // a selection or a poll checksum was taken against.
        $this->markTableViewChanged();

        $this->cachedRecords = null;
    }

    /**
     * Run the table query for the current page, honouring the cache config.
     */
    protected function fetchTableRecords(Table $table): LengthAwarePaginator|Paginator|CursorPaginator|Collection
    {
        if ($table->hasCustomDataSource()) {
            return $this->fetchFromSource($table);
        }

        $query = $this->buildTableQuery();

        if ($table->isQueryCached()) {
            return $this->executeWithCache($table, $query);
        }

        if ($table->isPaginated()) {
            return $this->paginateQuery($table, $query);
        }

        return $this->readAll($query);
    }

    /**
     * Move the paginator back into range, reporting whether it moved.
     *
     * Only length-aware pagination can compute a last page; simple and cursor
     * modes have no total to clamp against, so the instanceof guard leaves
     * them alone. Page 1 always exists (even when empty), so an empty first
     * page is not a clamp.
     */
    protected function rehomeOutOfRangePage(mixed $records): bool
    {
        if (! $records instanceof LengthAwarePaginator) {
            return false;
        }

        if ((int) $this->getPage() <= 1) {
            return false;
        }

        $lastPage = max(1, $records->lastPage());

        if ($records->currentPage() <= $lastPage) {
            return false;
        }

        $this->setPage($lastPage);

        return true;
    }

    /**
     * Re-anchor the paginator when the current page no longer exists.
     *
     * Kept as the explicit post-mutation hook (a delete that empties the
     * current page re-anchors before the records are re-read), but the rule
     * itself now lives in getTableRecords(): every fetch clamps, so a page
     * that went out of range for any other reason — a shared ?page=5 URL, a
     * filter that shrank the set, a concurrent delete — is caught too.
     */
    #[ServerOnly]
    public function clampPageToBounds(): void
    {
        $this->getTableRecords();
    }

    /**
     * Execute query with the appropriate pagination mode.
     *
     * @param  Builder<Model>  $query
     */
    protected function paginateQuery(Table $table, Builder $query): LengthAwarePaginator|Paginator|CursorPaginator
    {
        $perPage = (int) $this->tableState->get('pagination.perPage', $table->getPerPage());

        $paging = match ($table->getPaginationMode()) {
            'simple' => PagingRequest::simple($perPage),
            // The cursor comes from table state rather than the request:
            // Livewire's pagination is page-based and has no cursor of its own
            // to read.
            'cursor' => PagingRequest::cursor($perPage, $this->tableState->get('pagination.cursor')),
            default => PagingRequest::lengthAware($perPage),
        };

        // Built over this query — already searched, filtered and sorted — rather
        // than the table's own source, which wraps the base query. Same reason
        // the poll token is: what gets paged is this set, not the table's.
        $source = new EloquentDataSource($query);

        // The COUNT, read beside the footer's totals when this render draws them.
        if ($paging->mode === PagingMode::LengthAware) {
            $paging = $paging->withTotal(
                $this->resultSetStats()->total($query, $table->getColumns(), $this->drawsQueryTotals()),
            );
        }

        // The plan the query was built from, so a source that has to honour it
        // itself can. EloquentDataSource does not need it — this query is
        // already narrowed — but the contract is the same for every source, and
        // handing it an empty plan would be a lie about what was asked for.
        return $source->paginate(
            $this->getQueryService()->getLastPlan() ?? new QueryPlan,
            $paging,
        );
    }

    /**
     * Execute query with caching.
     *
     * @param  Builder<Model>  $query
     */
    protected function executeWithCache(Table $table, Builder $query): LengthAwarePaginator|Paginator|CursorPaginator|Collection
    {
        $ttl = $table->getQueryCacheTtl();

        // The namespace says which table; the state fingerprint says which
        // view of it. A caller-supplied cacheQuery() key replaces the former
        // only — it can never opt out of the latter, or the table would freeze
        // on whichever view happened to warm the entry.
        $key = app(TableQueryCacheKey::class)->build(
            $table->getQueryCacheKey() ?? $this->generateQueryCacheKey($query),
            $this->queryCacheState($table),
            app(WriteGeneration::class)->current($this->queryCacheScope($table)),
        );

        // The cache sits *above* the source, not inside it. What makes an entry
        // stale here is the write generation and the table's own view state —
        // facts about this host, not about the dataset — so a source that knew
        // how to cache would be caching the wrong thing.
        return Cache::remember($key, $ttl, function () use ($table, $query) {
            if ($table->isPaginated()) {
                return $this->paginateQuery($table, $query);
            }

            return $this->readAll($query);
        });
    }

    /**
     * Every matching row, unpaginated — the "no pagination" table and the
     * cached form of it.
     *
     * Goes through the source for the same reason paging does: one owner for
     * how rows are read, so a custom source is asked here too rather than only
     * on the paged path.
     *
     * @param  Builder<Model>  $query
     * @return Collection<int, mixed>
     */
    protected function readAll(Builder $query): Collection
    {
        return (new EloquentDataSource($query))->get(
            $this->getQueryService()->getLastPlan() ?? new QueryPlan,
        );
    }

    /**
     * The table's state as a plan for its custom data source.
     *
     * Rebuilt on every ask rather than memoised: it is a handful of value
     * objects, and a memo would be one more thing to forget to clear when the
     * search, a filter or the sort changes mid-request.
     */
    protected function sourcePlan(): QueryPlan
    {
        $table = $this->getTable();
        $sortColumn = $this->tableState->get('sort.column', '') ?: ($table->getDefaultSort() ?? '');

        return $this->getQueryService()->planForSource(
            table: $table,
            search: $this->tableState->get('search'),
            filterValues: $this->tableState->get('filters', []),
            sortColumn: $sortColumn !== '' ? $sortColumn : null,
            sortDirection: $this->tableState->get('sort.direction', '') ?: ($table->getDefaultSortDirection() ?? 'asc'),
            columnFilterValues: $this->tableState->get('columnFilters', []),
        );
    }

    /**
     * One page — or every row — of a custom data source, as the rows the table
     * draws.
     *
     * A source answers with arrays or record contracts; everything that renders
     * a row is written against a model, so each row is handed over as a
     * {@see CollectionRow}. This is the path `->dataSource()` was documented to
     * take and never did: the fetch always planned an Eloquent query, and a
     * table with a source but no model threw before it drew.
     */
    protected function fetchFromSource(Table $table): LengthAwarePaginator|Paginator|CursorPaginator|Collection
    {
        $source = $table->getDataSource();
        $plan = $this->sourcePlan();
        $key = $table->getPrimaryKey();

        if (! $table->isPaginated()) {
            return $source->get($plan)->map(fn (mixed $row) => CollectionRow::from($row, $key))->values();
        }

        $perPage = (int) $this->tableState->get('pagination.perPage', $table->getPerPage());

        $page = $source->paginate($plan, match ($table->getPaginationMode()) {
            'simple' => PagingRequest::simple($perPage),
            'cursor' => PagingRequest::cursor($perPage, $this->tableState->get('pagination.cursor')),
            default => PagingRequest::lengthAware($perPage),
        });

        return $page->setCollection(
            collect($page->items())->map(fn (mixed $row) => CollectionRow::from($row, $key)),
        );
    }

    /**
     * Every row of a custom data source the current state matches — for the
     * footer's query-scope summaries and an "all matching" selection.
     *
     * @return Collection<int, Model>
     */
    protected function allSourceRows(): Collection
    {
        $table = $this->getTable();

        return $table->getDataSource()->get($this->sourcePlan())
            ->map(fn (mixed $row) => CollectionRow::from($row, $table->getPrimaryKey()))
            ->values();
    }

    /**
     * Current page for the query cache key suffix.
     *
     * Cursor pagination encodes its position in a cursor rather than a page
     * number — the one the table holds in its state, which is what the query
     * pages by. The request carries no cursor parameter to read.
     */
    protected function getQueryCachePage(): string
    {
        if ($this->getTable()->getPaginationMode() === 'cursor') {
            return (string) $this->tableState->get('pagination.cursor', '');
        }

        return (string) $this->getPage();
    }

    /**
     * State that shapes the cached slice and therefore belongs in the key.
     *
     * Search, filters and sort already reach the generated key through the
     * SQL and bindings, but a caller-supplied cacheQuery() key knows none of
     * them — and `perPage`/`page` reach neither key, because pagination is
     * applied inside the cache callback. Listing them all here keeps one
     * answer for both key flavours.
     *
     * @return array<string, mixed>
     */
    protected function queryCacheState(Table $table): array
    {
        $state = [
            'search' => $this->tableState->get('search'),
            'filters' => $this->tableState->get('filters', []),
            'columnFilters' => $this->tableState->get('columnFilters', []),
            'sort' => $this->tableState->get('sort', []),
        ];

        if (! $table->isPaginated()) {
            return $state;
        }

        return $state + [
            'perPage' => $this->tableState->get('pagination.perPage'),
            'page' => $this->getQueryCachePage(),
        ];
    }

    /**
     * The cache namespace for this table when cacheQuery() supplied no key.
     *
     * Override to scope entries by tenant, user or anything else the SQL does
     * not carry. The per-view state fingerprint is appended to whatever this
     * returns, so an override cannot accidentally collapse two views into one
     * entry.
     *
     * @param  Builder<Model>  $query
     */
    protected function generateQueryCacheKey(Builder $query): string
    {
        return app(TableQueryCacheKey::class)->namespaceFor($query);
    }

    /**
     * What a write invalidates: every cached slice sharing this scope.
     *
     * The model class, so two components listing the same records retire each
     * other's entries — a row edited in one table is stale in the other. A table
     * built from a bare `query()` has no model to name and falls back to its own
     * component, which is narrower but still correct for its own writes.
     *
     * Override to widen or narrow it (a tenant id, a parent record).
     */
    protected function queryCacheScope(Table $table): string
    {
        return $table->getModelClass() ?? static::class;
    }

    /**
     * Move this table's write generation on, because something wrote.
     *
     * Two readers, one counter (see {@see WriteGeneration}): it retires every
     * cached slice of the table at once, and it is the term that lets poll
     * change detection see a write that landed inside the same second as the
     * last checksum.
     */
    protected function recordTableWrite(): void
    {
        $table = $this->getTable();

        // Only the readers care, and a bump is a write to the shared cache
        // store: a table that neither caches, polls nor counts filter options
        // has nobody to tell.
        if (! $table->isQueryCached() && ! $table->isPolling() && ! $table->hasFilterFacets()) {
            return;
        }

        app(WriteGeneration::class)->bump($this->queryCacheScope($table));
    }

    /**
     * Everything that has to happen elsewhere because this request wrote.
     *
     * The two are one decision, not two: the cached slices this table serves are
     * stale, and so is every other session's screen. Splitting them is how they
     * would come apart — a caller remembering one and not the other.
     */
    protected function announceTableWrite(): void
    {
        $this->recordTableWrite();

        $table = $this->getTable();

        if (! $table->shouldBroadcastChanges()) {
            return;
        }

        try {
            event(new TableRecordsChanged($this->queryCacheScope($table)));
        } catch (Throwable $e) {
            // The write has already committed. Every caller of this runs inside a
            // try/catch that turns a throw into "the save failed" — so a
            // broadcaster having a bad day would report a landed write as failed,
            // and the cell would roll itself back to a value the database no
            // longer holds. The user retypes an edit that was never lost.
            //
            // Made likelier by ShouldBroadcastNow, which puts the broadcaster's
            // HTTP call inline in that same try. The push is an optimisation with
            // a working fallback — polling — so it is never worth a wrong answer
            // about whether the write landed.
            //
            // Reported rather than swallowed: this belongs in the log, it just
            // does not belong in the response.
            report($e);
        }
    }

    /**
     * The channel other sessions are told about this table's writes on.
     *
     * Null unless `live(broadcast: true)` is on — the view uses it to decide
     * whether to subscribe at all, so a table without the opt-in ships no
     * listener and needs no channel authorization.
     */
    #[ServerOnly]
    public function getTableLiveChannel(): ?string
    {
        $table = $this->getTable();

        return $table->shouldBroadcastChanges()
            ? TableRecordsChanged::channelFor($this->queryCacheScope($table))
            : null;
    }

    /**
     * Build the complete query with all modifications applied.
     *
     * Delegates to TableQueryService which uses the Core QueryPlanner
     * and QueryExecutor infrastructure. This replaces ~500 lines of
     * inline query building, accessor reflection, and metadata analysis.
     *
     * The resulting Builder is cached within the request lifecycle so that
     * computeTableSummaries() can reuse it without triggering a second full
     * planning pass (metadata registry + QueryPlanner + QueryExecutor).
     *
     * @return Builder<Model>
     */
    protected function buildTableQuery(): Builder
    {
        if ($this->cachedQuery !== null) {
            return clone $this->cachedQuery;
        }

        $table = $this->getTable();

        // A table over a custom source has no query to build. What asked for
        // one is a feature built on SQL (grouping, sub-rows, exports, …) and is
        // told so by name, rather than with "No model or query defined".
        if ($table->hasCustomDataSource()) {
            throw CustomDataSourceException::needsQuery($table->getDataSource()::class);
        }
        $baseQuery = $table->getQuery();
        $tableId = static::class;

        $search = $this->tableState->get('search');
        $filters = $this->tableState->get('filters', []);
        // Fall back to the configured default sort when no explicit sort is set, so
        // the rendered table and the export (getFilteredTableQuery) order identically.
        $sortColumn = $this->tableState->get('sort.column', '') ?: ($table->getDefaultSort() ?? '');
        $sortDirection = $this->tableState->get('sort.direction', '') ?: ($table->getDefaultSortDirection() ?? 'asc');
        $columnFilters = $this->tableState->get('columnFilters', []);

        // The four search/filter events bracket the build, so their two halves
        // cannot come apart — see TableQueryEvents.
        $query = app(TableQueryEvents::class)->around(
            $tableId,
            $table,
            $search,
            $filters,
            fn (): Builder => $this->getQueryService()->buildQuery(
                baseQuery: $baseQuery,
                table: $table,
                search: $search,
                filterValues: $filters,
                sortColumn: ! empty($sortColumn) ? $sortColumn : null,
                sortDirection: $sortDirection,
                columnFilterValues: $columnFilters,
            ),
        );

        $query = $this->applyGroupOrdering($query);

        // Every caller gets a copy, the first one included. Handing the first
        // caller the cached instance let the paginator, which pages by mutating
        // the builder it is given, write its limit and offset into the cache:
        // every query built after the rows were fetched was then one page, and
        // the query-scope footer totals and the sub-row grand totals added up
        // the current page instead of the whole filtered set.
        $this->cachedQuery = $query;

        return clone $query;
    }

    /**
     * Check if table is ready to display data
     */
    #[ServerOnly]
    public function isTableReady(): bool
    {
        return (bool) $this->tableState->get('ready', false);
    }

    // ==========================================
    // Sort, Search, Filter State Management
    // ==========================================

    /**
     * Sort table by column
     */
    public function sortTable(string $column): void
    {
        if (! $this->getTable()->isSortable()) {
            return;
        }

        if ($this->tableState->get('sort.column') === $column) {
            $this->tableState->set('sort.direction', $this->tableState->get('sort.direction') === 'asc' ? 'desc' : 'asc');
        } else {
            $this->tableState->set('sort.column', $column);
            $this->tableState->set('sort.direction', 'asc');
        }

        $this->resetPage();
    }

    /**
     * Reset all filters
     */
    public function resetTableFilters(): void
    {
        $this->tableState->set('filters', $this->emptyPanelFilterSlots());
        $this->tableState->set('columnFilters', $this->emptyColumnFilterSlots());
        $this->tableState->set('search', null);

        // The same consequences a control's own write has — the selection scope
        // first among them: "all matching" must not quietly widen to the rows
        // the cleared filters now let in.
        $this->invalidateTableStateFor('filters');
    }

    /**
     * Apply a deferred filter panel (Table::deferFilters()): the draft its
     * controls wrote becomes the filters the query reads, and the list starts
     * again from the first page.
     *
     * Until this runs nothing the panel holds narrows the rows — not the
     * values, not a query builder's fields or groups — however many other
     * requests (a page, a sort, a poll, a row action) go in between.
     */
    public function applyTableFilters(): void
    {
        $draft = $this->getTable()->hasDeferredFilters() ? $this->tableState->get('filterDraft') : null;

        if (! is_array($draft)) {
            $this->resetPage();

            return;
        }

        // The same write a live panel makes control by control, made at once —
        // and so the same consequences: the selection scope, the page, the
        // cursor, the view marked changed.
        $this->tableState->set('filters', $draft);
        $this->invalidateTableStateFor('filters');
    }

    /**
     * Do what a write to this table-state path invalidates (see
     * {@see StateInvalidation}). False when the path invalidates nothing.
     */
    protected function invalidateTableStateFor(string $path): bool
    {
        $invalidated = StateInvalidation::forPath($path);

        if ($invalidated === null) {
            return false;
        }

        if ($invalidated->normalisesPerPage) {
            $this->normalizePerPage();
        }

        if ($invalidated->marksViewChanged) {
            $this->markTableViewChanged();
        }

        if ($invalidated->resetsSelectionScope) {
            $this->resetSelectionScope();
        }

        if ($invalidated->resetsPage) {
            $this->resetPage();
        }

        if ($invalidated->clearsCursor) {
            $this->tableState->set('pagination.cursor', null);
        }

        return true;
    }

    /**
     * The state key a panel filter's control writes to — the filters
     * themselves, or the draft of a deferred panel.
     */
    protected function tableFilterPanelStateKey(): string
    {
        return $this->getTable()->hasDeferredFilters() ? 'filterDraft' : 'filters';
    }

    /**
     * The values the filter panel draws: what its controls are bound to.
     *
     * @return array<string, mixed>
     */
    #[ServerOnly]
    public function getTableFilterPanelValues(): array
    {
        $values = $this->tableState->get($this->tableFilterPanelStateKey(), []);

        return is_array($values) ? $values : [];
    }

    /**
     * Take the draft of a deferred panel again whenever the applied filters
     * are no longer the ones it was taken from.
     *
     * The fingerprint is what keeps this from needing every writer of the
     * filters to know about the draft: Reset, a chip's remove, a saved view,
     * a link, Apply itself — each rewrites 'filters', and the next render
     * notices and starts the draft over from them. A user's unapplied edits
     * survive every request that leaves the filters alone.
     */
    protected function syncTableFilterDraft(): void
    {
        if (! $this->getTable()->hasDeferredFilters()) {
            return;
        }

        $filters = $this->tableState->get('filters', []) ?? [];
        $fingerprint = md5(serialize($filters));

        if ($this->tableState->get('filterDraftOf') === $fingerprint && is_array($this->tableState->get('filterDraft'))) {
            return;
        }

        $this->tableState->set('filterDraft', $filters);
        $this->tableState->set('filterDraftOf', $fingerprint);
    }

    /**
     * Reset column filters only
     */
    public function resetColumnFilters(): void
    {
        $this->tableState->set('columnFilters', $this->emptyColumnFilterSlots());
        $this->invalidateTableStateFor('columnFilters');
    }

    /**
     * Clear a single filter (used by the indicator chips' remove buttons).
     */
    public function removeTableFilter(string $name): void
    {
        $filters = $this->tableState->get('filters', []);
        Arr::forget($filters, $name);

        // A filter with an operator picker keeps its slot, back on the default
        // comparison — the picker binds into it and an absent path shows no
        // operator at all.
        $slot = Arr::get($this->emptyPanelFilterSlots(), $name);
        if ($slot !== null) {
            Arr::set($filters, $name, $slot);
        }

        // Prune empty parent nests left behind by a dotted (relation) filter name
        // so cleared filters don't accumulate stale [] containers in the state.
        if (str_contains($name, '.')) {
            $parent = substr($name, 0, strrpos($name, '.'));
            if (Arr::get($filters, $parent) === []) {
                Arr::forget($filters, $parent);
            }
        }

        $this->tableState->set('filters', $filters);
        $this->invalidateTableStateFor('filters');
    }

    /**
     * Cleared state for the panel filters that cannot simply be absent: one
     * with an operator picker keeps `{value: null, operator: <default>}`.
     *
     * @return array<string, mixed>
     */
    protected function emptyPanelFilterSlots(): array
    {
        $slots = [];

        foreach ($this->getTable()->getFilters() as $filter) {
            if ($filter->hasOperatorPicker()) {
                Arr::set($slots, $filter->getName(), $filter->wrapValue(null));
            } elseif (! $filter->isMultiple() && is_array($filter->emptyState())) {
                // A keyed shape the controls bind into — a range's bounds, a
                // query builder's {combinator, rules}.
                Arr::set($slots, $filter->getName(), $filter->emptyState());
            }
        }

        return $slots;
    }

    /**
     * Cleared state for the header filters: each column's empty slot, so a
     * multi-select stays an array and an operator picker keeps its operator.
     *
     * @return array<string, mixed>
     */
    protected function emptyColumnFilterSlots(): array
    {
        $slots = [];

        foreach ($this->getTable()->getColumns() as $column) {
            if ($column->isFilterable()) {
                $slots[$column->getName()] = $column->initialFilterState();
            }
        }

        return $slots;
    }

    /**
     * Indicator labels for active filters, keyed by filter name.
     *
     * Drives the indicator chips rendered under the table toolbar.
     *
     * @return array<string, string>
     */
    #[ServerOnly]
    public function getActiveFilterIndicators(): array
    {
        $filters = $this->tableState->get('filters', []);
        $indicators = [];

        foreach ($this->getTable()->getFilters() as $filter) {
            if (! $filter->canView()) {
                continue;
            }

            $indicator = $filter->getIndicator(data_get($filters, $filter->getName()));

            if ($indicator !== null) {
                $indicators[$filter->getName()] = $indicator;
            }
        }

        return $indicators;
    }

    /**
     * Indicator labels for active column header filters, keyed by column name.
     *
     * Column filter state is stored unwrapped under columnFilters.<name>, which
     * Filter::getIndicator() consumes directly (a scalar/keyed-array passes
     * through extractValue()), so header filters reuse the same chip pipeline as
     * the panel filters.
     *
     * @return array<string, string>
     */
    #[ServerOnly]
    public function getActiveColumnFilterIndicators(): array
    {
        $values = $this->tableState->get('columnFilters', []);
        $indicators = [];

        foreach ($this->getTable()->getColumns() as $column) {
            $filter = $column->getFilter();
            if ($filter === null || ! $filter->canView()) {
                continue;
            }

            $indicator = $filter->getIndicator($values[$column->getName()] ?? null);

            if ($indicator !== null) {
                $indicators[$column->getName()] = $indicator;
            }
        }

        return $indicators;
    }

    /**
     * "Only this value" / "Exclude this value" from a cell's menu: set the
     * column's header filter to the value the record holds in that column.
     *
     * The value is read from the record on the server, never taken from the
     * page: the cell shows a formatted value ("12. 3. 2026", "Administrator"),
     * and the filter compares the stored one. A column whose filter cannot say
     * it (exclusion without a negative operator) is left as it was.
     */
    public function filterByCellValue(string $recordKey, string $column, bool $exclude = false): void
    {
        $columnObject = $this->findColumn($column);
        $filter = $columnObject?->getFilter();

        if ($columnObject === null || $filter === null || ! $filter->canView() || ! $columnObject->canView()) {
            return;
        }

        $record = $this->getTable()->getQuery()->whereKey($recordKey)->first();

        // A cell the user cannot see is not a value they may filter by.
        if ($record === null || ! $columnObject->isVisibleForRecord($record)) {
            return;
        }

        $state = $filter->stateForCellValue(data_get($record, $column), $exclude);

        if ($state === null) {
            return;
        }

        $columnFilters = $this->tableState->get('columnFilters', []);
        $columnFilters[$column] = $state;
        $this->tableState->set('columnFilters', $columnFilters);
        $this->invalidateTableStateFor('columnFilters');
    }

    /**
     * Clear a single column header filter (used by its indicator chip's remove
     * button), mirroring removeTableFilter() for panel filters.
     */
    public function removeColumnFilter(string $name): void
    {
        $columnFilters = $this->tableState->get('columnFilters', []);
        Arr::forget($columnFilters, $name);

        $slot = $this->emptyColumnFilterSlots()[$name] ?? null;
        if ($slot !== null) {
            $columnFilters[$name] = $slot;
        }

        if (str_contains($name, '.')) {
            $parent = substr($name, 0, (int) strrpos($name, '.'));
            if (Arr::get($columnFilters, $parent) === []) {
                Arr::forget($columnFilters, $parent);
            }
        }

        $this->tableState->set('columnFilters', $columnFilters);
        $this->invalidateTableStateFor('columnFilters');
    }

    /**
     * Find a column by name
     */
    protected function findColumn(string $name): ?Column
    {
        return $this->getTable()->findColumn($name);
    }

    // ─── Summaries ───────────────────────────────────────

    /**
     * Compute all column summaries.
     * Returns an array keyed by column name.
     *
     * @param  string  $scope  'page' (current page), 'query' (all filtered),
     *                         'selection' (selected rows), or 'subRows'
     * @param  mixed  $parentRecord  Parent record (only for 'subRows' scope)
     * @param  Collection<int, mixed>|null  $subRecords  Pre-fetched sub-rows (avoids a
     *                                                   second query when the caller already has them)
     * @return array [columnName => [['label' => ..., 'value' => ...], ...], ...]
     */
    #[ServerOnly]
    public function computeTableSummaries(string $scope = 'query', mixed $parentRecord = null, ?Collection $subRecords = null): array
    {
        // The desktop `<tfoot>` and the mobile card footer are two renderings of
        // one set of totals in the same document — both halves are always in it,
        // only CSS decides which is shown — so this ran the whole aggregate batch
        // twice per render of a stacked table, producing byte-identical SQL. The
        // memo is per render, so the second reading is free.
        //
        // Only the main-table scopes are memoised. The sub-rows scope is asked per
        // parent record and has no single answer to remember.
        if ($parentRecord === null && $subRecords === null) {
            return $this->summaryMemo[$scope] ??= $this->resolveTableSummaries($scope);
        }

        return $this->resolveTableSummaries($scope, $parentRecord, $subRecords);
    }

    /**
     * @param  Collection<int, mixed>|null  $subRecords
     * @return array<string, array<int, array<string, mixed>>>
     */
    private function resolveTableSummaries(string $scope, mixed $parentRecord = null, ?Collection $subRecords = null): array
    {
        $table = $this->getTable();
        $set = app(SummarySet::class);

        // Sub-rows summarise a parent's children, over the sub-row columns.
        // Already-fetched children are reused; only an unprovided set queries.
        // Only the subRows-scoped summaries belong to the panel: a sub-row
        // column's query-scoped one is the grand total in the main footer.
        if ($scope === 'subRows' && $parentRecord !== null && $table->hasSubRows()) {
            return $set->build(
                $table->getSubRowColumns(),
                $subRecords ?? $this->getSubRows($parentRecord),
                scopes: ['subRows'],
            );
        }

        // What a scope *means* is the host's to answer — only it knows which
        // rows are on the page and which are selected. The page scope is
        // unwrapped: getTableRecords() hands back a paginator whenever the table
        // is paginated, and the summaries take a Collection, so "this page" was
        // a TypeError on every paginated table — hidden only because summaries
        // are usually exercised unpaginated. Read for that scope only: the
        // others never look at the page.
        $records = match ($scope) {
            'page' => $this->pageRecordsCollection(),
            'selection' => $this->getSelectedRecords(),
            default => collect(),
        };

        // A custom source has no query to aggregate in SQL: the query-scope
        // totals are computed over every row it matches instead.
        if ($scope === 'query' && $table->hasCustomDataSource()) {
            return $set->build($table->getColumns(), $this->allSourceRows(), null);
        }

        if ($scope !== 'query') {
            return $set->build($table->getColumns(), $records);
        }

        // Only the query scope hands the batcher something to batch — and the
        // batch may already have been read beside the paginator's COUNT.
        $query = $this->buildTableQuery();

        return $set->build(
            $table->getColumns(),
            $records,
            $query,
            batched: $this->resultSetStats()->aggregates($query, $table->getColumns()),
        );
    }

    /**
     * The page's records as a Collection, whichever paginator holds them.
     *
     * @return Collection<int, mixed>
     */
    private function pageRecordsCollection(): Collection
    {
        $records = $this->getTableRecords();

        return $records instanceof Collection ? $records : collect($records->items());
    }

    /**
     * The filtered set's count and totals, memoised for the request — see
     * {@see ResultSetStats}.
     */
    protected function resultSetStats(): ResultSetStats
    {
        return $this->resultSetStats ??= app(ResultSetStats::class);
    }

    /**
     * Drop the count and totals read so far. Called wherever the records are
     * dropped because the set may have changed under the same query: a write,
     * an import, a row refresh.
     */
    protected function forgetResultSetStats(): void
    {
        $this->resultSetStats?->forget();
    }

    /**
     * Say that this request draws the footer's totals, so a COUNT read from
     * here on carries them. Without it a COUNT runs alone: a poll tick that
     * finds nothing changed reads the page and draws nothing, and the totals
     * would be a pass over the set it did not need.
     */
    protected function willDrawTableTotals(): void
    {
        $this->drawsTableTotals = true;
    }

    /** Whether the totals this request draws are the whole filtered set's. */
    private function drawsQueryTotals(): bool
    {
        return $this->drawsTableTotals
            && $this->tableHasSummaries()
            && $this->tableState->get('summary.scope', 'query') === 'query';
    }

    /**
     * Check if any column has a summary defined.
     */
    #[ServerOnly]
    public function tableHasSummaries(): bool
    {
        $table = $this->getTable();

        foreach ($table->getColumns() as $column) {
            if ($column->hasSummary()) {
                return true;
            }
        }

        return $this->tableHasSubRowGrandTotals();
    }

    /**
     * Whether any sub-row column declares a 'query'-scoped summary — a grand
     * total of children across all parents, rendered in the main footer.
     */
    #[ServerOnly]
    public function tableHasSubRowGrandTotals(): bool
    {
        $table = $this->getTable();

        if ($table->getSubRowRelation() === null) {
            return false;
        }

        foreach ($table->getSubRowColumns() as $column) {
            if ($column->hasSummaryInScope('query')) {
                return true;
            }
        }

        return false;
    }

    /**
     * Grand totals of sub-row columns across parents, for the main footer.
     *
     * A sub-row column opts in with summarize(..., scope: 'query') (the default
     * scope). The aggregate runs in SQL over the child table constrained to the
     * current parent set — 'query' = all filtered parents, 'page' = parents on
     * the current page, 'selection' = selected parents — and honours sub-row
     * scoped main filters, the subRowQuery() callback, and the interactive
     * sub-row filter bar, so the total always matches the displayed children.
     *
     * @return array<string, array<int, array<string, mixed>>> [columnName => [['label' => …, 'value' => …], …]]
     */
    #[ServerOnly]
    public function computeSubRowGrandTotals(string $scope = 'query'): array
    {
        // Asked once for the desktop footer and once for the mobile one, same as
        // the column totals above.
        return $this->subRowGrandTotalMemo[$scope] ??= $this->resolveSubRowGrandTotals($scope);
    }

    /**
     * @return array<string, array<int, array<string, mixed>>>
     */
    private function resolveSubRowGrandTotals(string $scope): array
    {
        if (! $this->tableHasSubRowGrandTotals()) {
            return [];
        }

        $childQuery = $this->buildSubRowGrandTotalQuery($scope);

        if ($childQuery === null) {
            return [];
        }

        $totals = [];
        $subRowColumns = $this->getTable()->getSubRowColumns();

        // The child query is identical for every sub-row column — batch the
        // SQL-native aggregates into one query instead of one per summary.
        $batched = app(SummaryBatch::class)->compute($subRowColumns, $childQuery, ['query']);

        foreach ($subRowColumns as $column) {
            if (! $column->hasSummaryInScope('query')) {
                continue;
            }

            $totals[$column->getName()] = $column->computeSummaries(
                collect(),
                clone $childQuery,
                ['query'],
                $batched[$column->getName()] ?? [],
            );
        }

        return $totals;
    }

    /**
     * Build the child query for sub-row grand totals: all children whose parent
     * is in the current parent set, under the same constraints the displayed
     * sub-rows use. Only direct parent→child relations (HasMany/HasOne and
     * their morph variants) are supported; other relation types yield null.
     *
     * @return Builder<Model>|null
     */
    protected function buildSubRowGrandTotalQuery(string $scope = 'query'): ?Builder
    {
        $table = $this->getTable();
        $relation = app(SubRowQuery::class)->open($table);

        if ($relation === null) {
            return null;
        }

        $childQuery = $relation->children;
        $foreignKey = $relation->foreignKey;
        $localKey = $relation->localKey;

        if ($scope === 'page') {
            // Paginators forward collection calls, so pluck() works on both.
            $childQuery->whereIn($foreignKey, $this->getTableRecords()->pluck($localKey));
        } elseif ($scope === 'selection') {
            $childQuery->whereIn($foreignKey, $this->getSelectedRecords()->pluck($localKey));
        } else {
            $parents = $this->buildTableQuery()->reorder();
            $childQuery->whereIn($foreignKey, $parents->select($parents->qualifyColumn($localKey)));
        }

        if ($callback = $table->getSubRowQueryCallback()) {
            $childQuery = $callback($childQuery) ?? $childQuery;
        }

        $childQuery = $this->applySubRowScopedFilters($childQuery);

        return $this->applyInteractiveSubRowFilters($childQuery);
    }

    /**
     * Active footer summary scope: 'page', 'query', or 'selection'.
     *
     * Falls back to 'query' when 'selection' is active but nothing is selected,
     * so the footer never shows an empty selection total.
     */
    #[ServerOnly]
    public function getSummaryScope(): string
    {
        $scope = $this->tableState->get('summary.scope', 'query');

        if ($scope === 'selection' && $this->getSelectedRecordsCount() === 0) {
            return 'query';
        }

        return in_array($scope, ['page', 'query', 'selection'], true) ? $scope : 'query';
    }

    /**
     * Set the footer summary scope (ignores unknown values).
     */
    public function setSummaryScope(string $scope): void
    {
        if (in_array($scope, ['page', 'query', 'selection'], true)) {
            $this->tableState->set('summary.scope', $scope);
        }
    }

    /**
     * Scope options to offer in the footer toggle. 'selection' only appears
     * when rows are actually selected.
     *
     * @return array<int, string>
     */
    #[ServerOnly]
    public function getSummaryScopeOptions(): array
    {
        $options = ['query', 'page'];

        if ($this->getSelectedRecordsCount() > 0) {
            $options[] = 'selection';
        }

        return $options;
    }

    // ─── Column Visibility ───────────────────────────────

    /**
     * Toggle column visibility
     */
    public function toggleColumn(string $column): void
    {
        // Only a column the picker offers may be shown or hidden: one that is
        // not toggleable, not permitted, or taken out by hidden() stays as the
        // table declared it, whatever name the browser sends.
        $target = $this->getTable()->findColumn($column);

        if ($target === null || ! $target->isToggleable() || ! $target->canView()) {
            return;
        }

        $hidden = $this->tableState->get('columns.hidden', []);
        $isHidden = in_array($column, $hidden, true);

        if ($isHidden) {
            // Show the column - remove from hidden
            $hidden = array_values(array_diff($hidden, [$column]));
        } else {
            // Hide the column - but check if it's the last visible
            $visibleCount = 0;
            $table = $this->getTable();

            foreach ($table->getColumns() as $col) {
                if ($col->isToggleable() && $col->canView()) {
                    if (! in_array($col->getName(), $hidden, true)) {
                        $visibleCount++;
                    }
                }
            }

            // Don't allow hiding the last visible column
            if ($visibleCount <= 1) {
                return;
            }

            $hidden[] = $column;
        }

        $this->tableState->set('columns.hidden', $hidden);
        $this->markTableViewChanged();
        $this->persistViewPreferences();
    }

    /**
     * Check if column is visible
     */
    #[ServerOnly]
    public function isColumnVisible(string $column): bool
    {
        $hidden = $this->tableState->get('columns.hidden', []);

        return ! in_array($column, $hidden, true);
    }

    /**
     * Reset every toggleable column back to its configured default visibility,
     * clearing any saved per-user preference.
     */
    public function resetColumns(): void
    {
        $table = $this->getTable();

        $hidden = [];
        foreach ($table->getColumns() as $column) {
            if ($column->isToggledHiddenByDefault()) {
                $hidden[] = $column->getName();
            }
        }

        $this->tableState->set('columns.hidden', $hidden);
        $this->markTableViewChanged();

        if (($key = $table->getRememberColumnsKey()) !== null) {
            $this->resolvePreferenceDriver($table)->forget($key, $this->preferenceUser());
        }
    }

    /**
     * Collapse a group, or open it again.
     *
     * Keyed by the group's comparison value rather than by the rows in it, so a
     * group stays collapsed when its contents change — a filter that swaps every
     * row in "Overdue" leaves "Overdue" collapsed, which is what the user asked
     * for.
     */
    public function toggleGroup(string $group): void
    {
        if (! $this->getTable()->hasCollapsibleGroups()) {
            return;
        }

        $collapsed = (array) $this->tableState->get('rows.collapsedGroups', []);

        $this->tableState->set(
            'rows.collapsedGroups',
            in_array($group, $collapsed, true)
                ? array_values(array_diff($collapsed, [$group]))
                : [...$collapsed, $group],
        );

        $this->markTableViewChanged();
    }

    /**
     * Whether this group's rows are hidden.
     *
     * Read by the row loop, so it is asked once per row rather than per group —
     * hence the plain in_array over a list that is at most the number of groups
     * a user has clicked.
     */
    #[ServerOnly]
    public function isGroupCollapsed(string $group): bool
    {
        return in_array($group, (array) $this->tableState->get('rows.collapsedGroups', []), true);
    }

    // ==========================================
    // Saved views
    // ==========================================

    /**
     * Save the current view under a name, replacing one of the same name.
     *
     * A Livewire endpoint, so the body lives in
     * {@see TableViewPayload}: what a view is
     * has to be one answer shared with {@see applyTableView()}, or a view would
     * restore something other than what was saved.
     */
    public function saveTableView(string $name, bool $shared = false): void
    {
        $name = trim($name);
        $key = $this->getTable()->getSavedViewsKey();

        // An empty name is the unnamed current layout, which is not a saved view
        // — accepting it here would let "Save" overwrite the live layout with
        // itself and put an entry with no label in the switcher.
        if ($key === null || $name === '') {
            return;
        }

        // A shared view is a row with no user, which everyone reads — so it is
        // written only by someone the table lets publish one.
        if ($shared ? ! $this->canShareTableViews() : ! $this->hasOwnTableViews()) {
            return;
        }

        $this->resolvePreferenceDriver($this->getTable())->save(
            $key,
            $shared ? null : $this->preferenceUser(),
            TableViewPayload::capture($this->tableState),
            $name,
        );
    }

    /**
     * Whether this user has views of their own to keep. Not a guest over a
     * store that has an "everyone" ({@see SharesViews}): a guest's row has no
     * user, and a row with no user IS the shared view — saving "my view" there
     * would publish it to every user of the table, and deleting one would take
     * a shared view down.
     */
    protected function hasOwnTableViews(): bool
    {
        return $this->preferenceUser() !== null
            || ! $this->resolvePreferenceDriver($this->getTable()) instanceof SharesViews;
    }

    /**
     * Whether this user may publish and delete views everyone sees
     * ({@see Table::shareViews()}) — through a store that has an "everyone".
     */
    #[ServerOnly]
    public function canShareTableViews(): bool
    {
        $table = $this->getTable();

        return $table->mayShareViews($this->preferenceUser())
            && $this->resolvePreferenceDriver($table) instanceof SharesViews;
    }

    /**
     * The names of the views shared with every user of this table.
     *
     * @return array<int, string>
     */
    #[ServerOnly]
    public function getSharedTableViews(): array
    {
        $table = $this->getTable();
        $key = $table->getSavedViewsKey();

        // A guest's own views are the user-less rows already: listing them
        // again as "shared" would show each one twice.
        if ($key === null || ! $table->sharesViews() || $this->preferenceUser() === null) {
            return [];
        }

        $driver = $this->resolvePreferenceDriver($table);

        return $driver instanceof SharesViews ? $driver->views($key, null) : [];
    }

    /**
     * Restore a saved view onto the current table state.
     */
    public function applyTableView(string $name, bool $shared = false): void
    {
        $table = $this->getTable();
        $key = $table->getSavedViewsKey();

        if ($key === null || $name === '') {
            return;
        }

        if ($shared ? ! in_array($name, $this->getSharedTableViews(), true) : ! $this->hasOwnTableViews()) {
            return;
        }

        $payload = $this->resolvePreferenceDriver($table)->load($key, $shared ? null : $this->preferenceUser(), $name);

        if ($payload === []) {
            return;
        }

        TableViewPayload::applyTo($payload, $this->tableState, $table);

        // A view stores its page size as it was, and the table may not offer it
        // any more — a size dropped from the options, or the -1 a removed "all"
        // option left behind, which no paginator can be handed.
        $this->normalizePerPage();

        // A restored view changes which records are on screen, so the page it
        // was saved on is not this view's page any more — and "all matching"
        // no longer names the rows the user chose.
        $this->invalidateTableStateFor('filters');
    }

    /**
     * Delete a saved view. The current layout is untouched.
     */
    public function deleteTableView(string $name, bool $shared = false): void
    {
        $key = $this->getTable()->getSavedViewsKey();

        if ($key === null || $name === '') {
            return;
        }

        if ($shared ? ! $this->canShareTableViews() : ! $this->hasOwnTableViews()) {
            return;
        }

        $this->resolvePreferenceDriver($this->getTable())->forget($key, $shared ? null : $this->preferenceUser(), $name);
    }

    /**
     * The names of this user's saved views, for the switcher.
     *
     * @return array<int, string>
     */
    #[ServerOnly]
    public function getTableViews(): array
    {
        $key = $this->getTable()->getSavedViewsKey();

        if ($key === null || ! $this->hasOwnTableViews()) {
            return [];
        }

        return $this->resolvePreferenceDriver($this->getTable())->views($key, $this->preferenceUser());
    }

    /**
     * Seed the per-user view layout from the saved preference, if the table
     * opted in with rememberColumns() and something has actually been stored.
     *
     * Covers the hidden-column set and the sub-row expansion baseline — both
     * are "how I like to look at this table", so they share one stored payload
     * and one opt-in. Stale column names (columns that no longer exist or are no
     * longer toggleable) are dropped so a renamed/removed column can never hide
     * the wrong thing.
     */
    protected function loadViewPreferences(Table $table): void
    {
        $key = $table->getRememberColumnsKey();

        if ($key === null) {
            return;
        }

        $preferences = $this->resolvePreferenceDriver($table)->load($key, $this->preferenceUser());

        $storedExpandAll = $preferences['rows']['expandAll'] ?? null;
        if (is_bool($storedExpandAll) && $table->hasSubRows()) {
            $this->tableState->set('rows.expandAll', $storedExpandAll);
        }

        // Nothing saved yet → keep the configured defaults.
        if (! array_key_exists('columns', $preferences) || ! is_array($preferences['columns'])) {
            return;
        }

        $storedHidden = $preferences['columns']['hidden'] ?? [];
        if (! is_array($storedHidden)) {
            return;
        }

        $toggleable = [];
        foreach ($table->getColumns() as $column) {
            if ($column->isToggleable() && $column->canView()) {
                $toggleable[] = $column->getName();
            }
        }

        $this->tableState->set(
            'columns.hidden',
            array_values(array_intersect($storedHidden, $toggleable)),
        );

        $this->tableState->set('columns.widths', ColumnLayout::widths($preferences['columns']['widths'] ?? [], $table));
        $this->tableState->set('columns.pinned', ColumnLayout::pins($preferences['columns']['pinned'] ?? [], $table));
    }

    /**
     * Persist the current view layout for the current user, when enabled.
     */
    protected function persistViewPreferences(): void
    {
        $table = $this->getTable();
        $key = $table->getRememberColumnsKey();

        if ($key === null) {
            return;
        }

        $this->resolvePreferenceDriver($table)->save($key, $this->preferenceUser(), [
            'columns' => [
                'hidden' => array_values($this->tableState->get('columns.hidden', [])),
                'widths' => $this->tableColumnWidths(),
                'pinned' => $this->userPinnedColumns(),
            ],
            'rows' => [
                'expandAll' => $this->tableState->get('rows.expandAll'),
            ],
        ]);
    }

    /**
     * Resolve the preference driver for this table (per-table override > global
     * config), picking the guest driver when no user is authenticated.
     */
    protected function resolvePreferenceDriver(Table $table): PreferenceDriver
    {
        return TablePreferenceManager::resolve(
            $table->getPreferenceDriver(),
            $this->preferenceUser() !== null,
        );
    }

    /**
     * The user whose preferences we read/write (null for a guest).
     */
    protected function preferenceUser(): ?Authenticatable
    {
        return Auth::user();
    }

    // ==========================================
    // Halt Modal System (Dynamic Confirmation)
    // ==========================================

    /**
     * Get halt modal configuration for view.
     */
    #[ServerOnly]
    public function getHaltModalData(): array
    {
        return $this->tableState->get('modal.halt.config', []);
    }

    /**
     * Whether a halted action is waiting on the user.
     *
     * The seam the shared bridge restores the halt form through — one owner for
     * "is a halt open", one for "get its form back".
     */
    #[ServerOnly]
    public function isHaltModalVisible(): bool
    {
        return (bool) $this->tableState->get('modal.halt.show');
    }

    /**
     * Submit halt modal (confirm and re-execute action), returning a file the
     * re-executed action produced so Livewire sends it.
     *
     * @return Response|null
     */
    public function submitHaltModal(array $formData = [])
    {
        $haltActionName = $this->tableState->get('modal.halt.actionName');
        if (! $haltActionName) {
            $this->closeHaltModal();

            return null;
        }

        $haltConfig = $this->tableState->get('modal.halt.config', []);

        // Capture context before closing
        $actionName = $haltActionName;
        $recordKey = $this->tableState->get('modal.halt.recordKey');

        // The halt form's fields bind to the halt bag, so that bag is its live
        // state; $formData is the escape hatch for a caller submitting from code.
        // The old branch here validated $formData alone — and the view submits
        // with no arguments, so it was never anything but empty: a halt could
        // declare rules and a required field and neither was ever checked.
        $haltData = array_merge($this->tableState->get('modal.halt.formData', []), $formData);

        // Throws before anything is executed or closed, leaving the modal open
        // with its messages on the fields.
        $this->validateHaltModalForm(
            $haltData,
            $haltConfig['formValidation'] ?? [],
            $haltConfig['formValidationMessages'] ?? [],
            $haltConfig['formValidationAttributes'] ?? [],
        );

        // Then let the halt form's fields shape what they collected — the same
        // transform a save or an action modal applies, so a halted action is
        // handed the value it would have been handed anywhere else. Read before
        // closeHaltModal(), which drops the form instance and its parked copy.
        $data = $this->dehydrateHaltModalFormData($haltData, $this->haltModalRecord($recordKey));

        $actionType = $this->tableState->get('modal.halt.actionType') ?? 'row';
        $haltContext = $this->tableState->get('modal.halt.context', []);
        $redirectAfterConfirm = $haltContext['redirectAfterConfirm'] ?? null;

        $this->closeHaltModal();

        // Re-execute via correct method based on action type. Wrapped so the
        // halt's own skipBeforeOnConfirm() decides whether the action's before()
        // hooks run on this pass — the default skips them, because a halt raised
        // in a before hook would otherwise raise itself again.
        $download = $this->withHaltConfirmContext($haltContext, fn (): ?Response => match ($actionType) {
            'bulk' => $this->executeBulkActionWithData($actionName, $data, confirmed: true),
            'header' => $this->executeHeaderActionWithData($actionName, $data, confirmed: true),
            default => $recordKey !== null
                ? $this->executeTableActionWithData($recordKey, $actionName, $data, confirmed: true)
                : null,
        });

        // Redirect after successful confirm
        if ($redirectAfterConfirm) {
            $this->redirect($redirectAfterConfirm);
        }

        return $download;
    }

    /**
     * The record a row halt is about, for the fields shaping its data.
     *
     * Resolved only when there is a form to shape anything with: a header or
     * bulk halt has no record, and neither does a confirm that carries no form —
     * asking the data source for one would be a query bought for nothing.
     */
    protected function haltModalRecord(mixed $recordKey): ?Model
    {
        if ($recordKey === null || $this->getHaltModalFormInstance() === null) {
            return null;
        }

        $record = $this->resolveRowActionRecord((string) $recordKey);

        return $record instanceof Model ? $record : null;
    }

    /**
     * Close halt modal.
     */
    public function closeHaltModal(): void
    {
        $this->tableState->set('modal.halt.show', false);
        $this->tableState->set('modal.halt.actionName', null);
        $this->tableState->set('modal.halt.recordKey', null);
        $this->tableState->set('modal.halt.config', []);
        $this->tableState->set('modal.halt.formData', []);
        $this->haltModalFormInstance = null;
        $this->forgetHaltForm();
        $this->tableState->set('modal.halt.actionType', null);
        $this->tableState->set('modal.halt.context', []);

        // Invalidate table cache so next render fetches fresh data
        $this->invalidateTable();
    }

    /**
     * Open header action modal
     */
    /**
     * @param  array<string, mixed>  $arguments  Exposed to callbacks as `$arguments`.
     */
    public function openHeaderActionModal(string $actionName, array $arguments = []): void
    {
        $action = $this->findHeaderAction($actionName);

        if (! $action || ! $action->hasModal()) {
            // No modal, execute directly
            $this->executeHeaderAction($actionName);

            return;
        }

        // A disabled, hidden or unauthorized action opens nothing: its form
        // would only end in a refusal.
        if ($action->isDisabled() || ! $action->canExecute()) {
            return;
        }

        // Stack a new live frame on top instead of replacing the current modal
        // (refused only at the runaway safety depth cap).
        if (! $this->canMountAnotherActionFrame()) {
            return;
        }

        $this->pushActionFrame([
            'name' => $actionName,
            'recordKey' => null,
            'isBulk' => false,
            'isHeaderAction' => true,
            'currentStep' => 0,
            'arguments' => $arguments,
            'data' => $action->getFormDefaults(),
        ]);

        $this->actionModalConfigCache = $action->getModalConfig();
        $this->actionModalFormInstance = $this->buildModalActionFormInstance($action, null);
    }

    /**
     * Execute header action
     *
     * `$confirmed` is not honoured here: this is what a button calls, and the
     * confirmed pass skips the action's before() hooks — where a halt, and
     * often a guard, lives. Only {@see submitHaltModal()} starts that pass,
     * after the halt's own form validated; code that must run it directly
     * calls the `*WithData()` method with `confirmed: true`. The parameter
     * stays for the signature.
     *
     * Returns what the action returned for the browser — a file to download —
     * because Livewire sends one only from the method the browser called.
     *
     * @return Response|null
     */
    public function executeHeaderAction(string $actionName, bool $confirmed = false)
    {
        return $this->executeHeaderActionWithData($actionName, []);
    }

    // ==========================================
    // Inline Editing
    // ==========================================

    /**
     * Update a single cell in the table.
     *
     * Supports optimistic locking via $recordVersion parameter.
     *
     * @param  mixed  $recordKey  The primary key of the record
     * @param  string  $columnName  The name of the column
     * @param  mixed  $value  The new value
     * @param  string|null  $recordVersion  The updated_at timestamp when the client loaded the value (optimistic lock)
     * @param  mixed  $drawnAt  The position the row is drawn at on the page, which a row-partial answer is drawn at too
     * @return array{success: bool, message?: string, errors?: array, conflict?: bool, currentValue?: mixed, currentVersion?: string, version?: string}
     */
    public function updateTableCell(mixed $recordKey, string $columnName, mixed $value, ?string $recordVersion = null, mixed $drawnAt = null): array
    {
        // A write that reached the server finishes here, whatever the browser
        // does next: closing the tab mid-request must not leave half of an edit
        // the user saw as sent. See core editable/leave-guard.js for the half
        // that never left the browser.
        ignore_user_abort(true);

        $result = $this->writeTableCell($recordKey, $columnName, $value, $recordVersion, $drawnAt);

        // A refused write changed nothing — a guard, a rule, a permission, a
        // record gone, a failed transaction — so nothing on the page is stale
        // and the cell rolls itself back from this answer. Rendering anyway cost
        // the whole data region the cell aimed at. A conflict is the exception:
        // the record moved under the user, so the rest of its row is stale too.
        if (! $result['success'] && ! ($result['conflict'] ?? false)) {
            $this->skipTableRender();
        }

        return $result;
    }

    /**
     * The write behind {@see updateTableCell()}; the public method decides what
     * the answer renders.
     *
     * @return array{success: bool, message?: string, errors?: array, conflict?: bool, currentValue?: mixed, currentVersion?: string, version?: string}
     */
    private function writeTableCell(mixed $recordKey, string $columnName, mixed $value, ?string $recordVersion, mixed $drawnAt = null): array
    {
        // Render unless the table opted out: everything derived from this value
        // — summaries, rollups, a badge two columns over — is stale the instant
        // the write lands. The cell's own optimistic state survives the morph on
        // its own (see skipTableRenderAfterWrite).
        $this->skipTableRenderAfterWrite();

        $table = $this->getTable();
        $column = $this->findColumn($columnName);

        if (! $column) {
            return ['success' => false, 'message' => __('wire-table::messages.column_not_found')];
        }

        $pipeline = app(CellEditPipeline::class);

        // ── Column-level refusals (before any transform — read-only) ──
        if ($failure = $pipeline->guard($column)) {
            return $failure->toArray();
        }

        // A refusal that depends on the record — the table's update rule, the
        // column's inline ability, a cell hidden for that record — is
        // answered before the value is touched as well; the commit asks again
        // under the lock.
        if ($pipeline->guardsRecordBeforeWrite($column, $table)) {
            $record = $table->findRecord($recordKey);

            if (! $record) {
                return ['success' => false, 'message' => __('wire-table::messages.record_not_found')];
            }

            if ($failure = $pipeline->guardRecord($column, $record, $table)) {
                return $failure->toArray();
            }
        }

        // ── Format & validate (before transaction — no DB writes) ──
        // Hold on to the state the client sent. The record-aware pass inside the
        // transaction dehydrates from this, never from the output below.
        $state = $value;
        $value = $pipeline->dehydrate($column, $state);

        if ($failure = $pipeline->validateWithoutRecord($column, $columnName, $value)) {
            return $failure->toArray();
        }

        // Dispatch CellUpdating event
        event(new CellUpdating(static::class, $columnName, $recordKey, $value));

        // ── Atomic update with optimistic locking ───────────────
        try {
            $outcome = DB::transaction(function () use ($table, $pipeline, $column, $columnName, $recordKey, $state, $recordVersion): CellEditOutcome {
                // Lock the row — found as the table lists it (see EditableRecords).
                $record = app(EditableRecords::class)->lock($table, [(string) $recordKey])[(string) $recordKey] ?? null;

                if (! $record) {
                    return CellEditOutcome::rejected(__('wire-table::messages.record_not_found'));
                }

                return $pipeline->commit($column, $columnName, $record, $state, $recordVersion, $table);
            });

            // ── Post-transaction callbacks (outside lock) ──
            $pipeline->settle($outcome, $column, static::class, $columnName, $recordKey);

            if ($outcome->success) {
                $this->announceTableWrite();
                $this->queueRowPartial($recordKey, $columnName, $drawnAt);
            }

            // The conflict is always shown inline on the cell; a table can opt in
            // to *also* raise a (more prominent) notification for it.
            if ($outcome->conflict && $table->shouldNotifyEditConflicts()) {
                $this->sendNotification(Notification::warning(
                    $outcome->message ?? __('wire-table::messages.record_conflict')
                ));
            }

            return $outcome->toArray();

        } catch (Exception $e) {
            // Reported, not repeated: the exception's own words are the
            // database's (a table, a column, a constraint), and they are for
            // the log, not for the browser.
            report($e);

            return ['success' => false, 'message' => __('wire-table::messages.save_failed')];
        }
    }

    /**
     * Answer a successful write with the row it changed, if the table asked.
     *
     * Opt-in through {@see Table::rowPartials()}. Without it this is a no-op and
     * the write renders whatever it rendered before.
     *
     * Two things have to happen together. The row goes into the partial queue
     * ({@see InteractsWithPartials}), and the island render is declined: an
     * editable cell targets the `data-region` island, and letting both answer
     * would render the region AND the row — the region would win the morph and
     * the row would be wasted work.
     *
     * A record the write took off the page — out of the filter, or past the
     * page's end under the sort — queues nothing and declines nothing, so the
     * request renders the region as it would without row partials, and the row
     * leaves. Anything else that moved (a group, the expander column) takes the
     * same way out.
     *
     * The row is drawn at `$drawnAt`, the position the browser shows it at,
     * when the browser said so: the answer is morphed into the row's anchor
     * where it stands, and a write that moved the record under the sort but
     * kept it on the page would otherwise be drawn at its new position — the
     * stripe of another row, and the grid's tab stop and ARIA row index of
     * another place. Only the drawing takes it; which record, and whether it is
     * still on the page, is the query's answer.
     */
    protected function queueRowPartial(mixed $recordKey, ?string $columnName = null, mixed $drawnAt = null): void
    {
        $table = $this->getTable();

        if (! $table->usesRowPartials() || ! method_exists($this, 'renderPartial')) {
            return;
        }

        // Editing the column a table groups BY moves the record to another group:
        // the page's shape changes, and no set of regions can describe that.
        if ($columnName !== null && $table->getGroupColumn() === $columnName) {
            return;
        }

        // The page as it stands after THIS write. A request carrying several
        // saves reaches here once per save, and the page read for the first one
        // still holds the values every later row had before its own write — the
        // second row went back with its old value and the cell showed it.
        $this->cachedRecords = null;
        $this->forgetResultSetStats();
        $records = $this->getTableRecords();
        $key = $table->getPrimaryKey();

        // Likewise when this row may be the one that decides whether the page
        // draws an expander column at all (rowPartialsKeepExpanderColumn()).
        if (! $this->rowPartialsKeepExpanderColumn($records, [$recordKey])) {
            return;
        }

        foreach ($records as $index => $record) {
            if ((string) $record->{$key} !== (string) $recordKey) {
                continue;
            }

            $renderer = RowRenderer::for($table, $this, $this->tableRenderPlan());
            // A position is only how the row is drawn, so a value that is not
            // one falls back to the query's rather than refusing the write.
            $position = filter_var($drawnAt, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0]]);
            $position = $position === false ? (int) $index : $position;
            $queued = false;

            // A response that carried only the cards has no row to morph into.
            if ($table->getClientLayout() !== 'cards') {
                $this->renderPartial(
                    'row-'.$recordKey,
                    fn (): string => $renderer->render($record, $position),
                );
                $queued = true;
            }

            // The one row is rendered here rather than through TablePartials
            // because its position is known already; everything the write moves
            // *around* it goes through the same owner as the poll path.
            $satellites = TablePartials::for($table, $this, $this->tableRenderPlan())
                ->satellites([$recordKey => $record]);

            foreach ($satellites as $name => $html) {
                $this->renderPartial($name, $html);
                $queued = true;
            }

            // The partials are the answer, so the island the cell aimed at is
            // not. Declined rather than skipped: whether the component renders
            // is PartialRenderHook's call, and a second call in the same request
            // that queued nothing still gets its island (IslandRenderSkip).
            if ($queued) {
                IslandRenderSkip::decline($this, 'data-region');
            }

            return;
        }
    }

    /**
     * Validate a cell value without saving.
     *
     * @param  mixed  $recordKey  The primary key of the record
     * @param  string  $columnName  The name of the column
     * @param  mixed  $value  The value to validate
     * @return array{valid: bool, errors?: array}
     */
    public function validateTableCell(mixed $recordKey, string $columnName, mixed $value): array
    {
        $this->skipTableRender();

        $table = $this->getTable();
        $column = $this->findColumn($columnName);

        if (! $column) {
            return ['valid' => false, 'errors' => [__('wire-table::messages.column_not_found')]];
        }

        $pipeline = app(CellEditPipeline::class);

        // The same refusals the write makes, before anything else: a live check
        // on a cell the write would refuse runs a column's rules and its
        // beforeSave() for nobody, and tells a prober what they say.
        if ($failure = $pipeline->guard($column)) {
            return ['valid' => false, 'errors' => [$failure->message]];
        }

        $record = $table->findRecord($recordKey);

        if (! $record) {
            return ['valid' => false, 'errors' => [__('wire-table::messages.record_not_found')]];
        }

        if ($failure = $pipeline->guardRecord($column, $record, $table)) {
            return ['valid' => false, 'errors' => [$failure->message]];
        }

        // Dehydration and the rules live with the commit path, so this check and
        // the save it predicts cannot drift apart.
        return $pipeline->validateAgainstRecord($column, $columnName, $value, $record);
    }

    // ==========================================
    // Debug & SQL Inspection
    // ==========================================

    /**
     * Get raw SQL and bindings for the table query.
     *
     * @return array{sql: string, bindings: array}
     */
    #[ServerOnly]
    public function getTableRawSql(): array
    {
        $query = $this->buildTableQuery();

        return [
            'sql' => $query->toSql(),
            'bindings' => $query->getBindings(),
        ];
    }

    /**
     * Get the final SQL query with all filters, search, and sorting applied.
     *
     * @return string The complete SQL query
     */
    #[ServerOnly]
    public function getTableSql(): string
    {
        return static::builderToSql($this->buildTableQuery());
    }

    /**
     * Dump the complete table query and continue.
     */
    #[ServerOnly]
    public function dumpTableQuery(): void
    {
        dump([
            'complete_sql' => $this->getTableSql(),
            'raw_sql' => $this->buildTableQuery()->toSql(),
            'bindings' => $this->buildTableQuery()->getBindings(),
            'search' => $this->tableState->get('search'),
            'filters' => $this->tableState->get('filters', []),
            'column_filters' => $this->tableState->get('columnFilters', []),
            'sort_column' => $this->tableState->get('sort.column'),
            'sort_direction' => $this->tableState->get('sort.direction'),
        ]);
    }

    /**
     * Dump the complete table query and stop execution.
     */
    #[ServerOnly]
    public function ddTableQuery(): never
    {
        dd([
            'complete_sql' => $this->getTableSql(),
            'raw_sql' => $this->buildTableQuery()->toSql(),
            'bindings' => $this->buildTableQuery()->getBindings(),
            'search' => $this->tableState->get('search'),
            'filters' => $this->tableState->get('filters', []),
            'column_filters' => $this->tableState->get('columnFilters', []),
            'sort_column' => $this->tableState->get('sort.column'),
            'sort_direction' => $this->tableState->get('sort.direction'),
        ]);
    }

    /**
     * Get all defined table columns with their names.
     */
    #[ServerOnly]
    public function getTableColumnNames(): array
    {
        return $this->getTable()->getColumnNames();
    }

    /**
     * Dump columns info and continue.
     */
    #[ServerOnly]
    public function dumpTableColumns(): void
    {
        $allColumnNames = $this->getTable()->getColumnNames();
        $hiddenNames = $this->tableState->get('columns.hidden', []);

        dump([
            'defined_columns' => $this->getTableColumnsInfo(),
            'visible_columns' => array_values(array_diff($allColumnNames, $hiddenNames)),
            'hidden_columns' => $hiddenNames,
            'database_columns' => $this->getTableDatabaseColumns(),
        ]);
    }

    /**
     * Get all defined table columns with full info.
     */
    #[ServerOnly]
    public function getTableColumnsInfo(): array
    {
        return $this->getTable()->getColumnsInfo();
    }

    /**
     * Get database columns for the model.
     */
    #[ServerOnly]
    public function getTableDatabaseColumns(): array
    {
        return $this->getTable()->getDatabaseColumns();
    }

    /**
     * Dump columns info and stop.
     */
    #[ServerOnly]
    public function ddTableColumns(): never
    {
        $allColumnNames = $this->getTable()->getColumnNames();
        $hiddenNames = $this->tableState->get('columns.hidden', []);

        dd([
            'defined_columns' => $this->getTableColumnsInfo(),
            'visible_columns' => array_values(array_diff($allColumnNames, $hiddenNames)),
            'hidden_columns' => $hiddenNames,
            'database_columns' => $this->getTableDatabaseColumns(),
            'database_columns_info' => $this->getTableDatabaseColumnsInfo(),
        ]);
    }

    /**
     * Get detailed database column info.
     */
    #[ServerOnly]
    public function getTableDatabaseColumnsInfo(): array
    {
        return $this->getTable()->getDatabaseColumnsInfo();
    }

    /**
     * Refresh a specific row in the table.
     * This is called by PollColumn for row-level polling.
     *
     * @param  mixed  $recordKey  The primary key of the record to refresh
     */
    public function refreshRow(mixed $recordKey): void
    {
        // Invalidate cached records so next render fetches fresh data.
        // cachedQuery is intentionally kept — the query plan doesn't change,
        // only the row data; re-running the planner would be wasted work.
        $this->cachedRecords = null;
        $this->forgetResultSetStats();
    }

    // ==========================================
    // Export
    // ==========================================

    /**
     * Export the current table data — the browser's endpoint.
     *
     * Uses the current filtered/sorted query and visible columns. The answer is
     * a file, never the table again, so nothing is rendered for a direct call.
     * Past `wire-table.export.max_rows` the export is queued (or, for a host a
     * worker cannot rebuild, refused) with a message. With the `exports` route
     * placed the browser is sent to a one-use link the file streams from;
     * without it the file comes back inside this answer.
     */
    public function exportTable(string $format = 'csv'): ?StreamedResponse
    {
        // A browser endpoint: the format is whatever the request says, so an
        // unknown one is a bad request rather than a ValueError, and a known one
        // still has to be one this user may export in.
        $resolved = ExportFormat::tryFrom($format);

        abort_if($resolved === null, 400);
        abort_unless($this->allowsTableExport($resolved), 403);

        // Not while an action's modal is open: ExportAction submits through it,
        // and the modal closing is what that render draws.
        if ($this->actionFrameCount() === 0) {
            $this->skipTableRender();
        }

        if ($this->exportExceedsDownloadLimit($resolved)) {
            return null;
        }

        $downloads = app(ExportDownloads::class);

        if ($downloads->routed()) {
            $this->redirect($downloads->issue($this, $resolved, $this->tableState->all()), navigate: false);

            return null;
        }

        return $this->streamTableExport($resolved->value);
    }

    /**
     * The download itself, checked again — what the streamed route answers with.
     */
    #[ServerOnly]
    public function streamTableExport(string $format): StreamedResponse
    {
        $resolved = ExportFormat::tryFrom($format);

        abort_if($resolved === null, 400);
        abort_unless($this->allowsTableExport($resolved), 403);

        [$export, $query, $columns] = $this->buildTableExport($resolved);

        return $export->download($query, $columns);
    }

    /**
     * Whether the user may export this table in this format.
     *
     * A table that declares an {@see ExportAction} answers through it: shown,
     * authorized, enabled, and offering the format. One that declares none
     * refuses, unless it opted in with {@see Table::exportable()} — a public
     * endpoint every table answered was an export of anything a user could
     * browse, at any size, from the browser console.
     */
    #[ServerOnly]
    public function allowsTableExport(ExportFormat $format): bool
    {
        $action = $this->firstTableHeaderAction(ExportAction::class);

        if ($action === null) {
            return $this->getTable()->isExportable();
        }

        return $action->canExecute() && ! $action->isDisabled() && in_array($format, $action->getFormats(), true);
    }

    /**
     * Stop a download larger than one request should write, and say what
     * happens instead: queued when a worker can rebuild this host, refused with
     * the count and the limit when it cannot.
     */
    protected function exportExceedsDownloadLimit(ExportFormat $format): bool
    {
        $max = config('wire-table.export.max_rows', 10000);

        if ($max === null) {
            return false;
        }

        $max = max(1, (int) $max);
        $count = $this->getMatchingRecordsCount();

        if ($count <= $max) {
            return false;
        }

        $replace = ['count' => (string) $count, 'max' => (string) $max];

        if (! QueuedTableHost::canBeRebuilt(static::class)) {
            $this->sendNotification(Notification::error(Trans::get('wire-table::messages.export_too_large', $replace)));

            return true;
        }

        $this->dispatchTableExport($format, null, 'exports');

        $this->sendNotification(Notification::info(Trans::get('wire-table::messages.export_queued_large', $replace)));

        return true;
    }

    /**
     * The first header action of a kind — how the export and import seams find
     * the action that configures and guards them.
     *
     * @template T of object
     *
     * @param  class-string<T>  $class
     * @return T|null
     */
    protected function firstTableHeaderAction(string $class): ?object
    {
        foreach ($this->getTable()->getHeaderActions() as $action) {
            if ($action instanceof $class) {
                return $action;
            }
        }

        return null;
    }

    /**
     * The export this table would produce: its config, its filtered query and
     * its visible columns.
     *
     * Public and separate because a queued export needs exactly this and cannot
     * get it from a response. {@see RunExportJob}
     * rebuilds the host and calls it, so a download and a queued file are the
     * same export delivered two ways rather than two exports that happen to
     * agree today.
     *
     * @return array{0: TableExport, 1: Builder<Model>, 2: array<int, Column>}
     */
    #[ServerOnly]
    public function buildTableExport(ExportFormat $format): array
    {
        $table = $this->getTable();

        $export = ($this->firstTableHeaderAction(ExportAction::class)?->getExportConfig() ?? TableExport::make())->format($format);

        // Use current filtered query
        $query = $this->getFilteredTableQuery();

        // Use visible columns
        $columns = array_values(array_filter(
            $export->getColumns() ?? $table->getColumns(),
            fn (Column $col) => $col->canView() && ! in_array($col->getName(), $this->tableState->get('columns.hidden', []), true),
        ));

        // Here, and therefore once for both deliveries. A hook on `exportTable()`
        // would leave `queueTableExport()` uncovered, and the two would produce
        // different files for the same table — which nobody would see until they
        // compared a download against the queued copy.
        //
        // After the visibility filter on purpose: what a callback receives is
        // what the file would contain, not everything the table declares.
        $payload = HookDispatch::typed(Hook::ExportConfiguring, fn () => new ExportConfiguringPayload(
            export: $export,
            query: $query,
            columns: $columns,
            target: HookTarget::for('export', $this, $table->getModelClass()),
        ));

        if ($payload !== null) {
            /** @var Builder<Model> $query */
            $query = $payload->query;

            /** @var array<int, Column> $columns */
            $columns = $payload->columns;
        }

        return [$export, $query, $columns];
    }

    /**
     * Hand the export to a worker instead of streaming it now.
     *
     * For the case a download cannot serve: an export whose query would outlast
     * the request. The file lands on a disk and a notification says where —
     * which needs a notification that survives the request, hence the database
     * driver.
     */
    #[ServerOnly]
    public function queueTableExport(string $format = 'csv', ?string $disk = null, string $directory = 'exports'): void
    {
        $resolved = ExportFormat::tryFrom($format);

        if ($resolved === null || ! $this->allowsTableExport($resolved)) {
            return;
        }

        if (! QueuedTableHost::canBeRebuilt(static::class)) {
            throw ExportException::hostCannotBeRebuilt(static::class);
        }

        $this->dispatchTableExport($resolved, $disk, $directory);

        $this->sendNotification(Notification::info(
            Trans::get('wire-table::messages.export_queued')
        ));
    }

    /**
     * The state travels with it: without that the worker mounts fresh and a
     * user who filtered to twenty rows would receive all ten thousand. The user
     * travels too, for every scope and gate that asks auth().
     */
    protected function dispatchTableExport(ExportFormat $format, ?string $disk, string $directory): void
    {
        RunExportJob::dispatch(static::class, $format->value, $disk, $directory, $this->tableState->all(), QueuedInitiator::current());
    }

    /**
     * Hand an uploaded file to a worker and return immediately.
     *
     * Takes a **disk path**, not the temp upload's real path: the worker may be
     * another machine, and a Livewire temp file will not be there when it looks.
     * Store the upload first — `$file->store('imports')` — and pass what that
     * returns.
     *
     * The import itself is unchanged; see
     * {@see RunImportJob} for why this needed
     * no second copy of anything, unlike the export.
     */
    #[ServerOnly]
    public function queueTableImport(string $path, ?string $disk = null): void
    {
        // The same gate importTable() applies, here as well as on the worker: a
        // refused import should not cost a job, nor arrive as a silent zero.
        $importAction = $this->firstTableHeaderAction(ImportAction::class);

        if ($importAction !== null && ! $importAction->canExecute()) {
            return;
        }

        if (! QueuedTableHost::canBeRebuilt(static::class)) {
            throw ImportException::hostCannotBeRebuilt(static::class);
        }

        RunImportJob::dispatch(static::class, $path, $disk, QueuedInitiator::current());

        $this->sendNotification(Notification::info(
            Trans::get('wire-table::messages.import_queued')
        ));
    }

    /**
     * Import rows from an uploaded file into the table's model.
     *
     * Resolves the {@see ImportAction} config declared in the table's header
     * actions (mirroring exportTable()), runs the import over the given file path
     * (typically an uploaded temp file's real path), invalidates cached records so
     * the new rows render, and returns the per-row {@see ImportResult}.
     */
    #[ServerOnly]
    public function importTable(string $filePath): ImportResult
    {
        $table = $this->getTable();
        $importAction = $this->firstTableHeaderAction(ImportAction::class);

        // Enforce the ImportAction's authorization server-side. importTable is a
        // public Livewire endpoint, so a client can invoke it directly — without
        // this, an ->authorize()/->hidden() guard declared on the action would be
        // bypassed and an arbitrary server-readable path fed to the importer.
        if ($importAction !== null && ! $importAction->canExecute()) {
            return new ImportResult;
        }

        $import = $importAction?->getImportConfig() ?? TableImport::make();

        // The other half of `export.configuring`, and it costs one dispatch
        // rather than a composition point: a queued import re-enters through this
        // very method (`RunImportJob` mounts the host and calls it), so streamed
        // and queued are already one path.
        //
        // After the authorization check above, never before — the path a callback
        // can read is one the action has already agreed to open.
        $payload = HookDispatch::typed(Hook::ImportConfiguring, fn () => new ImportConfiguringPayload(
            import: $import,
            columns: $import->getColumns(),
            path: $filePath,
            target: HookTarget::for('import', $this, $table->getModelClass()),
        ));

        if ($payload !== null) {
            /** @var array<int, ImportColumn> $columns */
            $columns = $payload->columns;

            $import->columns($columns);
        }

        $result = $import->import($filePath);

        // New rows changed the dataset — drop cached records/partitions so the
        // next render reflects the import.
        $this->cachedRecords = null;
        $this->forgetResultSetStats();

        return $result;
    }

    /**
     * Get the filtered (but not paginated) query for the current table state.
     *
     * @return Builder<Model>
     */
    protected function getFilteredTableQuery(): Builder
    {
        $table = $this->getTable();
        $service = app(TableQueryService::class);

        return $this->applyGroupOrdering($service->buildQuery(
            baseQuery: $table->getQuery(),
            table: $table,
            search: $this->tableState->get('search', ''),
            filterValues: $this->tableState->get('filters', []),
            sortColumn: $this->tableState->get('sort.column') ?: $table->getDefaultSort(),
            sortDirection: $this->tableState->get('sort.direction') ?: $table->getDefaultSortDirection(),
            columnFilterValues: $this->tableState->get('columnFilters', []),
        ));
    }
}
