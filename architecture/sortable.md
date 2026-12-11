# Sortable Package

Owner package: `packages/sortable`

## What It Owns

`wire-sortable` extends `wire-table` with:

- row reorderability
- optional column reorderability
- plugin registration
- table macros
- persistence for reordered column state

It is not standalone. It depends on `wire-table`.

## First Files To Read

- `packages/sortable/src/WireSortableServiceProvider.php`
- `packages/sortable/src/SortablePlugin.php`
- `packages/sortable/src/SortableTable.php`
- `packages/sortable/src/Concerns/WithSortable.php`
- `packages/sortable/src/Models/ReorderableColumnOrder.php`

Also read:

- `architecture/table.md`
- `architecture/integrations.md`

## Provider Responsibilities

`WireSortableServiceProvider` does two important things:

1. Registers `SortablePlugin` into core `PluginManager`
2. Adds `Table::macro()` methods such as:
   - `reorderable()`
   - `alwaysReorderable()`
   - `paginatedWhileReordering()`
   - `columnReorderable()`

If sorting features are missing entirely, start with provider boot/registration before debugging table behavior.

## Main Areas

### `SortablePlugin.php`

Plugin-level integration with the shared plugin system. Two hooks:

- `table.composing` puts the columns into the order the user saved
  (`WithSortable::applyReorderableColumnOrder()`), on **every** build of the
  table. The order used to be applied by the wrapper view alone, and the data
  region is an island that renders on its own after a sort, a page change or a
  cell save — so the body went back to the declared order on the first click.
  `tests/Feature/ReorderColumnIntegrityTest.php`.
- `table.querying` forces the order-column sort in reorder mode. Whether a table
  is being reordered, and by what, is `Support\ReorderSort::column()` — the one
  answer both this hook and `interceptTableRecords()` ask.

### `WithSortable.php`

Trait-level sortable behavior.

Two methods there decide together what reorder mode is allowed to be, and neither
reads right without the other:

- `interceptTableRecords()` takes over the fetch in row-reorder mode. It drops
  pagination and the user's column sort — the sequence on screen is the sequence
  a drop writes back, so it can only be the order column's — but it goes through
  `WithTable::buildTableQuery()`, so **search and filters stay applied**. They
  used to be dropped too, which left `alwaysReorderable()` tables rendering a
  search box that could never do anything, since those never leave reorder mode.
  The fetch is bounded by `wire-sortable.reorder_limit` (1000 by default, 0 for
  all): a drop only exchanges the slots of the rows it moved, so the first N rows
  are as safe to drag as the whole table.
- `reorderRows()` is why that is safe. The client reports each row's new position
  as `1..n`, and writing those positions renumbers the visible subset over the
  top of every row it cannot see — a filtered drag, or any drag under
  `paginatedWhileReordering()`, would move rows on other pages. Instead
  `Actions\ReorderRows` collects the order values the dragged rows already
  hold, sorts them ascending, and redistributes them in the new visual order.
  Rows outside the drag keep their slots; gaps in the column survive.
  **Unless the values are not slots** — a null, a value repeated inside the
  slice, or one a row outside it also holds. Then the whole scoped set is
  renumbered `1..n` in display order (order column, then key) with the dragged
  rows put into the positions they held. Never the slice's own `1..n`: for a
  slice mid-table that stamped the top positions over rows that are not at the
  top (`tests/Feature/ReorderSlotIntegrityTest.php`). The slots are read inside
  the write transaction under `lockForUpdate()`, the payload is validated before
  any hook runs (a non-array item or a non-scalar key refuses the whole drop),
  and the write is one `CASE` update (`Support\OrderWriter`).

The lookup runs through `$table->getQuery()`, which is also what keeps a
client-supplied key outside the scoped set out of the write (see
`tests/Feature/ReorderScopeTest.php`). Behaviour is asserted by
`tests/Feature/ReorderSearchTest.php`.

