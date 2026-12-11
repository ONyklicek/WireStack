<?php

declare(strict_types=1);

namespace NyonCode\WireSortable\Contracts;

use NyonCode\WireSortable\Tree\TreeMove;

/**
 * Writes a tree move that has already been checked.
 *
 * By the time `move()` runs, `MoveTreeNode` has refused every move that would
 * close a loop, exceed the tree's depth, leave its scope or act on a tree that
 * changed since the browser drew it, and it holds the tree's rows locked inside
 * a transaction. An implementation only writes: the adjacency list renumbers
 * two sibling lists; a nested set (kalnoy/nestedset) re-threads `_lft`/`_rgt`.
 */
interface MovesTreeNodes
{
    public function move(TreeMove $move): void;
}
