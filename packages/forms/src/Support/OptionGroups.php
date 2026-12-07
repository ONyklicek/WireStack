<?php

declare(strict_types=1);

namespace NyonCode\WireForms\Support;

/**
 * Reads an option list that may carry groups.
 *
 * A choice field takes its options as a `value => label` map; an entry whose
 * value is itself a map is a group — its key the heading, its entries the
 * options under it:
 *
 * ```php
 * ->options([
 *     'Invoices' => ['invoices.view' => 'View', 'invoices.create' => 'Create'],
 *     'Users'    => ['users.view' => 'View'],
 *     'impersonate' => 'Impersonate',          // ungrouped, in place
 * ])
 * ```
 *
 * Everything that asks what a field offers — validation, labels, the selection
 * chips — reads the flat map ({@see flatten()}); only the views that draw
 * headings read the sections ({@see sections()}). One reader, so a grouped
 * option can never be rendered and then refused, or accepted and never drawn.
 */
final class OptionGroups
{
    /**
     * Every option, groups opened up, in the order they were declared.
     *
     * @param  array<array-key, mixed>  $options
     * @return array<string|int, mixed>
     */
    public static function flatten(array $options): array
    {
        $flat = [];

        foreach ($options as $key => $value) {
            if (is_array($value)) {
                foreach ($value as $optionKey => $label) {
                    $flat[$optionKey] = $label;
                }

                continue;
            }

            $flat[$key] = $value;
        }

        return $flat;
    }

    /**
     * The options as consecutive sections, each with its heading — `null` for
     * a run of ungrouped options.
     *
     * @param  array<array-key, mixed>  $options
     * @return list<array{label: string|null, options: array<string|int, mixed>}>
     */
    public static function sections(array $options): array
    {
        $sections = [];
        $loose = [];

        foreach ($options as $key => $value) {
            if (! is_array($value)) {
                $loose[$key] = $value;

                continue;
            }

            if ($loose !== []) {
                $sections[] = ['label' => null, 'options' => $loose];
                $loose = [];
            }

            $sections[] = ['label' => (string) $key, 'options' => self::flatten($value)];
        }

        if ($loose !== []) {
            $sections[] = ['label' => null, 'options' => $loose];
        }

        return $sections;
    }

    /**
     * The heading each grouped option sits under; ungrouped options are absent.
     *
     * @param  array<array-key, mixed>  $options
     * @return array<string|int, string>
     */
    public static function headings(array $options): array
    {
        $headings = [];

        foreach ($options as $heading => $value) {
            if (is_array($value)) {
                foreach (array_keys($value) as $optionKey) {
                    $headings[$optionKey] = (string) $heading;
                }
            }
        }

        return $headings;
    }
}
