<?php

declare(strict_types=1);

namespace NyonCode\WireSortable\Tree;

use NyonCode\WireSortable\Tree\Support\TreeStructure;

/**
 * One keyboard move: a node one place up or down among its siblings, into the
 * sibling above it, or out of its parent.
 *
 * The browser says only which step; where that lands is worked out here, from
 * the tree as the server reads it — the browser does not see the children of a
 * collapsed node, and the step must not depend on what it happens to show.
 */
enum TreeStep: string
{
    case Up = 'up';
    case Down = 'down';
    case Indent = 'indent';
    case Outdent = 'outdent';

    /**
     * Where the step takes the node: its new parent (null for the root) and its
     * position among that parent's children — or null where there is nowhere to
     * go, like up from the first sibling.
     *
     * @return array{parent: string|null, position: int}|null
     */
    public function target(TreeStructure $tree, int|string $key): ?array
    {
        if (! $tree->has($key)) {
            return null;
        }

        $parent = $tree->parentOf($key);
        $siblings = $tree->childrenOf($parent);
        $index = $tree->indexOf($key);

        return match ($this) {
            self::Up => $index > 0 ? ['parent' => $parent, 'position' => $index - 1] : null,
            self::Down => $index < count($siblings) - 1 ? ['parent' => $parent, 'position' => $index + 1] : null,
            // Into the sibling above, as its last child.
            self::Indent => $index > 0
                ? ['parent' => $siblings[$index - 1], 'position' => count($tree->childrenOf($siblings[$index - 1]))]
                : null,
            // Out of the parent, to just after it.
            self::Outdent => $parent !== null
                ? ['parent' => $tree->parentOf($parent), 'position' => $tree->indexOf($parent) + 1]
                : null,
        };
    }
}
