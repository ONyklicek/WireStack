<?php

declare(strict_types=1);

namespace NyonCode\WireTable\Concerns;

use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletingScope;
use Illuminate\Support\Collection;
use Illuminate\Support\LazyCollection;
use NyonCode\WireCore\Actions\BulkAction;
use NyonCode\WireCore\Foundation\Attributes\ServerOnly;
use NyonCode\WireTable\Data\CollectionRow;
use NyonCode\WireTable\Data\OrderedChunks;
use NyonCode\WireTable\Services\AggregateSubqueries;
use NyonCode\WireTable\Services\BulkActionRecords;
use NyonCode\WireTable\Support\InactiveRow;
use NyonCode\WireTable\Support\RowRenderPlan;
use NyonCode\WireTable\Support\TablePartials;
use NyonCode\WireTable\Table;

/**
 * Selecting records for bulk actions.
 *
 * A host concern: these are the endpoints the table's checkboxes call, so they
 * stay on the Livewire component — this splits the section out of the 3,500-line
 * WithTable rather than moving it away from its host.
 *
 * Selection has two shapes, and the difference is what makes "select everything"
 * possible at all:
 *
 *  - **keys** — `selection.records` is the selection, an explicit set deliberately
 *    unaffected by the table's filters and sort.
 *  - **all** — everything the *current filter* matches is selected, and the same
 *    list holds the exclusions instead. Unticking one row out of 128k is one
 *    entry, not 127 999, and no list of keys ever has to reach the browser.
 *
 * Because "all" is defined by the filter, {@see resetSelectionScope()} drops back
 * to keys the moment the filter or search changes — otherwise "everything" would
 * silently come to mean a different set of rows than the one the user saw.
 *
 * The materialised set is memoised per request because a selection-scope summary,
 * a grand total and a bulk modal can each ask for it within one render; the memo
 * is dropped whenever the selection mutates or the table cache is invalidated.
 */
trait CanSelectRecords
{
    /** The bulk action walking the selection while it runs ({@see walkingSelectionAs()}). */
    protected ?BulkAction $selectionWalkedBy = null;

    /** @var Collection|null Memoized selected records — cleared when the selection mutates */
    protected ?Collection $cachedSelectedRecords = null;

    /** Memoized count of the rows the current filter matches ("all" mode). */
    protected ?int $cachedMatchingCount = null;

    /**
     * `selection.records` as it stood before an entangled write, held between
     * Livewire's updating and updated hooks. Null when no such write is pending.
     *
     * @var list<string>|null
     */
    protected ?array $selectionBeforeUpdate = null;

    /**
     * Toggle record selection.
     *
     * In "all" mode the list holds exclusions, so the same toggle reads as
     * "exclude this row" without any branching here.
     */
    public function toggleRecordSelection(string $key): void
    {
        // The inert checkbox an inactive row renders is a client fact; this is
        // the server's half of the same rule. Unticking is always allowed —
        // a row locked *after* it was selected has to be removable.
        if (! $this->isRecordSelected($key) && $this->isSelectionLockedFor($key)) {
            return;
        }

        $selected = $this->tableState->get('selection.records', []);
        $index = array_search($key, $selected, true);

        if ($index !== false) {
            unset($selected[$index]);
            $selected = array_values($selected);
        } else {
            $selected[] = $key;
        }

        $this->tableState->set('selection.records', $selected);
        $this->cachedSelectedRecords = null;
    }

    /**
     * Select every record on the current page, keeping selections made on other
     * pages.
     *
     * The union is the point: this used to overwrite the set, so selecting page
     * one and then page two silently discarded page one. The same rule carries
     * into `all` mode, where the list holds the exclusions: selecting the page
     * re-includes its excluded rows and the mode stays `all` — leaving it would
     * shrink "all 128k matching" to one page on a *select* gesture.
     */
    public function selectAllRecords(): void
    {
        $pageKeys = $this->getSelectablePageRecordKeys();

        if ($this->selectsAllMatching()) {
            $this->tableState->set('selection.records', array_values(array_diff(
                $this->tableState->get('selection.records', []),
                $pageKeys,
            )));
            $this->cachedSelectedRecords = null;

            return;
        }

        $selected = $this->tableState->get('selection.records', []);

        foreach ($pageKeys as $key) {
            if (! in_array($key, $selected, true)) {
                $selected[] = $key;
            }
        }

        $this->tableState->set('selection.records', $selected);
        $this->cachedSelectedRecords = null;
    }