**That redistribution is also what makes the payload small.** Because the dragged
rows only ever exchange slots among *themselves*, the algorithm is correct for
any contiguous subset — so the client sends the rows between the first and last
position that changed, not the whole tbody. It used to send everything, and the
write cost one UPDATE per row on the page however far anything moved (it is one
statement now, whatever the payload); measured,
the query count rose 1:1 with the row count, and `alwaysReorderable()` drops
pagination, so "the page" can be the entire table. `onStart` records the key
order, `onEnd` diffs it, and `reorderPayload()` slices. `order` stays the row's
absolute 1-based position, because `canReorder()` / `beforeReorder()` /
`afterReorder()` are handed the payload even though the write ignores it. A
before/after list that cannot be compared — a morph that added or removed a row
mid-drag — falls back to the whole tbody, which is always correct and only
expensive. `tests/Feature/ReorderWriteCostTest.php` pins both the slope and the
fact that a range payload lands byte-identical order values.

**Reorder mode is an intercepted record fetch, and that has to stay a whole page
of records.** `WithTable::getTableRecords()` lets a plugin trait replace the
fetch, which is how reorder mode returns its unpaginated set — and it used to
return before `eagerLoadSubRows()` ran, so a sub-row table in reorder mode fell
back to one query per parent: the N+1 the eager load exists to remove, on the one
mode with the most parents on the page. Anything else that intercepts the fetch
inherits the same obligation. `tests/Feature/ReorderSubRowLoadTest.php` asserts
the slope is flat.

### `SortableTable.php`

Focused sortable support surface for table consumers.

### `Models/ReorderableColumnOrder.php`

Persistence for saved column order preferences.

### `resources/views/`

Sortable UI fragments and scripts.

### `resources/js/sortable.js` — the drag controller and its morph guards

One Alpine component wraps the whole table whenever `reorderable()` **or**
`columnReorderable()` is on, and it registers two global Livewire morph hooks.
They are the highest-blast-radius code in the package: a morph hook that says
"skip" decides whether a Livewire response is applied at all, for the entire
table, whatever the render was about.

Two rules when touching them:

1. **`skip()` takes the whole subtree of `el` with it, and `contains()` is
   inclusive.** A guard evaluated at the wrapper therefore skips the table. Any
   condition must name the exact node it protects (`el === cell`), never "the
   focused element is somewhere below this one".
2. **"An input inside the table" is not the same as "a cell being edited".** The
   search box, the filter inputs and the per-page select are inputs inside the
   table, and each of them exists to *cause* the morph. The cell being edited is
   identified by `[data-record-key][data-column-name]` — the same pair
   `wireTableLive.busy()` reads, and a cross-package contract asserted by
   `packages/sortable/tests/Feature/MorphGuardTest.php`.

3. **The hooks are installed once per document, not once per controller.**
   `Livewire.hook()` has no off switch, so registering from `init()` stacks a
   fresh pair on every re-init — a second reorderable table, a `wire:navigate`,
   a table in a lazily loaded modal. Live controllers live in a module-level
   `Map` keyed by their wrapper element, added in `init()` and removed in
   `destroy()`. Keyed by the element deliberately: Alpine calls `destroy()` with
   a merge proxy of the scope, **not** the instance `init()` saw, so
   `delete(this)` silently deletes nothing — and an element key also lets a
   replacement take over the entry rather than join it. Same shape as
   `packages/table/resources/js/record-actions.js` and
   `packages/core/resources/js/fill/controller.js`.

The drag guard is the one case that legitimately skips everything: mid-drag the
DOM holds rows the server render knows nothing about.

`morph.updated` fires once per patched element, so the re-init it schedules is
coalesced (`scheduleSetup()`) — one `setup()` per morph, not one per node. And
`setup()` keeps the row Sortable when the morph kept the `<tbody>` (it is bound
to the `<tbody>`, not the rows): it only puts back the handles the morph took.
Rebuilding it, handles and all, on every morph is what it used to do.

