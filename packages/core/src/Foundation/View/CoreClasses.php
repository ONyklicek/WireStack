<?php

declare(strict_types=1);

namespace NyonCode\WireCore\Foundation\View;

/**
 * wire-core's short classes — {@see Stylesheet}. `resources/css/wire-core.css`
 * is generated from this map.
 *
 * Only what a page repeats many times belongs here: a select trigger is drawn in
 * every select cell of a table, a menu item in every row's context menu. `group`
 * never goes into a map — Tailwind cannot `@apply` it — and stays in the markup.
 */
final class CoreClasses
{
    /** @var array<string, string> */
    public const MAP = [
        'wc-select-trigger' => 'flex items-center justify-between gap-2 w-full rounded-md border border-gray-300 shadow-sm px-3 py-2 text-left text-sm bg-white dark:bg-gray-800 dark:border-gray-600 dark:text-white focus:border-primary-500 focus:ring-1 focus:ring-primary-500 hover:border-gray-400 dark:hover:border-gray-500 transition-colors duration-150 disabled:opacity-50 disabled:cursor-not-allowed',
        'wc-select-chevron' => 'w-4 h-4 text-gray-500 dark:text-gray-400 shrink-0 transition-transform duration-150',
        'wc-menu-item' => 'flex w-full items-center px-4 py-2 text-sm text-left',
        'wc-menu-icon' => 'mr-3 h-4 w-4 text-gray-500 group-hover:text-gray-500 dark:group-hover:text-gray-300',
    ];

    public static function get(string $name): string
    {
        return Stylesheet::pick(self::MAP, $name);
    }
}
