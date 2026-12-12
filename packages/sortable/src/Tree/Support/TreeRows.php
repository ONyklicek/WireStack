<?php

declare(strict_types=1);

namespace NyonCode\WireSortable\Tree\Support;

use Illuminate\Database\Eloquent\Model;
use NyonCode\WireSortable\Tree\Tree;

/**
 * The rows a tree draws: depth first, and only as far down as it is expanded.
 *
 * One query reads every node, because a node's depth, its height and whether
 * it has children at all are properties of the whole tree. What is cut down is
 * the rendering: the children of a collapsed node are not drawn, so a large
 * tree opened to its first levels (`expandedDepth()`) costs those levels' rows
 * of HTML, not all of them.
 *
 * The list is flat — one `<li>` per visible node, with its level — which is
 * the shape both the ARIA tree pattern (`aria-level`, `aria-posinset`,
 * `aria-setsize`) and a single drag list want: a node dragged across levels
 * never leaves its list, and a morph matches every node by key among one set
 * of siblings.
 */
final class TreeRows
{
    /**
     * @param  callable(string, int): bool  $expanded  (key, depth) => is it open?
     * @return list<array{key: string, parent: string, depth: int, level: int, position: int, size: int, children: int, height: int, expanded: bool, title: string, description: string|null, url: string|null}>
     */
    public function build(Tree $tree, callable $expanded): array
    {
        $records = [];
        $pairs = [];

        foreach ($tree->getQuery()->get() as $record) {
            assert($record instanceof Model);
            $key = (string) $record->getKey();
            $records[$key] = $record;
            $pairs[$key] = $record->getAttribute($tree->getParentColumn());
        }

        $structure = TreeStructure::fromPairs($pairs);
        $rows = [];

        $structure->walk(null, function (string $key, int $depth) use ($structure, $tree, $records, $expanded, &$rows): bool {
            $record = $records[$key];
            $parent = $structure->parentOf($key);
            $children = count($structure->childrenOf($key));
            $open = $children > 0 && $expanded($key, $depth);

            $rows[] = [
                'key' => $key,
                'parent' => $parent ?? '',
                'depth' => $depth,
                'level' => $depth + 1,
                'position' => $structure->indexOf($key) + 1,
                'size' => count($structure->childrenOf($parent)),
                'children' => $children,
                'height' => $structure->heightOf($key),
                'expanded' => $open,
                'title' => $tree->titleOf($record),
                'description' => $tree->descriptionOf($record),
                'url' => $tree->urlOf($record),
            ];

            return $open;
        });

        return $rows;
    }
}
