---
title: Row Reordering
order: 30
summary: Dragging rows into a new order, with a toggle mode and a position column written for you.
---

# Row Reordering

Drag & drop row reordering with a toggle mode and automatic database persistence.

## Basic usage

```php
use Livewire\Component;
use NyonCode\WireTable\Table;
use NyonCode\WireTable\Columns\TextColumn;
use NyonCode\WireTable\Concerns\WithTable;
use NyonCode\WireSortable\Concerns\WithSortable;

class TaskTable extends Component
{
    use WithTable, WithSortable;

    public function table(Table $table): Table
    {
        return $table
            ->model(Task::class)
            ->reorderable()
            ->columns([
                TextColumn::make('name', 'Name'),
                TextColumn::make('status', 'Status'),
            ]);
    }

    public function render()
    {
        return view('livewire.task-table');
    }
}
```

The `WithSortable` trait registers Table macros that add `reorderable()` and other methods to the base `Table` class. You chain them directly on `$table`.

The Blade template uses the computed `$table` property:

```blade
{{-- resources/views/livewire/task-table.blade.php --}}
<div>
    {!! $this->table !!}
</div>
```

## How reorder mode works

1. A **"Reorder" button** appears in the table toolbar
2. User clicks the button to **enter reorder mode**
3. In reorder mode:
   - Drag handles appear on each record row — not on a sub-row panel or the rows of a table nested in it
   - Pagination is disabled, and at most `wire-sortable.reorder_limit` records are loaded (1000 by default)
   - The column sort is bypassed -- rows are ordered by the sort column ascending
   - **Search and filters stay applied**, so the list can still be narrowed
4. User drags rows to their desired position
5. On drag end, the new order is saved to the database
6. User clicks **"Done reordering"** to exit reorder mode
7. The table returns to its normal state with pagination and the column sort restored

