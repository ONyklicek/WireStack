<?php

declare(strict_types=1);

namespace NyonCode\WireModuleMedia\Support;

/**
 * Which widths an image is made at, for a `srcset` in width descriptors.
 *
 * Read from `wire-module-media.thumbnails.responsive`: `widths` is the list
 * every image gets, and `conversions` names a list for one size — `preview`
 * offering `[480, 960, 1440]` while everything else offers the global list.
 * The files are shared: a width is made once, whichever lists name it, and each
 * list only chooses which of them its srcset offers.
 *
 * **Never upscaled.** A width the original does not have is not made; it is
 * capped to the original's own width instead, so the largest screen still gets
 * every pixel there is and nothing is enlarged. An image 1000 pixels wide asked
 * for `[640, 1280, 1920]` is made at 640 and 1000.
 *
 * Empty by default: nothing is made, and every srcset stays the `1x`/`2x` one
 * it always was, until a list is configured.
 */
final class ResponsiveWidths
{
    /**
     * The widths one size's srcset offers: its own list, or the global one.
     *
     * @return list<int>
     */
    public static function for(?string $size = null): array
    {
        $conversions = config('wire-module-media.thumbnails.responsive.conversions');

        if ($size !== null && is_array($conversions) && array_key_exists($size, $conversions)) {
            return self::normalise($conversions[$size]);
        }

        return self::normalise(config('wire-module-media.thumbnails.responsive.widths'));
    }

    /**
     * Every width any list asks for — what an image is made at.
     *
     * @return list<int>
     */
    public static function all(): array
    {
        $conversions = config('wire-module-media.thumbnails.responsive.conversions');
        $widths = self::for();

        foreach (is_array($conversions) ? $conversions : [] as $list) {
            $widths = [...$widths, ...self::normalise($list)];
        }

        return self::sorted($widths);
    }

    /**
     * These widths, capped to the original's — never wider than the picture.
     *
     * @param  list<int>  $widths
     * @return list<int>
     */
    public static function capped(array $widths, int $original): array
    {
        if ($original < 1) {
            return [];
        }

        return self::sorted(array_map(static fn (int $width): int => min($width, $original), $widths));
    }

    /**
     * A configured list, as positive integers — an array, or the comma-separated
     * string an environment variable is.
     *
     * @return list<int>
     */
    private static function normalise(mixed $widths): array
    {
        if (is_string($widths)) {
            $widths = explode(',', $widths);
        }

        if (! is_array($widths)) {
            return [];
        }

        return self::sorted(array_map(
            static fn (mixed $width): int => is_numeric($width) ? (int) $width : 0,
            $widths,
        ));
    }

    /**
     * @param  array<int, int>  $widths
     * @return list<int>
     */
    private static function sorted(array $widths): array
    {
        $widths = array_values(array_unique(array_filter($widths, static fn (int $width): bool => $width > 0)));
        sort($widths);

        return $widths;
    }
}
