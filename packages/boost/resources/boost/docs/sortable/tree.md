---
title: Tree
order: 47
summary: Records under parents — a menu or a page tree, nodes dragged up, down, in and out, with the order among siblings kept and every move checked on the server.
---

# Tree

A tree shows records under their parents — the items of a menu, the pages of a
site — and lets a user rearrange them: drag a node up or down among its
siblings, drag it sideways to put it inside the node above or take it out of its
parent, or do the same from the keyboard. Like a [board](board.md), it is a
surface declared once and rendered by the component that hosts it.

```php
use NyonCode\WireSortable\Tree\Tree;
```

## How It Works

**The declaration and the host are separate.** `Tree` says which records are the
nodes, which column holds a node's parent, which column holds its place among its
siblings, and what a node shows. `WithTree`, composed into any Livewire component,
renders it and answers a move. A tree page is a
[`Page`](../panels/pages.md#a-page-of-your-own) that composes `WithTree`.

**The data is an adjacency list by default.** Every record carries its parent's
key (`parent_id`, null for a root) and a position among its siblings (the order
column). The order is per sibling list, numbered `1..n`. A nested set
(`_lft`/`_rgt`, as kalnoy/nestedset keeps it) plugs in through one contract — see
[Nested Sets](#nested-sets).

**One query reads the tree; only open nodes are drawn.** Depth, height and
whether a node has children are properties of the whole tree, so every record of
the tree's `query()` is read once. What is cut down is the HTML: the children of a
closed node are not rendered at all. Open and closed is the component's state
(`$treeToggled`), so a toggle is a round trip, and a large tree opened to its
first levels with `expandedDepth()` costs those levels' rows, not all of them.

**The list is flat.** Each visible node is one `<li role="treeitem">` carrying
`aria-level`, `aria-posinset` and `aria-setsize`, inside one `<ul role="tree">`.
That is the form of the ARIA tree pattern a screen reader reads levels from, and
it is what lets one drag list move a node across levels.

**A drag ends in a parent and a position.** The browser moves the node vertically
like any sortable list, and reads how far it was dragged sideways: one level per
1.5rem, never deeper than one below the row above it, never shallower than the
row below it, and never so deep that the node's own descendants would pass
`maxDepth()`. The placeholder shows that level while the pointer moves. On the
drop the nearest row one level up is the new parent, and the rows at the same
level between the two are the siblings before it. The node's open children travel
with it.

<!-- preview: tree-dragging -->

**The keyboard follows the ARIA tree pattern.** The tree is one tab stop. ArrowUp
and ArrowDown move the focus, Home and End go to the first and last node,
ArrowRight opens a closed node or enters an open one, ArrowLeft closes an open
node or goes to the parent, and Enter follows the node's link. With Shift the same
arrows move the focused node: up and down among its siblings, right into the
sibling above as its last child, left out of its parent to just after it. A
keyboard move sends only the step; the server works out where it lands from the
whole tree, so the children of a closed node count as much as open ones. The
focus stays on the node through the re-render.

**Every move is checked on the server, inside one transaction.** `WithTree` looks
the node and the new parent up through the tree's own query (a key the tree would
not show is refused), asks `canMoveTreeNode()`, and hands the move to
`MoveTreeNode`, which reads the whole tree under a row lock and refuses:

1. a parent outside the tree's query;
2. a node that no longer has the parent the browser drew it under — another
   user moved it in the meantime, so the move is refused rather than applied to
   a tree the user no longer has in front of them;
3. a parent that lies inside the node — the move would close a loop and detach
   the branch from the root;
4. a depth past `maxDepth()`, counting the deepest descendant the node carries.

A refused move writes nothing: the next render puts the node back where it was,
and the status line under the tree (`role="status"`, read out by a screen reader)
says why. The lock covers every row of the tree rather than the two sibling lists
on purpose — two moves that are each valid alone, A under B and B under A, make a
loop together, and only a lock both wait on keeps the second from deciding on the
tree as it was before the first.

<!-- preview: tree-refused -->

**The write keeps sibling lists contiguous.** The node takes its new parent and
place; the siblings it joins are numbered `1..n` around it, and the siblings it
left close the gap. Gaps and ties written by something else are repaired the
first time that list is touched. Only rows whose number changes are written. The
moved node is `save()`d, so its own model events fire — the place to recompute a
page's URL when its parent changes. Its siblings go out in a single `CASE` update,
unless something listens to the model's `saving`, `saved`, `updating` or `updated`
events; then each sibling is saved as a model, one by one, so the listener keeps
hearing about them. That is the same rule a [board](board.md) follows.

**What a node is moved to opens.** After a move into a closed node, that node is
opened, so the user sees where the item went.

## Basic Usage

```php
use NyonCode\WirePanels\Pages\Page;
use NyonCode\WireSortable\Concerns\WithTree;
use NyonCode\WireSortable\Tree\Tree;

final class MenuTree extends Page
{
    use WithTree;

    protected static string $view = 'wire-sortable::tree.content';   // [tl! focus]

    protected ?string $title = 'Site menu';

    public function tree(Tree $tree): Tree                           // [tl! focus:start]
    {
        return $tree
            ->model(MenuItem::class)
            ->label('Site menu')
            ->orderColumn('position')
            ->maxDepth(3)
            ->nodeTitle('title')
            ->nodeDescription('url');
    }                                                                 // [tl! focus:end]
}
```

<!-- preview: tree-basic -->

The table needs a nullable parent column and an order column:

```php
Schema::create('menu_items', function (Blueprint $table): void {
    $table->id();
    $table->string('title');
    $table->foreignId('parent_id')->nullable()->index();
    $table->unsignedInteger('position')->default(0);
    $table->timestamps();
});
```

## Nodes

```php
->nodeTitle('title')                                      // an attribute, or fn (MenuItem $item) => …
->nodeDescription(fn (MenuItem $item) => $item->url)      // the muted line beside the title
->nodeUrl(fn (MenuItem $item) => route('menu-items.edit', $item))   // the title becomes a wire:navigate link
->label('Main menu')                                      // what a screen reader calls the tree
```

A closed node shows how many children it holds. A tree with no records draws an
empty state instead of an empty list.

## Columns And Scope

```php
->parentColumn('parent_id')     // default 'parent_id'; null in it is a root
->orderColumn('position')       // default config('wire-sortable.order_column'), 'sort_order'
->query(fn (Builder $query) => $query->where('menu_id', $this->menuId))
```

`query()` is the tree's scope for reading **and** for writing: a node outside it
is not drawn, cannot be moved by naming its key, and cannot be a parent. Several
trees in one table — one per menu, one per site — are one `query()` each. A node
whose parent the query narrows away is drawn at the root, and so is a node caught
in a loop that something else wrote into the column, so it can be seen and moved
back into place.

## Depth And Opening

```php
->maxDepth(3)          // levels: 1 is a flat list, null (default) no limit
->expandedDepth(1)     // levels open on first render: null (default) all, 0 only the roots showing
```

<!-- preview: tree-collapsed -->

`maxDepth()` counts levels, roots included: with `maxDepth(3)` a root may have
children and grandchildren. A move is measured with everything the node carries,
so a node with two levels under it can only go where three more levels fit.

## Who May Move What

```php
->reorderable(fn () => auth()->user()->can('reorder', MenuItem::class))
```

<!-- preview: tree-readonly -->

`reorderable()` decides whether the tree can be rearranged at all. It is read on
render — a tree that is not reorderable draws no drag handles and no keyboard
moves — and again on every move, so a browser that sends one anyway is refused.
For a decision per move, override the host's hook:

```php
protected function canMoveTreeNode(Model $record, ?Model $parent): bool
{
    return $parent === null || ! $parent->is_locked;   // nothing goes under a locked page
}

protected function treeNodeMoved(Model $record, ?string $from, ?string $to): void
{
    Notification::make()->title("{$record->title} moved")->send();
}
```

`$parent` is null for a move to the root; `$from` and `$to` are the old and the
new parent's keys.

## Nested Sets

A nested set keeps `_lft`/`_rgt` boundaries beside the parent column, and moving
a node rewrites them across the tree. The checks above stay the tree's; only the
write changes. Implement `MovesTreeNodes` and pass it to `moveUsing()`:

```php
use NyonCode\WireSortable\Contracts\MovesTreeNodes;
use NyonCode\WireSortable\Tree\TreeMove;

final class NestedSetMover implements MovesTreeNodes
{
    public function move(TreeMove $move): void
    {
        $node = $move->record;                                            // [tl! focus:start]
        $model = $node::class;

        if ($move->after() !== null) {
            $node->afterNode($model::query()->findOrFail($move->after()))->save();
        } elseif ($move->parent !== null) {
            $node->prependToNode($move->parent)->save();
        } elseif ($move->before() !== null) {
            $node->beforeNode($model::query()->findOrFail($move->before()))->save();
        } else {
            $node->saveAsRoot();
        }                                                                 // [tl! focus:end]
    }
}
```

```php
->parentColumn('parent_id')
->orderColumn('_lft')            // siblings in _lft order are siblings in order
->moveUsing(NestedSetMover::class)
```

A class name is resolved through the container; an instance is used as it is.
`TreeMove` carries the `tree`, the `record`, the new `parent` (null for the root),
the `position` among the new siblings, `siblings` (the new parent's children in
their final order, the node among them), `previousParent` and `previousSiblings`
(the old list with the node gone, empty when the parent did not change), and
`reparents()`, `parentKey()`, `after()` and `before()`. The mover runs inside the
transaction that holds the tree locked.

## Large Trees

The whole tree's keys and parents are read on every render and every move, so a
tree of a few thousand nodes is fine and a tree of a hundred thousand should be
narrowed with `query()` — per menu, per site, per section. Rendering is what
grows with size, and `expandedDepth()` keeps it to the levels a user opens.

## Extended Example

A page tree for one site, beside other content, with its own guard:

```php
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Livewire\Component;
use NyonCode\WireSortable\Concerns\WithTree;
use NyonCode\WireSortable\Tree\Tree;

final class SitePages extends Component
{
    use WithTree;

    public int $siteId;

    public function tree(Tree $tree): Tree                                         // [tl! focus:start]
    {
        return $tree
            ->model(SitePage::class)
            ->query(fn (Builder $query) => $query->where('site_id', $this->siteId))
            ->label('Pages')
            ->parentColumn('parent_id')
            ->orderColumn('position')
            ->maxDepth(5)
            ->expandedDepth(1)
            ->reorderable(fn () => auth()->user()->can('reorder', SitePage::class))
            ->nodeTitle('title')
            ->nodeDescription(fn (SitePage $page) => $page->path)
            ->nodeUrl(fn (SitePage $page) => route('pages.edit', $page));
    }                                                                               // [tl! focus:end]

    protected function canMoveTreeNode(Model $record, ?Model $parent): bool
    {
        return ! $record->is_home;   // the home page stays at the root
    }

    public function render()
    {
        return view('livewire.site-pages');   // @include('wire-sortable::tree.tree', $this->treeViewData())
    }
}
```

A URL that follows the tree belongs on the model, where the moved node's `save()`
reaches it:

```php
protected static function booted(): void
{
    static::saved(function (SitePage $page): void {
        if ($page->wasChanged('parent_id')) {
            RebuildPagePaths::dispatch($page);
        }
    });
}
```

## Tree API

```php
Tree::make()
->model(string $model)                          // class-string<Model>
->query(?Closure $callback)                     // fn (Builder $query) => $query->… — the scope to read and write
->label(?string $label)                         // aria-label of the tree — default "Tree"
->parentColumn(string $column)                  // [tl! focus:start] default 'parent_id'; null in it is a root
->orderColumn(string $column)                   // [tl! focus:end] position among siblings, 1..n — default config('wire-sortable.order_column')
->maxDepth(?int $levels)                        // levels, roots included — default null (no limit)
->expandedDepth(?int $levels)                   // levels open on first render — default null (all)
->reorderable(bool|Closure $condition = true)   // fn () => bool — read on render and on every move
->nodeTitle(string|Closure $title)              // an attribute or fn (Model $record) => string — default 'id'
->nodeDescription(string|Closure|null $description)
->nodeUrl(?Closure $url)                        // fn (Model $record) => ?string
->moveUsing(MovesTreeNodes|string $mover)       // instance or class-string — default AdjacencyList
->getParentColumn(): string
->getOrderColumn(): string
->getMaxDepth(): ?int
->getExpandedDepth(): ?int
->getLabel(): ?string
->isReorderable(): bool
->getQuery(): Builder
```

`Tree` also answers `structure(): TreeStructure` — the tree's shape (parents,
children in order, depth, height) from one query — and `getMover(): MovesTreeNodes`.

