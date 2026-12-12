<?php

declare(strict_types=1);

namespace NyonCode\WireCore\Foundation\Support;

/**
 * The `srcset` and `sizes` pair every image surface renders.
 *
 * Two kinds of candidate exist and they are chosen differently. Density
 * candidates (`… 1x, … 2x`) are picked by the screen alone. Width candidates
 * (`… 640w, … 1280w`) are picked by how wide the picture is drawn, which the
 * browser learns from `sizes` — and without one it assumes the full viewport,
 * which for a thumbnail in a grid is the largest file on offer.
 *
 * So `sizes` is only emitted next to width candidates, and when a surface named
 * none it is `wire-core.images.sizes`. The infolist's image entry, the table's
 * image column and `<x-wire::file-thumb>` all ask here, so the three cannot
 * disagree about when the attribute appears. Pure functions; nothing is held.
 */
final class Srcset
{
    /**
     * A width-descriptor srcset, smallest first, or null when there is nothing
     * to choose between.
     *
     * @param  array<int|string, string|null>  $urlsByWidth  `[640 => 'https://…', …]`
     */
    public static function fromWidths(array $urlsByWidth): ?string
    {
        $candidates = [];

        foreach ($urlsByWidth as $width => $url) {
            if (is_string($url) && $url !== '' && (int) $width > 0) {
                $candidates[(int) $width] = $url;
            }
        }

        if ($candidates === []) {
            return null;
        }

        ksort($candidates);

        return implode(', ', array_map(
            static fn (int $width, string $url): string => $url.' '.$width.'w',
            array_keys($candidates),
            $candidates,
        ));
    }

    /** Whether the srcset lists widths (`640w`) rather than densities (`2x`). */
    public static function usesWidths(?string $srcset): bool
    {
        return $srcset !== null && preg_match('/\s\d+w\s*(,|$)/', $srcset) === 1;
    }

    /**
     * The `sizes` attribute to render beside this srcset, or null for none.
     *
     * The surface's own value when it gave one, the configured default when it
     * did not — and nothing at all for a density srcset, where the browser
     * would ignore it.
     */
    public static function sizesFor(?string $srcset, ?string $sizes = null): ?string
    {
        if (! self::usesWidths($srcset)) {
            return null;
        }

        $sizes = $sizes !== null && trim($sizes) !== '' ? trim($sizes) : config('wire-core.images.sizes', '100vw');

        return is_string($sizes) && trim($sizes) !== '' ? trim($sizes) : '100vw';
    }
}
