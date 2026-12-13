<?php

declare(strict_types=1);

namespace NyonCode\WireForms\Concerns;

use Closure;
use NyonCode\WireForms\Components\Repeater;
use NyonCode\WireForms\Exceptions\FormConfigurationException;
use NyonCode\WireForms\Support\RepeaterItemCloner;

/**
 * Whether a repeating field's items can be duplicated, and what a duplicate
 * must not keep.
 *
 * Shared by Repeater and Builder (a Builder is a Repeater), so a builder's
 * block and a repeater's row are copied by the same rules. The copy itself is
 * made by {@see RepeaterItemCloner}; this concern only holds the declaration.
 *
 * @phpstan-require-extends Repeater
 */
trait CanCloneItems
{
    protected bool $cloneable = false;

    /** @var array<int, string> */
    protected array $cloneResets = [];

    /** @var Closure|null fn(array, int|string, ?string): array */
    protected ?Closure $cloneUsing = null;

    /**
     * Whether each row offers a "duplicate" button.
     *
     * The copy is inserted directly below its original and carries every field's
     * value — except {@see itemKeyName()}, which is stripped so the relationship
     * save treats it as a new child, and whatever {@see cloneResets()} and
     * {@see cloneUsing()} declare. Leaving the key on would make both rows
     * match the same record: the second `fill()->save()` would overwrite the
     * first and one of the two rows would vanish on reload.
     */
    public function cloneable(bool $condition = true): static
    {
        $this->cloneable = $condition;

        return $this;
    }

    /**
     * Fields a duplicated item starts over on: each is set to its own
     * `->default()`, or to null when it has none (an empty array for a nested
     * repeater). Keys are the item's field names — a block's own fields, for a
     * Builder — and may be dot paths.
     *
     * A repeater or builder nested in the item applies its own resets to each
     * of its rows in the copy, whether or not it is cloneable itself.
     *
     * @param  array<int, string>  $fields
     */
    public function cloneResets(array $fields): static
    {
        $this->cloneResets = array_values($fields);

        return $this;
    }

    /**
     * Rewrite a duplicated item: the callback gets the copy's field state
     * (`$item` — a block's `data`, for a Builder), the index it was copied
     * from (`$index`) and, for a Builder, its block name (`$type`), and returns
     * the state the copy starts with. It runs last, after the resets.
     */
    public function cloneUsing(?Closure $callback): static
    {
        $this->cloneUsing = $callback;

        return $this;
    }

    /**
     * Duplicating a row adds one, so it is gated by the same switches adding is:
     * a full repeater must not grow past `maxItems()` through the back door, and
     * a repeater that cannot be added to cannot be cloned into either.
     */
    public function isCloneable(): bool
    {
        return $this->cloneable && $this->isAddable();
    }

    /**
     * @return array<int, string>
     */
    public function getCloneResets(): array
    {
        return $this->cloneResets;
    }

    public function getCloneUsing(): ?Closure
    {
        return $this->cloneUsing;
    }

    /**
     * Run {@see cloneUsing()} over a copy's field state; the state unchanged
     * when no callback is declared.
     *
     * @param  array<string, mixed>  $item
     * @return array<string, mixed>
     *
     * @throws FormConfigurationException When the callback returns no array.
     */
    public function evaluateCloneUsing(array $item, int|string $index, ?string $type = null): array
    {
        if ($this->cloneUsing === null) {
            return $item;
        }

        $result = $this->evaluate($this->cloneUsing, ['item' => $item, 'index' => $index, 'type' => $type]);

        if (! is_array($result)) {
            throw FormConfigurationException::cloneUsingReturnedNoArray($this->getName(), $result);
        }

        return $result;
    }
}