    /**
     * Drop the current page from the selection, leaving other pages alone.
     *
     * In `all` mode "leaving other pages alone" means the page rows become
     * exclusions and the mode stays `all` — everything the filter matches off
     * this page remains selected.
     */
    public function deselectPageRecords(): void
    {
        $pageKeys = $this->getPageRecordKeys();
        $selected = $this->tableState->get('selection.records', []);

        if ($this->selectsAllMatching()) {
            foreach ($pageKeys as $key) {
                if (! in_array($key, $selected, true)) {
                    $selected[] = $key;
                }
            }

            $this->tableState->set('selection.records', $selected);
            $this->cachedSelectedRecords = null;

            return;
        }

        $this->tableState->set('selection.records', array_values(array_diff($selected, $pageKeys)));
        $this->cachedSelectedRecords = null;
    }

    /**
     * Select every record the current filter matches, including rows on pages
     * the user has never opened.
     *
     * Stored as a mode rather than a list: the point of this control is the case
     * where the list would be far too long to hold.
     */
    public function selectAllMatchingRecords(): void
    {
        $this->tableState->set('selection.mode', 'all');
        $this->tableState->set('selection.records', []);
        $this->cachedSelectedRecords = null;
    }

    /**
     * Whether the selection currently means "everything the filter matches".
     */
    #[ServerOnly]
    public function selectsAllMatching(): bool
    {
        return $this->tableState->get('selection.mode') === 'all';
    }

    /**
     * Guard the two-shape invariant behind the entangled client writes.
     *
     * `mode` decides what `selection.records` MEANS — the selection in `keys`,
     * the exclusions in `all` — and nothing else ties the pair together. A
     * mode outside those two shapes is corruption, not a request: it collapses
     * to `keys` and the list is dropped with it, because a list whose meaning
     * cannot be established would invert the selection if kept. The two
     * legitimate shapes pass through untouched — the client writes mode and
     * records as a deliberate pair, and wiping the list on a valid flip would
     * destroy the write it belongs to.
     */
    #[ServerOnly]
    public function normalizeSelectionMode(): void
    {
        if (in_array($this->tableState->get('selection.mode'), ['keys', 'all'], true)) {
            return;
        }

        $this->tableState->set('selection.mode', 'keys');
        $this->tableState->set('selection.records', []);
        $this->cachedSelectedRecords = null;
    }

    /**
     * Narrow an "all matching" selection back to the rows on this page.
     */
    public function selectOnlyPageRecords(): void
    {
        $this->tableState->set('selection.mode', 'keys');
        $this->tableState->set('selection.records', $this->getPageRecordKeys());
        $this->cachedSelectedRecords = null;
    }

    /**
     * Return to an explicit selection when the set "everything" refers to could
     * have changed underneath it.
     *
     * Called from the filter and search paths: a filter change is exactly the
     * moment "all 128 matching" would quietly start meaning different rows — and
     * that is how a bulk delete hits records the user never saw.
     */
    public function resetSelectionScope(): void
    {
        if (! $this->selectsAllMatching()) {
            return;
        }

        $this->tableState->set('selection.mode', 'keys');
        $this->tableState->set('selection.records', []);
        $this->cachedSelectedRecords = null;
        $this->cachedMatchingCount = null;
    }

    /**
     * Check if record is selected.
     */
    #[ServerOnly]
    public function isRecordSelected(string $key): bool
    {
        $listed = in_array($key, $this->tableState->get('selection.records', []), true);

        return $this->selectsAllMatching() ? ! $listed : $listed;
    }

    /**
     * Get selected records count.
     *
     * In "all" mode this is a COUNT over the filtered query minus the exclusions
     * — never a materialised set.
     */
    #[ServerOnly]
    public function getSelectedRecordsCount(): int
    {
        $listed = count($this->tableState->get('selection.records', []));

        if (! $this->selectsAllMatching()) {
            return $listed;
        }

        return max(0, $this->getMatchingRecordsCount() - $listed);
    }

