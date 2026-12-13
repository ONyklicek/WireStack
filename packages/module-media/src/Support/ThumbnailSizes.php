<?php

declare(strict_types=1);

namespace NyonCode\WireModuleMedia\Support;

/**
 * The named sizes `wire-module-media.thumbnails.sizes` configures, read once.
 *
 * Two shapes of entry:
 *
 *  - **an integer** — the longest edge, ratio kept, as every size always was:
 *    `'preview' => 1200`;
 *  - **a box** — `['width' => 800, 'height' => 450]`: a copy of exactly that
 *    ratio, cut from the original around its focal point and scaled to the
 *    width. A picture with no focal point is cut around its centre.
 *
 * `thumbnails.width` names the tile and always has, so it joins the list as
 * `tile` whatever the array says — a published config or an env var that sets
 * it goes on doing exactly what it did.
 */
final class ThumbnailSizes
{
    /**
     * Every size by its longest edge, ascending — a box by the longer of its
     * two sides — which is the order a `1x`/`2x` srcset reads "the next size
     * up" from.
     *
     * @return array<string, int>
     */
    public static function edges(): array
    {
        $edges = [];

        foreach (self::configured() as $name => $size) {
            $edges[$name] = is_array($size) ? max($size) : $size;
        }

        asort($edges);

        return $edges;
    }

    /**
     * The sizes with a fixed box, as `[width, height]`.
     *
     * @return array<string, array{0: int, 1: int}>
     */
    public static function boxes(): array
    {
        return array_filter(self::configured(), is_array(...));
    }

    /**
     * @return array<string, int|array{0: int, 1: int}>
     */
    private static function configured(): array
    {
        $configured = config('wire-module-media.thumbnails.sizes');
        $sizes = is_array($configured) ? $configured : [];
        $sizes['tile'] = config('wire-module-media.thumbnails.width', 400);
        $read = [];

        foreach ($sizes as $name => $size) {
            $size = self::read($size);

            if ($size !== null) {
                $read[(string) $name] = $size;
            }
        }

        return $read;
    }

    /** @return int|array{0: int, 1: int}|null */
    private static function read(mixed $size): int|array|null
    {
        if (is_array($size)) {
            $width = (int) ($size['width'] ?? $size[0] ?? 0);
            $height = (int) ($size['height'] ?? $size[1] ?? 0);

            return $width > 0 && $height > 0 ? [$width, $height] : null;
        }

        return is_scalar($size) && (int) $size > 0 ? (int) $size : null;
    }
}
