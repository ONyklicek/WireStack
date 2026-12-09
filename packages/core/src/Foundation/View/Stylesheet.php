<?php

declare(strict_types=1);

namespace NyonCode\WireCore\Foundation\View;

use NyonCode\WireCore\Exceptions\StylesheetException;

/**
 * Short class names for the markup a page repeats many times.
 *
 * A table draws the same controls in every row, and their Tailwind class lists
 * were the largest single part of its HTML: 30 % of a 104-row editable page,
 * a 238-character list on every input. With `wire-core.stylesheet` on, those
 * places write one short class (`wt-input`) and the application's Tailwind
 * build gives it the same utilities through the package's stylesheet
 * (`resources/css/wire-*.css`, `@layer components` + `@apply`), which it
 * imports once. The look does not change, the HTML shrinks, and an application
 * restyles every table at once by declaring the same class after the import.
 *
 * Off by default, because the classes exist only in an application that imports
 * the stylesheet: without it, the markup keeps the utilities, exactly as before.
 *
 * Each package keeps its own map — CoreClasses here, TableClasses in wire-table —
 * and its stylesheet is generated from that map (`css()`), so the two cannot
 * drift; a test holds each shipped file to its map.
 */
final class Stylesheet
{
    public static function enabled(): bool
    {
        return (bool) config('wire-core.stylesheet', false);
    }

    /**
     * The short class when the stylesheet is on, the utilities it stands for
     * when it is off.
     *
     * @param  array<string, string>  $map
     */
    public static function pick(array $map, string $name): string
    {
        $utilities = $map[$name] ?? throw StylesheetException::unknownClass($name);

        return self::enabled() ? $name : $utilities;
    }

    /**
     * The stylesheet a map stands for, as shipped in the package.
     *
     * @param  array<string, string>  $map
     */
    public static function css(array $map, string $source): string
    {
        $css = "/*\n * Generated from {$source}. Do not edit by hand: change the map and regenerate\n"
            ." * (php scripts/build-stylesheets.php), a test holds this file to it.\n"
            ." *\n * Import it once in the application's CSS and set wire-core.stylesheet to true.\n"
            ." * Declare a class again after the import to restyle every place that uses it.\n */\n"
            ."@layer components {\n";

        foreach ($map as $name => $utilities) {
            $css .= "    .{$name} {\n        @apply {$utilities};\n    }\n";
        }

        return $css."}\n";
    }
}