    /**
     * How many rows the current filter matches, memoized per request.
     */
    #[ServerOnly]
    public function getMatchingRecordsCount(): int
    {
        $table = $this->getTable();

        // A custom source counts what it matches itself.
        return $this->cachedMatchingCount ??= $table->hasCustomDataSource()
            ? $table->getDataSource()->count($this->sourcePlan())
            : $this->resultSetStats()->total($this->buildTableQuery());
    }

    /**
     * Check if some (but not all) visible records are selected
     */
    #[ServerOnly]
    public function areSomeVisibleSelected(): bool
    {
        if ($this->getSelectedRecordsCount() === 0) {
            return false;
        }

        return ! $this->areAllVisibleSelected();
    }

    /**
     * Check if all visible records are selected
     */
    #[ServerOnly]
    public function areAllVisibleSelected(): bool
    {
        // The rows a tick could reach, not every row on the page: with a
        // selection-locked inactive row present, the header box would otherwise
        // never complete and "select page" would look broken.
        $pageKeys = $this->getSelectablePageRecordKeys();

        if ($pageKeys === []) {
            return false;
        }

        foreach ($pageKeys as $key) {
            if (! $this->isRecordSelected($key)) {
                return false;
            }
        }

        return true;
    }

    /**
     * Get array of selected record keys.
     *
     * Meaningful in "keys" mode only — in "all" mode the selection is a query, so
     * ask {@see selectedRecordsQuery()} or {@see eachSelectedRecord()} instead of
     * expanding it into keys.
     *
     * @return array<int, string>
     */
    #[ServerOnly]
    public function getSelectedRecordKeys(): array
    {
        return $this->selectsAllMatching()
            ? []
            : $this->tableState->get('selection.records', []);
    }

    /**
     * The record keys rendered on the current page.
     *
     * @return array<int, string>
     */
    #[ServerOnly]
    public function getPageRecordKeys(): array
    {
        $primaryKey = $this->getTable()->getPrimaryKey();
        $keys = [];

        // Iterated rather than collect()ed: collect() on a paginator wraps its
        // array *representation* (data, total, links…), not its records.
        foreach ($this->getTableRecords() as $record) {
            $keys[] = (string) $record->{$primaryKey};
        }

        return $keys;
    }

    /**
     * The page's keys a selection may actually take.
     *
     * Identical to {@see getPageRecordKeys()} unless the table locks the
     * selection on inactive records ({@see InactiveRow::selectable()}).
     * Deselection deliberately keeps the unfiltered list: dropping a row from the
     * selection is never the thing a lock is protecting.
     *
     * @return array<int, string>
     */
    #[ServerOnly]
    public function getSelectablePageRecordKeys(): array
    {
        $table = $this->getTable();

        if (! $table->hasInactiveRecords() || $table->getInactiveRow()->allowsSelection()) {
            return $this->getPageRecordKeys();
        }

        $primaryKey = $table->getPrimaryKey();
        $keys = [];

        foreach ($this->getTableRecords() as $record) {
            if (! $table->isRecordSelectionLocked($record)) {
                $keys[] = (string) $record->{$primaryKey};
            }
        }

        return $keys;
    }

    /**
     * Whether this key names a record the table keeps out of the selection.
     *
     * Resolved from the page first — the only records a click can name — and
     * through the data source otherwise, since a forged key is exactly what this
     * check exists for. Costs nothing on a table that never declared the state.
     */
    protected function isSelectionLockedFor(string $key): bool
    {
        return $this->lockedSelectionKeys([$key]) !== [];
    }

    /**
     * Which of these keys name records the table keeps out of the selection.
     *
     * The page answers for the keys it holds; every other key is looked up in
     * one query through the data source — a forged write can name any number
     * of keys, and a lookup per key was a query per key.
     *
     * @param  array<int, string>  $keys
     * @return array<int, string> the locked keys, in the order given
     */
    protected function lockedSelectionKeys(array $keys): array
    {
        $table = $this->getTable();

        if ($keys === [] || ! $table->hasInactiveRecords() || $table->getInactiveRow()->allowsSelection()) {
            return [];
        }

        $primaryKey = $table->getPrimaryKey();
        $locked = [];
        $wanted = array_fill_keys($keys, true);

        foreach ($this->getTableRecords() as $record) {
            $key = (string) $record->{$primaryKey};

            if (isset($wanted[$key])) {
                $locked[$key] = $table->isRecordSelectionLocked($record);
                unset($wanted[$key]);
            }
        }

        if ($wanted !== []) {
            foreach ($table->getDataSource()->resolveRecords(array_map('strval', array_keys($wanted))) as $found) {
                $record = CollectionRow::from($found->unwrap() ?? $found, $primaryKey);
                $locked[(string) $record->{$primaryKey}] = $table->isRecordSelectionLocked($record);
            }
        }

        return array_values(array_filter($keys, fn (string $key): bool => $locked[$key] ?? false));
    }

