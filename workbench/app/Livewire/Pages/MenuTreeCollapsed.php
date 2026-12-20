<?php

declare(strict_types=1);

namespace Workbench\App\Livewire\Pages;

use NyonCode\WireSortable\Tree\Tree;

/**
 * The site menu opened to its first level only, for the docs' Depth And
 * Opening shot: the roots show their children, and a node a level down shows
 * how many it holds instead of drawing them.
 */
class MenuTreeCollapsed extends MenuTree
{
    public function tree(Tree $tree): Tree
    {
        return parent::tree($tree)->expandedDepth(1);
    }
}
