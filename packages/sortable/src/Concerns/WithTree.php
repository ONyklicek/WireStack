<?php

declare(strict_types=1);

namespace NyonCode\WireSortable\Concerns;

use Illuminate\Database\Eloquent\Model;
use NyonCode\WireCore\Foundation\Attributes\ServerOnly;
use NyonCode\WireSortable\Exceptions\TreeMoveException;
use NyonCode\WireSortable\Tree\Actions\MoveTreeNode;
use NyonCode\WireSortable\Tree\Support\TreeRows;
use NyonCode\WireSortable\Tree\Tree;
use NyonCode\WireSortable\Tree\TreeStep;

/**
 * A Livewire component that hosts a tree: it draws the nodes and answers a move.
 *
 *   final class MenuEditor extends Page      // or any Livewire component
 *   {
 *       use WithTree;
 *
 *       protected static string $view = 'wire-sortable::tree.content';
 *
 *       public function tree(Tree $tree): Tree
 *       {
 *           return $tree->model(MenuItem::class)->orderColumn('position')->maxDepth(3);
 *       }
 *   }
 *
 * A drag calls {@see MoveTreeNode()} with the node, its new parent and its
 * position among that parent's children; a keyboard move calls
 * {@see moveTreeNodeBy()} with a step, and the server works out where the step
 * lands. Both look the records up through the tree's own query, ask
 * {@see canMoveTreeNode()}, and hand the move to {@see MoveTreeNode}, which
 * refuses loops, depth past `maxDepth()` and a tree that changed since it was
 * drawn. A refused move writes nothing; the next render puts the node back,
 * and the status line says why.
 *
 * Which nodes are open is the component's state, not the browser's: a closed
 * node's children are not rendered at all, which is what keeps a large tree
 * cheap.
 */
trait WithTree
{
    /** Per request, never in the snapshot. */
    private ?Tree $resolvedTree = null;

    /**
     * Keys whose open/closed state differs from the tree's `expandedDepth()`.
     *
     * @var array<int, string>
     */
    public array $treeToggled = [];

    /** What the last move did, read out by the status line. */
    public string $treeStatus = '';

    /** Declare the tree. */
    abstract public function tree(Tree $tree): Tree;

    #[ServerOnly]
    public function getTree(): Tree
    {
        return $this->resolvedTree ??= $this->tree(Tree::make());
    }

    /**
     * Where a drop lands: the node, its new parent (null or '' for the root),
     * its position among that parent's children from zero, and the parent the
     * browser drew it under — a move over a tree that changed since is refused.
     */
    public function moveTreeNode(mixed $key, mixed $parent, int $position, mixed $seenParent = false): void
    {
        $tree = $this->getTree();
        $key = $this->treeKey($key);
        $parentKey = $parent === null || $parent === '' ? null : $this->treeKey($parent);

        if ($key === null || ($parent !== null && $parent !== '' && $parentKey === null)) {
            return;
        }

        if (! $tree->isReorderable()) {
            $this->treeStatus = $this->treeRefusal(TreeMoveException::notReorderable());

            return;
        }

        $record = $tree->getQuery()->find($key);
        $parentRecord = $parentKey === null ? null : $tree->getQuery()->find($parentKey);

        if (! $record instanceof Model || ($parentKey !== null && ! $parentRecord instanceof Model)) {
            $this->treeStatus = $this->treeRefusal(TreeMoveException::outsideTree($key));

            return;
        }

        if (! $this->canMoveTreeNode($record, $parentRecord)) {
            $this->treeStatus = $this->treeRefusal(TreeMoveException::notReorderable());

            return;
        }

        $from = $record->getAttribute($tree->getParentColumn());
        $seen = $seenParent === false || $seenParent === null || is_scalar($seenParent) ? $seenParent : false;

        try {
            $moved = app(MoveTreeNode::class)->execute($tree, $record, $parentRecord, max(0, $position), $seen);
        } catch (TreeMoveException $exception) {
            $this->treeStatus = $this->treeRefusal($exception);

            return;
        }

        if (! $moved) {
            return;
        }

        $this->openTreeNode($parentKey);

        $this->treeStatus = $parentRecord instanceof Model
            ? (string) __('wire-sortable::messages.tree_moved', ['title' => $tree->titleOf($record), 'parent' => $tree->titleOf($parentRecord)])
            : (string) __('wire-sortable::messages.tree_moved_root', ['title' => $tree->titleOf($record)]);

        $this->treeNodeMoved($record, $from === null ? null : (string) $from, $parentKey);
    }