    /**
     * Snapshot the selection before the browser writes it through the entangle.
     * Called from `updatingTableState()` for any path under `selection.records`
     * (Livewire may send the whole list or a single index).
     */
    protected function rememberSelectionBeforeUpdate(string $path): void
    {
        if ($this->selectionBeforeUpdate !== null || ! $this->isSelectionRecordsPath($path)) {
            return;
        }

        $this->selectionBeforeUpdate = array_map('strval', array_values($this->tableState->get('selection.records', [])));
    }

    /**
     * The entangled half of the rule {@see toggleRecordSelection()} enforces.
     *
     * The client selection component writes `selection.records` directly —
     * Space, a Shift range, the checkbox sweep and mod+click never call the
     * toggle endpoint — so a record locked by {@see InactiveRow::selectable()}
     * reached the selection that way, and a bulk action with it. Only the keys
     * this write would SELECT are checked: in `keys` mode those are the added
     * keys, in `all` mode (where the list holds exclusions) the removed ones.
     * Deselecting stays allowed, as it does for the toggle.
     */
    protected function refuseLockedSelectionWrite(): void
    {
        $before = $this->selectionBeforeUpdate;
        $this->selectionBeforeUpdate = null;

        if ($before === null) {
            return;
        }

        $after = array_map('strval', array_values($this->tableState->get('selection.records', [])));

        if ($this->selectsAllMatching()) {
            $reselected = array_diff($before, $after);
            $locked = $this->lockedSelectionKeys(array_values($reselected));
            $guarded = $locked === [] ? $after : [...$after, ...$locked];
        } else {
            $added = array_diff($after, $before);
            $locked = $this->lockedSelectionKeys(array_values($added));
            $guarded = array_values(array_diff($after, $locked));
        }

        if ($locked === []) {
            return;
        }

        $this->tableState->set('selection.records', $guarded);
        $this->cachedSelectedRecords = null;
    }

    private function isSelectionRecordsPath(string $path): bool
    {
        return $path === 'selection.records' || str_starts_with($path, 'selection.records.');
    }

    /**
     * Answer a selection write with the table's totals alone.
     *
     * The browser commits a selection only where the server has something to
     * draw from it — the footer's scope toggle and its selection totals
     * ({@see RowRenderPlan::$selectionSyncLive}). Everything else a tick moves —
     * the checkbox, the row tint, the bulk bar and its count — is the selection
     * controller's, drawn in the browser from the entangled state. Yet the commit
     * was a property update, and a property update renders the whole component:
     * every row, to move one footer. On a 500-row page that was 1.7 s on the
     * server, 21 MB and a 2.8 s freeze in the browser, per tick.
     *
     * So the footers are queued as partials, and the write is declared covered
     * for the selection's own paths and no other. A request that also wrote
     * anything else — a search, a filter, a page size — renders in full; so does
     * one carrying a call that queued nothing (a bulk action clicked before the
     * commit went out).
     *
     * Behind {@see Table::rowPartials()}, which is what puts the anchors on the
     * page. A table without totals never commits a tick at all, and the
     * select-all-matching escalation it does commit is left to the full render.
     */
    protected function answerSelectionWithSummaries(string $path): void
    {
        if ($path !== 'selection' && ! str_starts_with($path, 'selection.')) {
            return;
        }

        $table = $this->getTable();

        if (! $table->usesRowPartials() || ! method_exists($this, 'renderPartial')) {
            return;
        }

        // The page is read for the plan; its COUNT can carry the totals.
        $this->willDrawTableTotals();

        $partials = TablePartials::for($table, $this, $this->tableRenderPlan())->summaries();

        if ($partials === []) {
            return;
        }

        foreach ($partials as $name => $html) {
            $this->renderPartial($name, $html);
        }

        $this->coverUpdatesWithPartials('tableState.selection');
    }