`WithTree`: `tree(Tree $tree): Tree` (declare), `getTree(): Tree`,
`moveTreeNode(mixed $key, mixed $parent, int $position, mixed $seenParent = false): void`
(what a drop calls; `$parent` null or `''` for the root, `$position` from zero,
`$seenParent` the parent the browser drew the node under, `false` to skip that
check), `moveTreeNodeBy(mixed $key, string $step, mixed $seenParent = false): void`
(`'up'|'down'|'indent'|'outdent'`, what Shift+arrows call),
`toggleTreeNode(mixed $key): void`, `canMoveTreeNode(Model, ?Model): bool`,
`treeNodeMoved(Model, ?string, ?string): void`, `treeViewData(): array`, and the
public `$treeToggled` (keys whose open state differs from `expandedDepth()`) and
`$treeStatus` (the status line). Views: `wire-sortable::tree.tree` (given
`treeViewData()`) and `wire-sortable::tree.content` (the same, for a `Page`'s
`$view`). Hook names: `tree`, `tree-node`, `tree-toggle`, `tree-status`.

A refused move is a `TreeMoveException` (`$reason`: `'outside'`, `'stale'`,
`'cycle'`, `'depth'` or `'forbidden'`) thrown by `MoveTreeNode` and turned into
the status line by `WithTree`; call the action yourself and you catch it.

## Related

- [Board](board.md) — records in lanes, the same host pattern
- [Pages](../panels/pages.md#a-page-of-your-own) — the page a tree usually sits on
- [Row Reordering](row-sorting.md) — ordering a flat table's rows by drag