    /**
     * A keyboard move: `up`, `down`, `indent` (into the sibling above) or
     * `outdent` (out of the parent). Where it lands is read from the tree as it
     * stands, so the children of a closed node count the same as open ones.
     */
    public function moveTreeNodeBy(mixed $key, string $step, mixed $seenParent = false): void
    {
        $step = TreeStep::tryFrom($step);
        $key = $this->treeKey($key);

        if ($step === null || $key === null) {
            return;
        }

        $target = $step->target($this->getTree()->structure(), $key);

        if ($target === null) {
            return;
        }

        $this->moveTreeNode($key, $target['parent'], $target['position'], $seenParent);
    }

    /** Open a closed node, or close an open one. */
    public function toggleTreeNode(mixed $key): void
    {
        $key = $this->treeKey($key);

        if ($key === null) {
            return;
        }

        $toggled = array_values(array_filter($this->treeToggled, 'is_string'));

        $this->treeToggled = in_array($key, $toggled, true)
            ? array_values(array_diff($toggled, [$key]))
            : [...$toggled, $key];
    }

    /** Whether a node at this depth shows its children. */
    #[ServerOnly]
    public function isTreeNodeExpanded(string $key, int $depth): bool
    {
        $levels = $this->getTree()->getExpandedDepth();
        $default = $levels === null || $depth < $levels;

        return $default !== in_array($key, $this->treeToggled, true);
    }

    /** Whether this node may go under this parent (null: the root). Override to guard a move. */
    protected function canMoveTreeNode(Model $record, ?Model $parent): bool
    {
        return true;
    }

    /** Called after a node moved — to notify, to rebuild a cache of paths. */
    protected function treeNodeMoved(Model $record, ?string $from, ?string $to): void {}

    /**
     * Everything the tree view draws.
     *
     * @return array{nodes: list<array<string, mixed>>, reorderable: bool, maxDepth: int|null, label: string, status: string}
     */
    #[ServerOnly]
    public function treeViewData(): array
    {
        $tree = $this->getTree();

        return [
            'nodes' => app(TreeRows::class)->build($tree, fn (string $key, int $depth): bool => $this->isTreeNodeExpanded($key, $depth)),
            'reorderable' => $tree->isReorderable(),
            'maxDepth' => $tree->getMaxDepth(),
            'label' => $tree->getLabel() ?? (string) __('wire-sortable::messages.tree'),
            'status' => $this->treeStatus,
        ];
    }

    /** Open a node a move just put something under, so the user sees where it went. */
    private function openTreeNode(?string $key): void
    {
        if ($key === null) {
            return;
        }

        if (! $this->isTreeNodeExpanded($key, $this->getTree()->structure()->depthOf($key))) {
            $this->toggleTreeNode($key);
        }
    }

    private function treeRefusal(TreeMoveException $exception): string
    {
        return (string) __('wire-sortable::messages.tree_refused_'.$exception->reason, [
            'levels' => $this->getTree()->getMaxDepth(),
        ]);
    }

    /** A key from the browser: an integer or a non-empty string, as a string; null for anything else. */
    private function treeKey(mixed $key): ?string
    {
        if (is_int($key) || (is_string($key) && $key !== '')) {
            return (string) $key;
        }

        return null;
    }
}