    /**
     * Deselect all records
     */
    public function deselectAllRecords(): void
    {
        $this->tableState->set('selection.mode', 'keys');
        $this->tableState->set('selection.records', []);
        $this->cachedSelectedRecords = null;
    }

    /**
     * The selection as a query — the one place that knows how each mode narrows
     * the rows, so callers never branch on the mode themselves.
     *
     * @return Builder<Model>
     */
    #[ServerOnly]
    public function selectedRecordsQuery(): Builder
    {
        $table = $this->getTable();
        $listed = $this->tableState->get('selection.records', []);

        if ($this->selectsAllMatching()) {
            // "Everything the filter matches" — the filtered query, minus the
            // rows the user unticked.
            $query = $this->buildTableQuery();

            if ($listed !== []) {
                // Qualify the key: buildTableQuery() may carry a belongs-to join
                // (sorting/filtering by a relation column), and a joined table
                // commonly has its own `id`, so a bare column would be ambiguous.
                $query->whereNotIn($query->getModel()->qualifyColumn($table->getPrimaryKey()), $listed);
            }

            return $query;
        }

        $query = $table->getQuery()->whereIn($table->getPrimaryKey(), $listed);

        // A ticked trashed row is still a ticked row: the table lists them when
        // it can, so the keys it hands back are looked up among them too.
        if ($table->resolvesTrashedRecords()) {
            $query->withoutGlobalScope(SoftDeletingScope::class);
        }

        // Aggregate columns (e.g. ->sums('items', 'line_total')) need their
        // subqueries replayed, or the computed attribute is absent and a
        // selection-scope summary plucks nothing and renders 0. Filters and sort
        // are intentionally not applied — a keyed selection is an explicit set.
        //
        // No sub-row constraint is passed, which is what this path has always
        // done: with sub-row scoped filters active, a selection-scope rollup
        // therefore counts *all* children while the query-scope one counts only
        // the filtered ones. Preserved deliberately rather than "fixed" in
        // passing — whether selection should follow the sub-row filter is a
        // product question, not a refactor.
        return app(AggregateSubqueries::class)->apply($query, $table->getColumns());
    }

    /**
     * Walk the selection in chunks, without ever holding it all in memory.
     *
     * This is what a bulk action over an "all matching" selection should use:
     * `getSelectedRecords()` on 128k rows is an out-of-memory error, not a
     * feature.
     *
     * @param  callable(Model): mixed  $callback
     */
    #[ServerOnly]
    public function eachSelectedRecord(callable $callback, int $chunk = 500): void
    {
        if ($this->getSelectedRecordsCount() === 0) {
            return;
        }

        // While a bulk action runs, the selection it walks is the one it may act
        // on: a record it is refused is skipped here too, not only left out of
        // the `$records` it was handed.
        $allows = $this->selectionWalkGuard();

        if ($allows !== null) {
            $inner = $callback;
            $callback = function (mixed $record) use ($inner, $allows): void {
                if ($allows($record)) {
                    $inner($record);
                }
            };
        }

        // A custom source's rows are already in memory; there is nothing to chunk.
        if ($this->getTable()->hasCustomDataSource()) {
            $this->selectedSourceRows()->each(fn ($record) => $callback($record));

            return;
        }

        // The selection's keys are listed before the first callback runs, so a
        // callback that writes to the rows (the usual bulk action) cannot move
        // one out from under the walk, and the table's sort is kept.
        app(OrderedChunks::class)->each($this->selectedRecordsQuery(), $chunk, function (Collection $records) use ($callback): void {
            foreach ($records as $record) {
                $callback($record);
            }
        });
    }

    /**
     * The selection frozen into its keys, in the table's order.
     *
     * One query for one column, however large the set: what a queued bulk action
     * carries to its worker and what a streamed one walks. Taken when the action
     * runs — the moment the user confirmed — so a row that joins an "all
     * matching" filter afterwards is not acted on.
     *
     * @return list<int|string>
     */
    #[ServerOnly]
    public function freezeSelectedRecordKeys(): array
    {
        if ($this->getSelectedRecordsCount() === 0) {
            return [];
        }

        $table = $this->getTable();
        $key = $table->getPrimaryKey();

        if ($table->hasCustomDataSource()) {
            return $this->selectedSourceRows()->map(fn ($record) => $record->getAttribute($key))->values()->all();
        }

        return app(OrderedChunks::class)->keys($this->selectedRecordsQuery(), $key);
    }

