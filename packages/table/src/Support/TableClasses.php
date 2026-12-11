<?php

declare(strict_types=1);

namespace NyonCode\WireTable\Support;

use NyonCode\WireCore\Foundation\View\Stylesheet;

/**
 * wire-table's short classes — {@see Stylesheet}. `resources/css/wire-table.css`
 * is generated from this map.
 *
 * Measured on a 104-row editable page, these were the class lists a row repeats
 * most: the text input (238 characters, 722 times), the cell itself (1 872), the
 * input's suffix and a select cell's message line. What varies per column — the
 * alignment, wrapping, a border, an input's prefix padding — stays a utility
 * beside the short class.
 */
final class TableClasses
{
    /** @var array<string, string> */
    public const MAP = [
        'wt-td' => 'px-6 py-4 dark:text-white',
        'wt-td-compact' => 'px-4 py-2 dark:text-white',
        // 16px on a phone: iOS Safari zooms into any focused input under it.
        'wt-input' => 'block w-full rounded-md border-gray-300 shadow-sm focus:border-primary-500 focus:ring-primary-500 text-base sm:text-sm dark:bg-gray-700 dark:border-gray-600 dark:text-white disabled:opacity-50 disabled:cursor-not-allowed transition-colors',
        // A number cell without the browser's stepper. In a grid cell the input is
        // a few pixels wide, so its spin buttons covered the middle of it and the
        // click that only meant to focus the cell stepped the value — and the
        // blur saved it.
        'wt-input-number' => '[appearance:textfield] [&::-webkit-inner-spin-button]:appearance-none [&::-webkit-outer-spin-button]:appearance-none',
        'wt-input-suffix' => 'absolute inset-y-0 right-0 flex items-center pr-2 text-gray-500 dark:text-gray-400 text-sm pointer-events-none',
        'wt-cell-message' => 'mt-1 w-0 min-w-full whitespace-normal break-words text-xs',
    ];

    public static function get(string $name): string
    {
        return Stylesheet::pick(self::MAP, $name);
    }
}
