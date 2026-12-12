<?php

declare(strict_types=1);

namespace NyonCode\WireSortable\Tree\Actions;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use NyonCode\WireCore\Foundation\Support\RowLock;
use NyonCode\WireSortable\Contracts\MovesTreeNodes;
use NyonCode\WireSortable\Exceptions\TreeMoveException;
use NyonCode\WireSortable\Tree\Support\TreeStructure;
use NyonCode\WireSortable\Tree\Tree;
use NyonCode\WireSortable\Tree\TreeMove;

/**
 * Move a node to a new parent, at a position among that parent's children.
 *
 * **The whole tree is read under a row lock, inside one transaction**, and
 * everything is decided from that read, not from what the browser drew:
 *
 * 1. the node and the new parent must both be in the tree's query — a key the
 *    tree would not show is refused, not written;
 * 2. the node must still have the parent the browser saw it under, when the
 *    browser says which that was — another user's move in between is refused as
 *    stale rather than applied over a tree the user no longer has in front of
 *    them;
 * 3. the new parent must not lie inside the node — a loop would detach the
 *    whole branch from the root;
 * 4. the node's deepest descendant must still fit under `maxDepth()`.
 *
 * Then the position is clamped to the siblings there are, and a move that
 * changes nothing writes nothing. The write itself belongs to the tree's
 * {@see MovesTreeNodes}.
 *
 * Locking every row rather than the two sibling lists is deliberate: two moves
 * that are each valid alone — A under B, and B under A — make a loop together,
 * and only a lock both of them wait on keeps the second from seeing the tree as
 * it was before the first.
 */
final class MoveTreeNode
{
    /**
     * @param  int|string|false|null  $seenParent  the parent the browser drew the node under (null: a root), or false to skip the check
     *
     * @throws TreeMoveException
     */
    public function execute(Tree $tree, Model $record, ?Model $parent, int $position, int|string|false|null $seenParent = false): bool
    {
        return DB::connection($record->getConnectionName())->transaction(function () use ($tree, $record, $parent, $position, $seenParent): bool {
            $query = $tree->getQuery();

            $structure = TreeStructure::fromPairs(
                RowLock::forUpdate($query)->pluck($tree->getParentColumn(), $query->getModel()->getKeyName())->all(),
            );

            $key = (string) $record->getKey();
            $parentKey = $parent === null ? null : (string) $parent->getKey();

            if (! $structure->has($key)) {
                throw TreeMoveException::outsideTree($key);
            }

            if ($parentKey !== null && ! $structure->has($parentKey)) {
                throw TreeMoveException::outsideTree($parentKey);
            }

            $previousParent = $structure->parentOf($key);

            if ($seenParent !== false && $previousParent !== ($seenParent === null || $seenParent === '' ? null : (string) $seenParent)) {
                throw TreeMoveException::stale($key);
            }

            if ($parentKey !== null && $structure->contains($key, $parentKey)) {
                throw TreeMoveException::cycle($key, $parentKey);
            }

            $levels = $tree->getMaxDepth();
            $depth = $parentKey === null ? 0 : $structure->depthOf($parentKey) + 1;

            if ($levels !== null && $depth + $structure->heightOf($key) >= $levels) {
                throw TreeMoveException::tooDeep($key, $levels);
            }

            $siblings = array_values(array_diff($structure->childrenOf($parentKey), [$key]));
            $position = max(0, min($position, count($siblings)));

            if ($previousParent === $parentKey && $structure->indexOf($key) === $position) {
                return false;
            }

            array_splice($siblings, $position, 0, [$key]);

            $tree->getMover()->move(new TreeMove(
                tree: $tree,
                record: $record,
                parent: $parent,
                position: $position,
                siblings: $siblings,
                previousParent: $previousParent,
                previousSiblings: $previousParent === $parentKey
                    ? []
                    : array_values(array_diff($structure->childrenOf($previousParent), [$key])),
            ));

            return true;
        });
    }
}