    /**
     * The selected records for a frozen list of keys, read a chunk at a time.
     *
     * @param  array<int, int|string>  $keys
     * @return LazyCollection<int, Model>
     */
    #[ServerOnly]
    public function lazySelectedRecords(array $keys, int $chunk = 500): LazyCollection
    {
        $table = $this->getTable();

        if ($table->hasCustomDataSource()) {
            return LazyCollection::make(fn () => yield from $this->selectedSourceRows());
        }

        return app(OrderedChunks::class)->lazyByKeys($this->selectedRecordsQuery(), $keys, $chunk, $table->getPrimaryKey());
    }

    /**
     * Get Collection of selected records (fetched from database).
     *
     * Memoized per request — selection-scope summaries, grand totals, and bulk
     * modals may all ask for the set within one render. The memo is cleared
     * whenever the selection mutates or the table cache is invalidated.
     *
     * Capped by {@see Table::bulkMaxRecords()}: an "all
     * matching" selection can be arbitrarily large, and silently materialising it
     * is how a page dies. Over the cap this returns an empty collection —
     * {@see hasTooManySelectedRecords()} is what the callers check to say so out
     * loud instead of acting on a truncated set.
     */
    #[ServerOnly]
    public function getSelectedRecords(): Collection
    {
        if ($this->cachedSelectedRecords === null
            && ($this->getSelectedRecordsCount() === 0 || $this->hasTooManySelectedRecords())) {
            return collect();
        }

        $records = $this->cachedSelectedRecords ?? ($this->cachedSelectedRecords = $this->getTable()->hasCustomDataSource()
            ? $this->selectedSourceRows()
            : $this->selectedRecordsQuery()->get());

        // While a bulk action runs: only the records it may act on. The memo
        // keeps the whole selection, which is what the next question needs.
        $allows = $this->selectionWalkGuard();

        return $allows === null ? $records : $records->filter($allows)->values();
    }

    /**
     * Run `$run` with `$action` as the bulk action walking the selection, so
     * {@see eachSelectedRecord()} and {@see getSelectedRecords()} hand a callback
     * that walks the selection itself only the records the action may run on
     * ({@see BulkActionRecords}) — the same ones it is handed as `$records`.
     *
     * @template TResult
     *
     * @param  Closure(): TResult  $run
     * @return TResult
     */
    protected function walkingSelectionAs(BulkAction $action, Closure $run): mixed
    {
        $previous = $this->selectionWalkedBy;
        $this->selectionWalkedBy = $action;

        try {
            return $run();
        } finally {
            $this->selectionWalkedBy = $previous;
        }
    }

    /**
     * The per-record check of the bulk action walking the selection now, or
     * null when none is, or when it asks nothing of any one record.
     *
     * @return (Closure(mixed): bool)|null
     */
    private function selectionWalkGuard(): ?Closure
    {
        $action = $this->selectionWalkedBy;

        if ($action === null) {
            return null;
        }

        $table = $this->getTable();
        $guard = app(BulkActionRecords::class);

        if (! $guard->asksPerRecord($table, $action)) {
            return null;
        }

        return fn (mixed $record): bool => $guard->allows($table, $action, $record);
    }

    /**
     * Whether the selection is larger than one request may materialise.
     */
    #[ServerOnly]
    public function hasTooManySelectedRecords(): bool
    {
        $cap = $this->getTable()->getBulkMaxRecords();

        return $cap !== null && $this->getSelectedRecordsCount() > $cap;
    }

    /**
     * The selection, read from a custom data source: every matching row minus
     * the ones unticked, or exactly the ones ticked — the two modes
     * {@see selectedRecordsQuery()} expresses as SQL for a model.
     *
     * @return Collection<int, Model>
     */
    protected function selectedSourceRows(): Collection
    {
        $table = $this->getTable();
        $key = $table->getPrimaryKey();
        $listed = array_map('strval', $this->tableState->get('selection.records', []));

        if ($this->selectsAllMatching()) {
            return $this->allSourceRows()
                ->reject(fn ($record) => in_array((string) $record->getAttribute($key), $listed, true))
                ->values();
        }

        return $table->getDataSource()->resolveRecords($listed)
            ->map(fn ($record) => CollectionRow::from($record, $key))
            ->values();
    }
}
