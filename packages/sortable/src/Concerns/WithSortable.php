<?php

declare(strict_types=1);

namespace NyonCode\WireSortable\Concerns;

use Illuminate\Contracts\Pagination\CursorPaginator;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Contracts\Pagination\Paginator;
use Illuminate\Support\Collection;
use NyonCode\WireCore\Foundation\Attributes\ServerOnly;
use NyonCode\WireCore\Foundation\Colors\ButtonPalette;
use NyonCode\WireSortable\Actions\ReorderRows;
use NyonCode\WireSortable\Models\ReorderableColumnOrder;
use NyonCode\WireSortable\Support\ReorderSort;
use NyonCode\WireTable\Columns\Column;
use NyonCode\WireTable\Table;

/**
 * Livewire trait for reorderable tables.
 *
 * Row reorder: Filament-style toggle mode with drag & drop.
 * Column reorder: per-user column ordering persisted in DB.
 *
 * Just add the trait alongside WithTable:
 *
 *   class TaskTable extends Component {
 *       use WithTable, WithSortable;
 *   }
 */
trait WithSortable
{
    public bool $isReordering = false;

    /**
     * Current column order (loaded from DB on mount).
     *
     * @var array<int, string>
     */
    public array $reorderableColumnOrder = [];

    // ==========================================
    // WithTable hooks
    // ==========================================

    protected function getTableView(): string
    {
        $table = $this->getTable();

        if ($table->isReorderable() || $table->isColumnReorderable()) {
            return 'wire-sortable::tables.index';
        }

        return 'wire-table::tables.index';
    }

    /**
     * Provide toolbar widget for the reorder toggle icon.
     *
     * @return array<int, string>
     */
    public function getTableToolbarWidgets(): array
    {
        $table = $this->getTable();

        if (! $table->isReorderable() || $table->isAlwaysReorderable()) {
            return [];
        }

        $title = $this->isReordering
            ? __('wire-sortable::messages.done_reordering')
            : __('wire-sortable::messages.reorder');

        return [
            view('wire-sortable::partials.reorder-toggle', [
                'title' => $title,
                // The shared button vocabulary: a pressed toggle is a soft
                // primary pill, an idle one a plain icon button.
                'activeClass' => $this->isReordering
                    ? ButtonPalette::soft('primary')
                    : ButtonPalette::iconButton('gray'),
                'pressed' => $this->isReordering,
                // Reordering is finished by the same control that started it, so
                // the toggle says which of the two it is about to do.
                'icon' => $this->isReordering ? 'outline:check' : 'outline:bars-3',
            ])->render(),
        ];
    }

    // ==========================================
    // Lifecycle
    // ==========================================

    public function mountWithSortable(): void
    {
        $table = $this->getTable();

        if ($table->isAlwaysReorderable()) {
            $this->isReordering = true;
        }

        if (! $table->isColumnReorderable()) {
            return;
        }

        $userId = $this->getReorderableUserId();
        $modelType = $this->getReorderableModelType();
        $tableIdentifier = $this->getReorderableTableIdentifier();

        if ($userId === null || $modelType === null) {
            return;
        }

        $saved = ReorderableColumnOrder::getOrder($userId, $modelType, $tableIdentifier);

        if (is_array($saved) && ! empty($saved)) {
            $this->reorderableColumnOrder = $saved;

            // The table may already have been built by an earlier mount hook,
            // before there was an order to build it in.
            $this->forgetComposedTable();
        }
    }

    // ==========================================
    // WithTable hook: interceptTableRecords
    // ==========================================

    /**
     * Intercept record fetching in reorder mode.
     *
     * Called by WithTable via method_exists. Reorder mode drops pagination and
     * the user's sort — a drag needs the list whole and in its canonical order —
     * but it keeps search and filters applied. A narrowed list is safe to drag
     * because the reorder write ({@see ReorderRows}) redistributes the slots the dragged rows
     * already own rather than renumbering the table from 1; and a table left
     * permanently in reorder mode by `alwaysReorderable()` would otherwise
     * render a search box that can never do anything.
     */
    protected function interceptTableRecords(): LengthAwarePaginator|Paginator|CursorPaginator|Collection|null
    {
        $table = $this->getTable();
        $column = ReorderSort::column($table, $this);

        if ($column === null || $table->isPaginatedWhileReordering()) {
            return null;
        }

        // WithTable owns search, filters and the query cache; fall back to the
        // bare table query for a host that composes this trait on its own.
        $query = method_exists($this, 'buildTableQuery')
            ? $this->buildTableQuery()
            : $table->getQuery();

        // reorder() rather than orderBy(): the sort the user picked from a
        // header, and any grouping order, have to give way to the drag order.
        $query->reorder($column, 'asc');

        // Unpaginated is not unbounded. A drop only ever exchanges the slots of
        // the rows it moved, so the first N rows are as safe to drag as all of
        // them — and a search or a filter still reaches the rest.
        $limit = (int) config('wire-sortable.reorder_limit', 1000);

        if ($limit > 0) {
            $query->limit($limit);
        }

        return $query->get();
    }