**What a row is.** A record row is a direct `tr[data-row-key]` of the table's own
`<tbody>` (`recordBody()` / `recordRows()`), and its key is `data-row-key`. The
body also holds sub-row panels (`tr[wire:key="sub-rows-5"]`), group headers,
subtotals and the empty state, and a sub-row panel holds a whole nested
`<table>`; the controller used to take every `tr` below the body for a row and
every `tr[wire:key]` for a key — a handle in every nested row, and `sub-rows-5`
sent to the server as a record. Non-record body rows get an empty spacer cell, so
the columns stay aligned under the extra header cell, and Sortable's `draggable`
is `>tr[data-row-key]`. `workbench/scripts/verify-sortable-subrows.mjs` drives it,
together with the keyboard move (ArrowUp/ArrowDown on a focused handle sends the
same payload a drop does), `pausePolling()` (matched by prefix — `[wire:poll]`
never matched `wire:poll.10s`) and the resize grip, which the column Sortable
`filter`s out so a pointerdown on it resizes instead of dragging.

**Still client-side, and why.** The handle cell is created in the browser, so a
morph that touches a row has to reconcile one cell more than the server sent. A
server-rendered handle would remove that, but the row is compiled by wire-table's
`RowRenderer`, which has no seam for a leading cell contributed by another
package; adding one is a table-side change, not this package's.

**Livewire's morph is not the only thing that patches the rows.** A row partial
is morphed by `packages/core/resources/js/support/partials.js`, which drives
`Alpine.morph()` itself and reaches neither hook. The drag handle `<td>` is
created in the browser and prepended to every `<tr>`, so a partial replaced a
three-cell row with the server's two-cell one and left that row undraggable —
silently, and only for rows somebody had edited. wire-core announces
`wire:partials-applied` on `document` after each batch, and `onPartialsApplied()`
repairs what this package owns.

Three things about that handler are load-bearing:

- **It is an announcement, not a hook, and deliberately.** `window.Livewire.trigger`
  is public, so firing `morph.updating` from the partial path was available — and
  is wrong: `onMorphUpdating` `skip()`s the cell being typed in, which is right
  when the whole table re-renders around it and exactly backwards for a partial,
  whose purpose is to carry that cell's saved value back. A listener may repair
  what it owns; it may not veto a targeted write.
- **It repairs, it does not re-init.** No `destroyRowSortable()`, no width lock —
  `addRowDragHandles()` skips rows that still have a handle, and SortableJS is
  bound to the `<tbody>` rather than the rows, so a replaced row needs its handle
  back and nothing else. That is why it may run while a cell is focused, where
  `onMorphUpdated`'s `editingCell()` early-return exists to avoid a full
  `setup()`.
- **Its two repairs have separate guards.** Handles exist only in row-reorder
  mode; column order is the client's whenever headers are draggable, including on
  a `columnReorderable()`-only table with no row reordering at all. One shared
  guard skips exactly the case the column repair is for.

`packages/sortable/tests/Feature/SortablePartialsTest.php` pins both halves of the
contract in the shipped bundles, and
`workbench/scripts/verify-sortable-partials.mjs` is the only thing that can see a
handle go missing.

The bundle is committed: any change here needs `npm run build:sortable-assets`,
which `SortableAssetTest` and `MorphGuardTest` will fail without.

### Trees — `Tree/`, `Concerns/WithTree.php`, `resources/js/tree.js`

A tree is a surface beside the board, not a table mode: `Tree` declares, `WithTree`
hosts, and the view is `tree/tree.blade.php`. It is not a table mode because the
row is compiled by wire-table's `RowRenderer`, which has no seam for per-row
indentation or a leading cell from another package (the same reason the flat drag
handle is client-side). What it shares with the rest of the package is the
machinery: the SortableJS bundle (`wireSortableTree` registers beside
`wireSortable`), `OrderWriter::writeSiblings()` (extracted from the board, which
now delegates to it), `RowLock`, the grip icon and the handle CSS.

