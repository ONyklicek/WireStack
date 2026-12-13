<?php

declare(strict_types=1);

namespace NyonCode\WireForms\Support;

use Closure;
use NyonCode\WireForms\Components\Builder;
use NyonCode\WireForms\Components\Field;
use NyonCode\WireForms\Components\Repeater;
use NyonCode\WireForms\Concerns\CanCloneItems;
use NyonCode\WireForms\Forms\Runtime\StateDehydrator;

/**
 * Makes the copy a repeater's (or builder's) "duplicate" button inserts.
 *
 * A copy keeps every value of its original except what the repeater says an
 * item must not share with another ({@see CanCloneItems}): its record key
 * ({@see Repeater::itemKeyName()}), the fields it resets, its stable key —
 * which a copy gets anew — and whatever its `cloneUsing()` callback rewrites.
 *
 * The copy carries the rows of any repeater or builder nested in it, and those
 * rows are copies too: each nested container applies its own resets, stable
 * key and callback to them, however deep. The record key is stripped from the
 * copied item only, as before — a nested row's key is not this repeater's.
 */
final class RepeaterItemCloner
{
    public function __construct(
        private readonly StateDehydrator $dehydrator,
    ) {}

    /**
     * @param  Closure(array<int, Field|Repeater>): array<string, mixed>  $defaultsFor
     *                                                                                  the declared defaults of these components, keyed by name
     */
    public function clone(Repeater $repeater, mixed $item, int $index, Closure $defaultsFor): mixed
    {
        if (! is_array($item)) {
            return $item;
        }

        unset($item[$repeater->getItemKeyName()]);

        return $this->copy($repeater, $item, $index, $defaultsFor);
    }

    /**
     * @param  array<string, mixed>  $item
     * @param  Closure(array<int, Field|Repeater>): array<string, mixed>  $defaultsFor
     * @return array<string, mixed>
     */
    private function copy(Repeater $repeater, array $item, int|string $index, Closure $defaultsFor): array
    {
        $schema = $repeater->getItemTemplate($item);
        $state = $this->copyNestedRows($repeater->getItemState($item), $schema, $defaultsFor);
        $state = $this->reset($state, $repeater->getCloneResets(), $schema, $defaultsFor);

        $item = $repeater->withStableItemKey($repeater->withItemState($item, $state), fresh: true);

        $type = $repeater instanceof Builder ? $repeater->getItemType($item) : null;

        return $repeater->withItemState($item, $repeater->evaluateCloneUsing($repeater->getItemState($item), $index, $type));
    }

    /**
     * @param  array<string, mixed>  $state
     * @param  array<int, mixed>  $schema
     * @param  Closure(array<int, Field|Repeater>): array<string, mixed>  $defaultsFor
     * @return array<string, mixed>
     */
    private function copyNestedRows(array $state, array $schema, Closure $defaultsFor): array
    {
        foreach ($this->dehydrator->payloadComponents($schema) as $component) {
            $name = $component->getName();

            if (! $component instanceof Repeater || ! is_array($state[$name] ?? null)) {
                continue;
            }

            foreach ($state[$name] as $key => $row) {
                if (is_array($row)) {
                    $state[$name][$key] = $this->copy($component, $row, $key, $defaultsFor);
                }
            }
        }

        return $state;
    }

    /**
     * @param  array<string, mixed>  $state
     * @param  array<int, string>  $fields
     * @param  array<int, mixed>  $schema
     * @param  Closure(array<int, Field|Repeater>): array<string, mixed>  $defaultsFor
     * @return array<string, mixed>
     */
    private function reset(array $state, array $fields, array $schema, Closure $defaultsFor): array
    {
        if ($fields === []) {
            return $state;
        }

        $components = array_values(array_filter(
            $this->dehydrator->payloadComponents($schema),
            static fn (Field|Repeater $component): bool => in_array($component->getName(), $fields, true),
        ));

        $defaults = $defaultsFor($components);

        foreach ($fields as $field) {
            $blank = $this->isRepeater($components, $field) ? [] : null;

            data_set($state, $field, array_key_exists($field, $defaults) ? $defaults[$field] : $blank);
        }

        return $state;
    }

    /**
     * @param  array<int, Field|Repeater>  $components
     */
    private function isRepeater(array $components, string $name): bool
    {
        foreach ($components as $component) {
            if ($component instanceof Repeater && $component->getName() === $name) {
                return true;
            }
        }

        return false;
    }
}