    // ==========================================
    // Row Reorder
    // ==========================================

    /**
     * Toggle row reorder mode on/off.
     */
    public function toggleReordering(): void
    {
        $table = $this->getTable();

        if (! $table->isReorderable()) {
            return;
        }

        $this->isReordering = ! $this->isReordering;
        $this->cachedRecords = null;
    }

    /**
     * Handle row drag & drop. Updates order column in DB.
     *
     * The payload comes from the browser, so it is checked before anything reads
     * it: a list of `{value, order}` items whose value is a non-empty string or an
     * integer. Anything else is refused whole — no hook runs and nothing is
     * written — rather than half-applied or left to throw. The write itself is
     * {@see ReorderRows}, scoped through the table's base query.
     *
     * @param  array<int, array{value: string|int, order: int}>  $items
     */
    public function reorderRows(array $items): void
    {
        $table = $this->getTable();

        if (! $table->isReorderable() || ! $this->isReordering) {
            return;
        }

        $keys = $this->reorderPayloadKeys($items);

        if ($keys === null) {
            return;
        }

        // Authorization seam (defense-in-depth on top of the base-query scope below):
        // override canReorder() to enforce a policy/Gate check on the reorder action.
        if (! $this->canReorder($items)) {
            return;
        }

        $this->beforeReorder($items);

        // Scope every write through the table's base query so a developer
        // `->query(Task::where('team_id', $tid))` / modifyQueryCallback applies:
        // a client-supplied primary key outside the visible/scoped set matches
        // NOTHING and is never written.
        app(ReorderRows::class)->execute(
            $table->getQuery(),
            $table->getOrderColumn(),
            $table->getPrimaryKey(),
            $keys,
        );

        $this->afterReorder($items);

        $this->cachedRecords = null;
    }

    /**
     * The dragged keys in their new order, each once — or null for a payload
     * that is not a list of `{value, order}` items with a scalar key.
     *
     * @param  array<mixed>  $items
     * @return array<int, int|string>|null
     */
    private function reorderPayloadKeys(array $items): ?array
    {
        $keys = [];

        foreach ($items as $item) {
            if (! is_array($item)) {
                return null;
            }

            $value = $item['value'] ?? null;

            if (! is_int($value) && (! is_string($value) || $value === '')) {
                return null;
            }

            // First occurrence wins: a key sent twice is one row, and keeping
            // both would hand it two slots and leave another row without one.
            $keys[(string) $value] ??= $value;
        }

        return array_values($keys);
    }

    /**
     * Authorization hook for a reorder write. The table's base query already scopes
     * WHICH rows can be touched; override this to gate WHETHER the current user may
     * reorder at all (e.g. `return Gate::allows('reorder', $this->getTable()->getModel())`).
     * Defaults to allow.
     *
     * @param  array<int, array{value: string|int, order: int}>  $items
     */
    protected function canReorder(array $items): bool
    {
        return true;
    }

    /**
     * Hook: before row reorder DB update.
     *
     * @param  array<int, array{value: string|int, order: int}>  $items
     */
    protected function beforeReorder(array $items): void {}

    /**
     * Hook: after row reorder DB update.
     *
     * @param  array<int, array{value: string|int, order: int}>  $items
     */
    protected function afterReorder(array $items): void {}

    // ==========================================
    // Column Reorder
    // ==========================================

