<?php

declare(strict_types=1);

namespace NyonCode\WireForms\Validation;

use NyonCode\WireCore\Foundation\Components\Component;
use NyonCode\WireCore\Foundation\Components\LayoutComponent;
use NyonCode\WireForms\Components\Repeater;
use NyonCode\WireForms\Contracts\HasValidation;
use NyonCode\WireForms\Contracts\ProvidesItemValidationRules;

/**
 * The rules below a container — a repeater's rows, a builder's items — however
 * deeply containers nest inside one another.
 *
 * The one owner of the walk. A repeater row and a builder block are both a
 * schema bound under an item, and either may hold another repeater or builder,
 * which holds its own items one level further down. Livewire's `validate()`
 * hands the save only the keys that have a rule, so a level this walk does not
 * reach is a level the save never sees: an item without its `type`, a row
 * without its fields.
 *
 * What lives under one item is the container's own answer
 * ({@see Repeater::getNestedValidationRules()}): a repeater keys every row the
 * same, a builder keys each item by the block its type names. This class only
 * mounts those answers at a path and descends.
 */
final class NestedValidationRules
{
    /**
     * Every rule for a container mounted at `$path`: its own (array, item
     * count, required) at the path itself, then everything below it.
     *
     * @return array<string, mixed>
     */
    public static function forContainer(Repeater $container, string $path): array
    {
        $rules = [];
        $containerRules = $container->getContainerValidationRules();

        if ($containerRules !== []) {
            $rules[$path] = $containerRules;
        }

        foreach ($container->getNestedValidationRules() as $suffix => $nestedRules) {
            $rules["{$path}.{$suffix}"] = $nestedRules;
        }

        return $rules;
    }

    /**
     * The rules of one item's schema, keyed relative to the item: a field at
     * its name, a list field's per-item rules at `{name}.*`, and a nested
     * container through {@see forContainer()} at its name. Layout components
     * (Grid, Section, Fieldset, …) bind nothing of their own, so their fields
     * are keyed as if they were direct children.
     *
     * @param  array<int, Component|LayoutComponent>  $components
     * @return array<string, mixed>
     */
    public static function forSchema(array $components): array
    {
        $rules = [];

        foreach ($components as $component) {
            if ($component instanceof Repeater) {
                $rules = array_merge($rules, self::forContainer($component, $component->getName()));

                continue;
            }

            if ($component instanceof LayoutComponent) {
                $rules = array_merge($rules, self::forSchema($component->getSchema()));

                continue;
            }

            if ($component instanceof HasValidation) {
                $name = $component->getName();
                $fieldRules = $component->getValidationRules();

                // A child with no rules still needs an entry, as at the top
                // level: validate() omits a key nobody asked about, and its
                // value is dropped before the save.
                $rules[$name] = $fieldRules !== [] ? $fieldRules : ['nullable'];

                $itemRules = $component instanceof ProvidesItemValidationRules ? $component->itemValidationRules() : [];

                if ($itemRules !== []) {
                    $rules["{$name}.*"] = $itemRules;
                }
            }
        }

        return $rules;
    }
}