The column sort has to give way because the sequence on screen is the sequence a
drop writes back: it can only ever be the order column's. Search and filters do
not, because they change *which* rows can be dragged, not what dragging means --
see [Reordering a narrowed list](#reordering-a-narrowed-list) for why that is
safe.

**Unpaginated is not unbounded.** Reorder mode loads at most
`wire-sortable.reorder_limit` rows, in order-column order — 1000 by default, `0`
or `null` for all of them. A drop only exchanges the slots of the rows it moved,
so dragging the first thousand never disturbs the rest, and a search or a filter
still reaches the rows past the cap.

```php
// config/wire-sortable.php
'reorder_limit' => 1000,
```

**The keyboard moves a row too.** The handle is focusable and labelled; with it
focused, `ArrowUp` and `ArrowDown` move the row (and its sub-row panel) one place
and save the drop exactly as a drag does. Every `wire:poll` on the component —
`wire:poll.10s` included — is paused for the length of a drag, so a tick cannot
redraw the rows under the pointer.

## Custom order column

```php
return $table
    ->model(Task::class)
    ->reorderable('position')
    ->columns([...]);
```

The column name must exist in your database table. Defaults to `sort_order`.

## Always-on reorder mode

If you want drag handles visible at all times without a toggle button:

```php
return $table
    ->model(Task::class)
    ->alwaysReorderable()
    ->columns([...]);
```

With a custom column:

```php
return $table
    ->model(Task::class)
    ->alwaysReorderable('sort_order')    // [tl! focus]
    ->selectable()
    ->defaultSort('sort_order')
    ->columns([
        TextColumn::make('title')->label('Task')->searchable(),
        BadgeColumn::make('status')
            ->label('Status')
            ->colors([
                'todo' => 'gray',
                'in_progress' => 'info',
                'review' => 'warning',
                'blocked' => 'danger',
                'done' => 'success',
            ]),
        BadgeColumn::make('priority')
            ->label('Priority')
            ->colors([
                'high' => 'danger',
                'medium' => 'warning',
                'low' => 'success',
            ]),
    ])
    ->paginated(false);
```

<!-- preview: sortable-detail -->

In this mode the table is always in reorder mode -- no toggle button is rendered and `$isReordering` is set to `true` on mount. There is no way back to a plain table, which is exactly why reorder mode keeps search and filters working: the search box on an always-reorderable table would otherwise never do anything.

## Conditional reordering

Disable reordering based on a condition (e.g., user permissions):

```php
return $table
    ->model(Task::class)
    ->reorderable('sort_order', auth()->user()->can('reorder', Task::class))
    ->columns([...]);
```

When `false` is passed as the second argument, the reorder button does not appear and the `toggleReordering()` method is a no-op.

## Paginated while reordering

By default, pagination is disabled in reorder mode so the user can drag across the full dataset. If you have a large dataset and prefer to keep pagination:

```php
return $table
    ->model(Task::class)
    ->reorderable()
    ->paginatedWhileReordering()
    ->columns([...]);
```

> **Note:** With pagination enabled, users can only reorder within the current page. A drop rearranges that page's rows among themselves and leaves every other page where it was.

## Reordering a narrowed list

A user in reorder mode can still search, filter and -- with
`paginatedWhileReordering()` -- page. So a drag usually happens over a *subset*
of the table, and the rows that subset hides must not move.

They do not, because a drop does not number the rows it was given. It collects
the order values those rows already hold, sorts them ascending, and hands them
back out in the new visual sequence:

```php
// Rows holding sort_order 10, 20, 30. Drag the last one to the top:
//   before   after
//   A  10    C  10
//   B  20    A  20
//   C  30    B  30
```

Three consequences worth knowing:

- **Rows outside the drag never move.** They keep their slots, so a search for
  `audit` can reorder the four matching rows without disturbing the four hundred
  it hid.
- **Gaps are preserved.** An order column of `10, 20, 30` stays `10, 20, 30`. If
  you leave gaps to insert into later, reordering does not close them.
- **Values that are not slots are renumbered, not redistributed.** When a dragged
  row holds `null`, two dragged rows share a value, or a row outside the slice
  holds one of theirs, there is nothing to hand back out. Then the whole scoped
  set is renumbered `1..n` in the order it is shown (order column, then key),
  with the dragged rows placed into the positions they held between them. The
  slice's own `1..n` is never written on its own -- for a slice in the middle of
  the table that stamped the top positions onto rows that are not at the top.

The slots are read inside the write's transaction under a row lock and written
in one `CASE` update, so two drops landing at once cannot hand out the same
values.

## Lifecycle hooks

Override these methods in your component to hook into the reorder process:

```php
protected function beforeReorder(array $items): void
{
    // Authorize, validate, or dispatch pre-reorder logic
    $this->authorize('reorder', Task::class);
}

protected function afterReorder(array $items): void
{
    // Clear cache, dispatch events, log activity
    Cache::forget('tasks.ordered');
    $this->dispatch('tasks-reordered');
}
```

Each `$items` entry is an associative array:

```php
[
    ['value' => '1', 'order' => 1],
    ['value' => '5', 'order' => 2],
    ['value' => '3', 'order' => 3],
]
```

- `value` -- the record's primary key
- `order` -- the new 1-based position

The payload comes from the browser, so it is checked before any hook sees it: a
list of `{value, order}` items whose `value` is a non-empty string or an integer.
Anything else is refused whole -- no hook runs and nothing is written. A key sent
twice counts once, and a key outside the table's query (its `->query()` scope,
`modifyQueryUsing()`) brings no slot with it and is not written.

## Custom primary key

By default, reorder queries use the table's primary key (`id`). If your model uses a different key:

```php
return $table
    ->model(Task::class)
    ->primaryKey('uuid')
    ->reorderable()
    ->columns([...]);
```

## Row Reordering Flow

1. The table toolbar shows a reorder toggle when row reordering is enabled
2. The user enters reorder mode
3. The table displays records ordered by the configured order column
4. The user drags rows into the desired order
5. Wire Sortable receives the new order and updates the order column in one database transaction
6. Your `beforeReorder()` and `afterReorder()` hooks run around the save
7. The table refreshes and exits or stays in reorder mode based on the user's action
