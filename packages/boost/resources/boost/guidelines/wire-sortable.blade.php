## wire-sortable

Adds drag & drop reordering to wire-table via a plugin and `Table` macros. Publish the config and the
`reorderable_column_orders` migration with `php artisan wire-sortable:install`.

### Row reordering

    public function table(Table $table): Table
    {
        return $table
            ->query(Task::query())
            ->reorderable('sort_order')      // enable drag handle, persist to this column
            ->columns([
                TextColumn::make('title'),
            ]);
    }

- `->reorderable($column = null, $condition = true)` enables reordering; `->alwaysReorderable()` keeps it on.
- `->paginatedWhileReordering()` allows reordering across pages.
- `->columnReorderable()` enables column (header) reordering.
- The order column defaults to `wire-sortable.order_column` (`sort_order`).
- The drag handle markup is owned by `Table::getDragHandleHtml()` (a Blade partial), not hand-built JS.
  It is focusable: `ArrowUp`/`ArrowDown` on a focused handle moves the row and saves like a drag. Only the
  table's own record rows (`tr[data-row-key]` directly under its `<tbody>`) get handles — never a sub-row panel.
- **Reorder mode is unpaginated, not unbounded**: it loads at most `wire-sortable.reorder_limit` rows (1000 by
  default; `0`/`null` for all) in order-column order. A drop only swaps the slots of the rows it moved, so the
  rest are untouched; search and filters still reach rows past the cap.
- `reorderRows()` refuses a malformed payload whole (anything but `{value, order}` items with a non-empty
  string or int `value`) before `beforeReorder()` runs; a duplicated key counts once; a key outside the table's
  `query()` is never written. When the dragged rows hold unusable slots (null, shared, or shared with a row
  outside the slice) the whole scoped set is renumbered `1..n` in display order — never the slice's own `1..n`.
- Column reordering keeps a hidden column's position and stores the full order; the saved order applies on
  every build of the table (islands included).
- The toolbar toggle carries the `reorder-toggle` hook and `aria-pressed`; style it with
  `[data-wire="reorder-toggle"]`, not a published view.

These are `Table` macros registered by the sortable service provider, so they are only available when
wire-sortable is installed.

### JavaScript assets

`wireSortable` ships as a package bundle (`dist/wire-sortable.js`) with **SortableJS compiled in**,
declared as a toolkit asset entry with the `wire-sortable.asset` route behind it — so reordering
needs no npm install, no `vendor:publish` and no CDN request, and works offline and under a strict CSP.
`resources/views/partials/scripts.blade.php` is now only a thin `@@assets` wrapper (script tag + the
`.wire-sortable-*` drag CSS); the Alpine component is not in the Blade any more.

`config('wire-sortable.sortablejs_cdn')` **defaults to `null`** and can no longer affect reordering:
when set, its tag is still emitted, but the controller closes over the bundled import and never reads
`window.Sortable`. Migration note for a consuming app: if the app's *own* JavaScript relied on that CDN
script leaving a global behind, it must now set the key or bundle SortableJS itself.

As with every wireStack package, put `@@wireStackScripts` in the layout `<head>` so the bundle is in the
initial document; the view's own `@@include` remains a fallback.

### Boards (kanban)

- **`Board` declares, `WithBoard` hosts.** `Board::make()->model(Task::class)->groupBy('status')->lanes(TaskStatus::class)->cardTitle('title')->orderColumn('position')`; lanes are `Lane`s, `value => label`, or a backed enum (its core `HasLabel`/`HasColor` label and colour the lanes). A board page is a wire-panels `Page` that composes `WithBoard` with `protected static string $view = 'wire-sortable::board.content'` — neither package depends on the other, so never add a `BoardPage` class to either.
- **The drag is Livewire's `wire:sort`** (one group across the lanes, the lane as group id) — no script of this package. A drop calls `moveBoardCard($key, $position, $lane)`: unknown lane or a record outside the board's `query()` is ignored, `canMoveBoardCard(Model, string)` may refuse, then `MoveBoardCard` writes the lane and renumbers the lane in one transaction (only when `orderColumn()` is set). Override `boardCardMoved()` to react — never write the lane column yourself from the view. The moved card is `save()`d (its events fire); its siblings are renumbered in **one `CASE` statement** under a row lock — unless the model has `saving`/`saved`/`updating`/`updated` listeners, in which case each sibling is saved as a model so observers still hear about it.