- **Shape.** `Tree\Support\TreeStructure` is the one reading of "who is whose
  parent": built from one `pluck(parent, key)`, keys compared as strings, a parent
  outside the scope or a loop already in the column drawn at the root
  (`rootUnreachable()`), heights memoised. The view rows (`Support\TreeRows`), the
  keyboard steps (`TreeStep::target()`) and the move checks all ask it.
- **Moves.** `Actions\MoveTreeNode` reads the whole scoped tree under
  `RowLock::forUpdate()` inside one transaction, then refuses: outside the scope,
  stale (`$seenParent` no longer the parent), cycle (`contains()`), depth
  (`depthOf(parent) + 1 + heightOf(node) >= maxDepth`). Locking every row is
  deliberate — A-under-B and B-under-A are each valid alone and a loop together.
  A no-op returns false and writes nothing. The write is `Contracts\MovesTreeNodes`:
  `Stores\AdjacencyList` renumbers the joined and the left sibling lists `1..n`
  and `save()`s the node; a nested set implements the contract instead.
- **Host.** `WithTree` validates browser keys like `reorderPayloadKeys()` does,
  reads `reorderable()` again on every move, asks `canMoveTreeNode()`, catches
  `TreeMoveException` into `$treeStatus` (the `role="status"` line) and opens the
  parent a node was moved into. Open/closed is `$treeToggled` (XOR against
  `expandedDepth()`), so a closed node's children are never rendered.
- **Browser.** One flat `<ul role="tree">`, so one Sortable moves a node across
  levels and a morph matches every node by `wire:key`. The sideways offset is the
  level (`project()`), clamped between the row below and one under the row above,
  and by `maxDepth - height`; `dropTarget()` turns the level into a parent and a
  position. A dragged node's open children are hidden on start and put back after
  it on drop; a drop past the loop's closing morph marker is repaired
  (`keepWithinMorphMarkers()`, Livewire's own wire:sort repair). Shift+arrows send
  only a step. The controller keeps its own page-wide morph hooks (skip mid-drag;
  after a render re-bind the list, restore the roving tab stop and the focus).
  `workbench/scripts/verify-sortable-tree.mjs` drives all of it on
  `/previews/menu-tree`; `tests/Feature/TreeTest.php` the server half.

## Typical Changes

- sortable feature wiring:
  `WireSortableServiceProvider.php`
- plugin behavior:
  `SortablePlugin.php`
- table runtime interaction:
  `WithSortable.php` plus relevant table files
- persisted order bugs:
  `ReorderableColumnOrder.php`
- drag-and-drop UI:
  sortable views/scripts plus table views if the integration point changed

## Tests To Run

Start with:

- `composer test:sortable`

Usually also run:

- `composer test:table`

Add integration tests if plugin boot or state flow changed:

- `vendor/bin/pest --configuration phpunit.xml --testsuite "Integration"`

Anything touching `sortable.js` or the morph/partial seams needs the browser, which
is the only place a drag or a lost handle is visible:

- `npm run build:sortable-assets && npm run verify:drivers -- sortable`

Anything in `resources/js/sortable.js` is browser-only and Pest cannot see it —
rebuild the bundle and run the drivers:

- `npm run build:sortable-assets`
- `npm run verify:drivers -- sortable-morph` — the morph guards
- `npm run verify:drivers -- column-reorder` — the header drag and the body mirror
- `npm run verify:drivers -- sortable-everything` — a real drop over a narrowed
  list: what `onEnd` reads out of the DOM, and what the slot redistribution in
  `reorderRows()` does with it. The only check that a drag on page two, or over
  two search matches, leaves the rows it cannot see alone. It **writes to the
  workbench database** and restores the seeded order on the way out — the other
  sortable fixtures read the same six tasks.

Useful authored docs:

- `docs/sortable/overview.md`
- `docs/sortable/installation.md`
- `docs/sortable/advanced.md`
- `docs/sortable/api-reference.md`
