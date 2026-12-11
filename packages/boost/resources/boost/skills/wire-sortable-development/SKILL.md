---
name: wire-sortable-development
description: Add drag & drop row and column reordering to wire-table using the wire-sortable plugin and Table macros.
---

# wire-sortable Development

## When to use this skill

Use when a wire-table should support drag & drop reordering of rows or columns.

## Workflow

1. Ensure wire-sortable is installed and `php artisan wire-sortable:install` has published its config and
   the `reorderable_column_orders` migration.
2. Enable reordering with the `Table` macros inside the component's `table()` method.

## Patterns

```php
public function table(Table $table): Table
{
    return $table
        ->query(Task::query())
        ->reorderable('position')
        ->paginatedWhileReordering()
        ->columns([
            TextColumn::make('title'),
        ]);
}
```

## Rules

- The reordering macros (`reorderable`, `alwaysReorderable`, `columnReorderable`,
  `paginatedWhileReordering`) only exist when wire-sortable is installed.
- The order column defaults to `wire-sortable.order_column` (`sort_order`); pass a column name to override.
- The drag handle is rendered from `Table::getDragHandleHtml()` (a Blade partial) — do not hand-build the
  handle markup in JS. It is keyboard-operable (ArrowUp/ArrowDown on the focused handle).
- Reorder mode loads at most `wire-sortable.reorder_limit` rows (default 1000, `0`/`null` = all). Raise it or
  use `paginatedWhileReordering()` for a larger list; never lift the cap by overriding the fetch.
- Authorize in `beforeReorder()`; a malformed drop payload never reaches it, and keys outside the table's
  `query()` scope are never written — scope the query, do not re-check keys by hand.
- Style the toolbar toggle through the `reorder-toggle` hook (`[data-wire="reorder-toggle"][aria-pressed="true"]`).
- A board renumbers a lane's siblings in one statement unless the model is observed; an observer on
  `saved`/`updated` still fires for each sibling.
- **A board (kanban) is `Board` + `WithBoard`**, not a table: `Board::make()->model(Task::class)->groupBy('status')
  ->lanes(TaskStatus::class)->cardTitle('title')->orderColumn('position')`. Host it on a wire-panels `Page`
  (`use WithBoard;` + `protected static string $view = 'wire-sortable::board.content';`) or any Livewire
  component. The drag is Livewire's `wire:sort` — no script to write; guard transitions in
  `canMoveBoardCard()`, react in `boardCardMoved()`.
- **A menu or page tree is `Tree` + `WithTree`**, not a table: `Tree::make()->model(MenuItem::class)
  ->parentColumn('parent_id')->orderColumn('position')->maxDepth(3)->nodeTitle('title')`, hosted like a board
  (`use WithTree;` + `protected static string $view = 'wire-sortable::tree.content';`). Never write the parent
  or order column yourself on a drop: `MoveTreeNode` refuses loops, depth past `maxDepth()`, keys outside the
  tree's `query()` and a stale parent, inside one locked transaction, then keeps both sibling lists `1..n`.
  Guard in `canMoveTreeNode(Model $record, ?Model $parent)` or `->reorderable(fn () => …)`; react in
  `treeNodeMoved()` or a model `saved` listener (the moved node is `save()`d). For kalnoy/nestedset implement
  `MovesTreeNodes` and pass it to `->moveUsing()`; order by `_lft`.
