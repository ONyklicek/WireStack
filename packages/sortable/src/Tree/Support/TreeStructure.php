<?php

declare(strict_types=1);

namespace NyonCode\WireSortable\Tree\Support;

/**
 * The shape of a tree: who is whose parent, and the siblings in order.
 *
 * Built from `key => parent key` pairs in sibling order — what one `pluck()`
 * over the tree's query returns — and asked everything a move has to know
 * before it is written: depth, height, whether a parent lies inside the node
 * it would receive, where a node sits among its siblings.
 *
 * Keys are compared as strings, because the browser sends them as strings and
 * the database hands them back as integers.
 *
 * **Data the tree cannot draw is drawn at the root.** A parent outside the set
 * (a node whose parent the query narrows away) and a loop already in the column
 * (`a → b → a`, written by something else) would otherwise leave nodes
 * unreachable from any root — present in the table and in no rendering of it.
 * They are treated as roots, after the real ones, so they can be seen and moved
 * back into place.
 */
final class TreeStructure
{
    /** @var array<string, string|null> key => effective parent key */
    private array $parents = [];

    /** @var array<string, list<string>> parent key ('' for the root) => children in order */
    private array $children = ['' => []];

    /** @var array<string, int> key => height, filled as asked */
    private array $heights = [];

    /** @param  array<array-key, mixed>  $pairs  key => parent key, in sibling order */
    private function __construct(array $pairs)
    {
        foreach ($pairs as $key => $parent) {
            $this->parents[(string) $key] = $parent === null || $parent === '' ? null : (string) $parent;
        }

        foreach ($this->parents as $key => $parent) {
            if ($parent !== null && ! array_key_exists($parent, $this->parents)) {
                $this->parents[$key] = null;
            }

            $this->children[$this->parents[$key] ?? ''][] = (string) $key;
        }

        $this->rootUnreachable();
    }

    /** @param  array<array-key, mixed>  $pairs  key => parent key, in sibling order */
    public static function fromPairs(array $pairs): self
    {
        return new self($pairs);
    }

    public function has(int|string|null $key): bool
    {
        return $key !== null && array_key_exists((string) $key, $this->parents);
    }

    public function parentOf(int|string $key): ?string
    {
        return $this->parents[(string) $key] ?? null;
    }

    /**
     * The children of a node, or the roots for null, in order.
     *
     * @return list<string>
     */
    public function childrenOf(int|string|null $key): array
    {
        return $this->children[$key === null ? '' : (string) $key] ?? [];
    }

    /** Where a node sits among its siblings, from zero. */
    public function indexOf(int|string $key): int
    {
        return (int) array_search((string) $key, $this->childrenOf($this->parentOf($key)), true);
    }

    /** How deep a node is: 0 for a root. */
    public function depthOf(int|string $key): int
    {
        $depth = 0;

        for ($parent = $this->parentOf($key); $parent !== null; $parent = $this->parentOf($parent)) {
            $depth++;
        }

        return $depth;
    }

    /** How many levels hang below a node: 0 for a leaf. */
    public function heightOf(int|string $key): int
    {
        if (isset($this->heights[(string) $key])) {
            return $this->heights[(string) $key];
        }

        $height = 0;

        foreach ($this->childrenOf($key) as $child) {
            $height = max($height, $this->heightOf($child) + 1);
        }

        return $this->heights[(string) $key] = $height;
    }

    /** Whether `$node` is `$key` itself or one of its ancestors — the move that would close a loop. */
    public function contains(int|string $node, int|string|null $key): bool
    {
        for ($cursor = $key === null ? null : (string) $key; $cursor !== null; $cursor = $this->parentOf($cursor)) {
            if ($cursor === (string) $node) {
                return true;
            }
        }

        return false;
    }

    /**
     * Every key, depth first, in the order the tree is drawn.
     *
     * @return list<string>
     */
    public function keys(): array
    {
        $keys = [];
        $this->walk(null, function (string $key) use (&$keys): bool {
            $keys[] = $key;

            return true;
        });

        return $keys;
    }

    /**
     * Visit the nodes depth first; a visitor returning false keeps its node's
     * children out of the walk — a collapsed node.
     *
     * @param  callable(string, int): bool  $visit  (key, depth) => descend?
     */
    public function walk(?string $from, callable $visit, int $depth = 0): void
    {
        foreach ($this->childrenOf($from) as $key) {
            if ($visit($key, $depth)) {
                $this->walk($key, $visit, $depth + 1);
            }
        }
    }

    /** Attach to the root, after the real roots, every node no root reaches: a loop already in the column. */
    private function rootUnreachable(): void
    {
        $seen = [];
        $this->walk(null, function (string $key) use (&$seen): bool {
            $seen[$key] = true;

            return true;
        });

        foreach (array_keys($this->parents) as $key) {
            $key = (string) $key;

            if (isset($seen[$key])) {
                continue;
            }

            $parent = (string) $this->parents[$key];
            $this->children[$parent] = array_values(array_diff($this->children[$parent], [$key]));
            $this->parents[$key] = null;
            $this->children[''][] = $key;

            $this->walk($key, function (string $child) use (&$seen): bool {
                $seen[$child] = true;

                return true;
            });
            $seen[$key] = true;
        }
    }
}
