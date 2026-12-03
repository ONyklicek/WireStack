<?php

declare(strict_types=1);

namespace NyonCode\WireSortable\Concerns;

use Illuminate\Contracts\Pagination\CursorPaginator;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Contracts\Pagination\Paginator;
use Illuminate\Support\Collection;
use NyonCode\WireSortable\Actions\ReorderRows;
use NyonCode\WireSortable\Models\ReorderableColumnOrder;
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
                'activeClass' => $this->isReordering
                    ? 'bg-primary-100 text-primary-600 dark:bg-primary-900/30 dark:text-primary-400'
                    : 'text-gray-500 hover:text-gray-600 hover:bg-gray-100 dark:text-gray-500 dark:hover:text-gray-300 dark:hover:bg-gray-700',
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

        if (
            $this->isReordering
            && $table->isReorderable()
            && ! $table->isPaginatedWhileReordering()
        ) {
            // WithTable owns search, filters and the query cache; fall back to the
            // bare table query for a host that composes this trait on its own.
            $query = method_exists($this, 'buildTableQuery')
                ? $this->buildTableQuery()
                : $table->getQuery();

            // reorder() rather than orderBy(): the sort the user picked from a
            // header, and any grouping order, have to give way to the drag order.
            return $query->reorder($table->getOrderColumn(), 'asc')->get();
        }

        return null;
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
     * @param  array<int, string>  $columnOrder  Column names in new order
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

        $definedNames = array_map(fn ($c) => $c->getName(), $table->getColumns());

        $filtered = array_values(array_filter(
            $columnOrder,
            fn (string $name) => in_array($name, $definedNames, true)
        ));

        if (empty($filtered)) {
            return;
        }

        $this->reorderableColumnOrder = $filtered;

        ReorderableColumnOrder::saveOrder($userId, $modelType, $tableIdentifier, $filtered);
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
    }

    /**
     * Get columns in user-defined order.
     *
     * @return array<int, Column>
     */
    public function getReorderableColumns(): array
    {
        $table = $this->getTable();
        $columns = $table->getColumns();

        if (empty($this->reorderableColumnOrder)) {
            return $columns;
        }

        $indexed = [];
        foreach ($columns as $column) {
            $indexed[$column->getName()] = $column;
        }

        $ordered = [];

        foreach ($this->reorderableColumnOrder as $name) {
            if (isset($indexed[$name])) {
                $ordered[] = $indexed[$name];
                unset($indexed[$name]);
            }
        }

        foreach ($indexed as $column) {
            $ordered[] = $column;
        }

        return $ordered;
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
