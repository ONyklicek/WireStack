<?php

declare(strict_types=1);

namespace Workbench\App\Livewire\Pages;

use NyonCode\WirePanels\Pages\Page;
use NyonCode\WireSortable\Concerns\WithTree;
use NyonCode\WireSortable\Tree\Tree;
use Workbench\App\Models\MenuItem;

/**
 * The workbench's site menu as a tree: a page of the application's own
 * composing a tree, the way a menu or a page-tree editor is built — `Page` for
 * the heading, `WithTree` for the nodes and the moves.
 *
 * Three levels at most, so a drag that would push "Software" with its children
 * under "Analytics" is refused, and the driver can see it refused.
 */
class MenuTree extends Page
{
    use WithTree;

    protected static string $view = 'wire-sortable::tree.content';

    protected ?string $title = 'Site menu';

    public function tree(Tree $tree): Tree
    {
        return $tree
            ->model(MenuItem::class)
            ->label('Site menu')
            ->orderColumn('position')
            ->maxDepth(3)
            ->nodeTitle('title')
            ->nodeDescription('url');
    }
}
