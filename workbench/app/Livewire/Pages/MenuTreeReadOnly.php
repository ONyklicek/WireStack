<?php

declare(strict_types=1);

namespace Workbench\App\Livewire\Pages;

use NyonCode\WireSortable\Tree\Tree;

/**
 * The site menu as a user who may not rearrange it sees it, for the docs'
 * Who May Move What shot: no drag handles and no keyboard moves.
 */
class MenuTreeReadOnly extends MenuTree
{
    public function tree(Tree $tree): Tree
    {
        return parent::tree($tree)->reorderable(false);
    }
}
