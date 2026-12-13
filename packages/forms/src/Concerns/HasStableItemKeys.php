<?php

declare(strict_types=1);

namespace NyonCode\WireForms\Concerns;

use Illuminate\Support\Str;
use NyonCode\WireForms\Components\Repeater;

/**
 * An identity for each item of a repeating field that does not change when the
 * item moves.
 *
 * Items are stored as a list and addressed by position, which a reorder, a
 * removal or a duplicate shifts. With {@see stableItemKey()} each item also
 * carries a UUID among its own fields: written when the item is added, kept
 * through every move, and new on a duplicate. The rendered item is keyed by
 * it (`wire:key`), so its DOM follows the item instead of the position.
 *
 * Off by default — it adds a field to the item state — and the key is only
 * stored when a field of the item declares it (a `Hidden::make('_key')`); an
 * undeclared key lives in the form state and is left out of the save.
 *
 * @phpstan-require-extends Repeater
 */
trait HasStableItemKeys
{
    protected ?string $stableItemKey = null;

    /**
     * Give each item a UUID under this field name, kept across reorders and
     * replaced on a duplicate. Pass null to switch it off.
     */
    public function stableItemKey(?string $field = '_key'): static
    {
        $this->stableItemKey = $field === '' ? null : $field;

        return $this;
    }

    public function getStableItemKey(): ?string
    {
        return $this->stableItemKey;
    }

    /**
     * The key an item renders under: its stable key when it has one, else its
     * position — which is all an item is known by without {@see stableItemKey()}.
     */
    public function getItemKey(mixed $item, int|string $index): string
    {
        $field = $this->stableItemKey;
        $key = $field !== null && is_array($item) ? ($this->getItemState($item)[$field] ?? null) : null;

        return (is_string($key) || is_int($key)) && $key !== '' ? (string) $key : (string) $index;
    }

    /**
     * The item with a stable key: the one it holds, or a new one when it holds
     * none or `$fresh` asks for a new identity (a duplicate). Unchanged when
     * stable keys are off or the item is not an array.
     */
    public function withStableItemKey(mixed $item, bool $fresh = false): mixed
    {
        $field = $this->stableItemKey;

        if ($field === null || ! is_array($item)) {
            return $item;
        }

        $state = $this->getItemState($item);

        if (! $fresh && is_string($state[$field] ?? null) && $state[$field] !== '') {
            return $item;
        }

        $state[$field] = (string) Str::uuid();

        return $this->withItemState($item, $state);
    }

    /**
     * Every item with its stable key — the ones loaded before any had one get
     * theirs on the first change to the list.
     *
     * @param  array<int|string, mixed>  $items
     * @return array<int|string, mixed>
     */
    public function withStableItemKeys(array $items): array
    {
        if ($this->stableItemKey === null) {
            return $items;
        }

        return array_map(fn (mixed $item): mixed => $this->withStableItemKey($item), $items);
    }
}