    /**
     * Handle column drag & drop. Saves to DB per user + model.
     *
     * The browser reports the header — the visible columns only. A column that
     * is toggled off is not in it, and it keeps the place it had: the named
     * columns are put back into the positions they held between them, the way a
     * row drop redistributes its slots, and the full list is what is stored.
     *
     * @param  array<int, mixed>  $columnOrder  Column names in new order
     */
    public function reorderColumns(array $columnOrder): void
    {
        $table = $this->getTable();

        if (! $table->isColumnReorderable()) {
            return;
        }

        $userId = $this->getReorderableUserId();
        $modelType = $this->getReorderableModelType();
        $tableIdentifier = $this->getReorderableTableIdentifier();

        if ($userId === null || $modelType === null) {
            return;
        }

        $current = array_map(fn (Column $column) => $column->getName(), $this->getReorderableColumns());

        $named = [];

        foreach ($columnOrder as $name) {
            if (is_string($name) && in_array($name, $current, true)) {
                $named[$name] = $name;
            }
        }

        if ($named === []) {
            return;
        }

        $queue = array_values($named);
        $merged = [];

        foreach ($current as $name) {
            $merged[] = isset($named[$name]) ? array_shift($queue) : $name;
        }

        $this->reorderableColumnOrder = $merged;

        ReorderableColumnOrder::saveOrder($userId, $modelType, $tableIdentifier, $merged);

        $this->forgetComposedTable();
    }

    /**
     * Reset column order to default.
     */
    public function resetColumnOrder(): void
    {
        $this->reorderableColumnOrder = [];

        $userId = $this->getReorderableUserId();
        $modelType = $this->getReorderableModelType();
        $tableIdentifier = $this->getReorderableTableIdentifier();

        if ($userId !== null && $modelType !== null) {
            ReorderableColumnOrder::deleteOrder($userId, $modelType, $tableIdentifier);
        }

        $this->forgetComposedTable();
    }

    /**
     * Get columns in user-defined order.
     *
     * @return array<int, Column>
     */
    public function getReorderableColumns(): array
    {
        return $this->applyReorderableColumnOrder($this->getTable()->getColumns());
    }

    /**
     * The given columns in the order this user saved: the named ones first, in
     * that order, then any the order does not name, as they came.
     *
     * The one place the saved order is applied. `SortablePlugin` calls it from
     * `table.composing`, so every build of the table — the wrapper's, and the
     * data region's when it renders as an island on its own — has the columns
     * in the user's order before anything reads them.
     *
     * The stored list is a public property, so an entry that is not a name is
     * skipped rather than trusted.
     *
     * @template TColumn of Column
     *
     * @param  array<int, TColumn>  $columns
     * @return array<int, TColumn>
     */
    #[ServerOnly]
    public function applyReorderableColumnOrder(array $columns): array
    {
        if ($this->reorderableColumnOrder === []) {
            return $columns;
        }

        $indexed = [];

        foreach ($columns as $column) {
            $indexed[$column->getName()] = $column;
        }

        $ordered = [];

        foreach ($this->reorderableColumnOrder as $name) {
            if (is_string($name) && isset($indexed[$name])) {
                $ordered[] = $indexed[$name];
                unset($indexed[$name]);
            }
        }

        return [...$ordered, ...array_values($indexed)];
    }

    /**
     * Drop the table built for this request, so the next read composes it again
     * in the order just stored. A host without WithTable builds its table
     * on every call and has nothing to drop.
     */
    private function forgetComposedTable(): void
    {
        if (property_exists($this, 'tableInstance')) {
            $this->tableInstance = null;
        }
    }

    // ==========================================
    // Helpers
    // ==========================================

    /**
     * Check if table is currently in row reorder mode.
     */
    public function isTableReordering(): bool
    {
        return $this->isReordering;
    }

    /**
     * Get the user ID for column order persistence.
     * Override this to customize (e.g. for multi-guard auth).
     */
    protected function getReorderableUserId(): int|string|null
    {
        return auth()->id();
    }

    /**
     * Get the table identifier for column order persistence.
     * Uses the Livewire component class name to distinguish
     * multiple tables over the same model.
     * Override this to customize.
     */
    protected function getReorderableTableIdentifier(): string
    {
        return static::class;
    }

    /**
     * Get the model type key for column order persistence.
     * Uses the table's Eloquent model class.
     */
    protected function getReorderableModelType(): ?string
    {
        $table = $this->getTable();

        try {
            $query = $table->getQuery();

            return get_class($query->getModel());
        } catch (\RuntimeException) {
            return null;
        }
    }

    private function resolveModelClass(Table $table): ?string
    {
        return $this->getReorderableModelType();
    }
}
