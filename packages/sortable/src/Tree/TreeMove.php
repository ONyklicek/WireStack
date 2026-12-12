<?php

declare(strict_types=1);

namespace NyonCode\WireSortable\Tree;

use Illuminate\Database\Eloquent\Model;
use NyonCode\WireSortable\Contracts\MovesTreeNodes;

/**
 * A checked move, as a {@see MovesTreeNodes} receives it.
 *
 * `siblings` is the new parent's children in their final order, the moved node
 * among them at `position`; `previousSiblings` is the old parent's children
 * with the node gone — empty when the parent did not change.
 */
final readonly class TreeMove
{
    /**
     * @param  list<string>  $siblings
     * @param  list<string>  $previousSiblings
     */
    public function __construct(
        public Tree $tree,
        public Model $record,
        public ?Model $parent,
        public int $position,
        public array $siblings,
        public ?string $previousParent,
        public array $previousSiblings,
    ) {}

    /** Whether the node changes parent, not only place. */
    public function reparents(): bool
    {
        return $this->previousParent !== $this->parentKey();
    }

    /** The new parent's key, null for the root. */
    public function parentKey(): ?string
    {
        return $this->parent === null ? null : (string) $this->parent->getKey();
    }

    /** The sibling the node now follows, or null when it is the first. */
    public function after(): ?string
    {
        return $this->siblings[$this->position - 1] ?? null;
    }

    /** The sibling the node now precedes, or null when it is the last. */
    public function before(): ?string
    {
        return $this->siblings[$this->position + 1] ?? null;
    }
}
