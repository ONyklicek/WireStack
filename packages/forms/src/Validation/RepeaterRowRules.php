<?php

declare(strict_types=1);

namespace NyonCode\WireForms\Validation;

use Closure;
use NyonCode\WireCore\Core\Support\Trans;
use NyonCode\WireCore\Foundation\Components\LayoutComponent;
use NyonCode\WireForms\Components\Repeater;
use NyonCode\WireForms\Contracts\HasValidation;
use NyonCode\WireForms\Contracts\ProvidesItemValidationRules;
use NyonCode\WireForms\Forms\Runtime\RelationshipBaseline;
use NyonCode\WireForms\Forms\Runtime\StateDehydrator;
use NyonCode\WireForms\Support\StateAccess;

/**
 * The child rules of a repeater, one set per row, each built in that row.
 *
 * A child's rules can be closures over its siblings — `options(fn ($get) …)`,
 * `required(fn ($get) …)`, `visible(fn ($get) …)` — and `$get('category')`
 * means *this row's* category only on the row's own copy of the field, the one
 * {@see Repeater::getItemSchema()} binds to `items.{index}`. Rules taken from
 * the field template and mounted at `items.*.child` evaluated those closures once,
 * against no row: a valid value failed, or one row was checked against another's
 * option list. So each row the repeater holds now gets its own rules, at its own
 * concrete path.
 *
 * Visibility is decided per row too. A child hidden in a row — a field or a
 * nested repeater — gets no rules there, as a hidden field gets none, and the
 * save does not take its value from the browser either
 * ({@see StateDehydrator::withoutUnwritableRows()}).
 *
 * Every key the rows arrive under is validated this way — an index, or any
 * string the browser chose: the shape of the data never selects weaker rules.
 * Only a form not bound to a Livewire component, which has no rows to read,
 * falls back to the template rules, as before.
 */
final class RepeaterRowRules
{
    /**
     * @return array<string, array<int, mixed>>
     */
    public function for(Repeater $repeater, bool $shown = true): array
    {
        $livewire = $repeater->getLivewire();

        if ($livewire === null) {
            return $repeater->getTemplateValidationRules($shown);
        }

        $items = data_get($livewire, $repeater->getStatePath());
        $rules = [];

        // Every key the browser sent gets its own row's rules, an index or not:
        // the shape of the submitted data must never choose a weaker rule set.
        // A key that is not one plain path segment ("a.b", "*") would name a
        // different path in a rule than in the data, so the rows are refused
        // outright rather than validated at an address they do not live at.
        $keyName = $repeater->getRelationship() !== null ? $repeater->getItemKeyName() : null;

        foreach (is_array($items) ? $items : [] as $key => $row) {
            // A relationship row's own key is read as the save reads it: a
            // value that is neither an existing row's key nor "new" is refused.
            $rowKey = $keyName !== null && is_array($row) ? RelationshipBaseline::rowKey($row[$keyName] ?? null) : null;

            if (! self::isRowKey($key) || $rowKey === false) {
                return [$repeater->getStatePath() => [self::refuse(...)]];
            }

            $rules = array_merge($rules, $this->collect($repeater->getRowSchema($key), $shown));
        }

        return $rules;
    }

    /**
     * The template's rules at the wildcard path, for rows whose schema is not
     * one per repeater (a Builder's, chosen by each row's block) — still behind
     * the same key check, since a wildcard expands over the keys it is given.
     *
     * @return array<string, array<int, mixed>>
     */
    public function template(Repeater $repeater, bool $shown = true): array
    {
        $items = $repeater->getLivewire() !== null ? data_get($repeater->getLivewire(), $repeater->getStatePath()) : null;

        foreach (array_keys(is_array($items) ? $items : []) as $key) {
            if (! self::isRowKey($key)) {
                return [$repeater->getStatePath() => [self::refuse(...)]];
            }
        }

        return $repeater->getTemplateValidationRules($shown);
    }

    /**
     * A key the repeater could have made: an index (what it writes), or a single
     * plain segment — a key of rows an application filled itself, a UUID.
     */
    public static function isRowKey(int|string $key): bool
    {
        return is_int($key) || preg_match('/^[A-Za-z0-9_-]+$/', $key) === 1;
    }

    private static function refuse(string $attribute, mixed $value, Closure $fail): void
    {
        $fail(Trans::get('wire-forms::messages.invalid_rows'));
    }

    /**
     * @param  array<int, mixed>  $components
     * @return array<string, array<int, mixed>>
     */
    private function collect(array $components, bool $shown): array
    {
        $rules = [];

        foreach ($components as $component) {
            $visible = $shown && StateAccess::isShown($component);

            // Hidden in this row: nothing to check, and nothing the save takes
            // from it either — the save drops it as it drops a hidden field.
            if (! $visible) {
                continue;
            }

            // A repeater in a row is not a layout here: its children live in
            // its own rows, one level further down.
            if ($component instanceof Repeater) {
                $container = $component->getContainerValidationRules();

                if ($container !== []) {
                    $rules[$component->getStatePath()] = $container;
                }

                $rules = array_merge($rules, $component->getRowValidationRules());

                continue;
            }

            if ($component instanceof LayoutComponent) {
                $rules = array_merge($rules, $this->collect($component->getSchema(), $visible));

                continue;
            }

            if (! $component instanceof HasValidation) {
                continue;
            }

            // `nullable` for a child with no rules: without an entry, validate()
            // leaves the value out of the data it returns and the save never sees it.
            $key = $component->getStatePath();
            $fieldRules = $component->getValidationRules();
            $rules[$key] = $fieldRules !== [] ? $fieldRules : ['nullable'];

            $itemRules = $component instanceof ProvidesItemValidationRules ? $component->itemValidationRules() : [];

            if ($itemRules !== []) {
                $rules["{$key}.*"] = $itemRules;
            }
        }

        return $rules;
    }
}
