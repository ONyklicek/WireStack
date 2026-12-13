<?php

declare(strict_types=1);

namespace NyonCode\WireModuleMedia\Support;

use Illuminate\Support\Facades\Log;
use NyonCode\WireCore\Foundation\Support\Srcset;
use NyonCode\WireModuleMedia\Contracts\EncodesAvif;
use NyonCode\WireModuleMedia\Contracts\MakesThumbnails;
use NyonCode\WireModuleMedia\Models\Media;

/**
 * Whether AVIF copies are made beside the WebP ones, and where they live.
 *
 * Two conditions, both required: `wire-module-media.thumbnails.avif` is on,
 * and the bound thumbnailer says it can write AVIF ({@see EncodesAvif}) — GD
 * only can where it was built with libavif, and that is a fact about the
 * server, not the configuration.
 *
 * **Asked for and not possible is skipped, and said once.** The WebP copies are
 * made exactly as without the switch, and one warning per process names why
 * the AVIF ones are not: a log line per upload would bury the log, and none at
 * all would leave somebody wondering why a switch they turned on did nothing.
 * The flag is per process, which under Octane or a queue worker means once per
 * worker rather than once per request — the point is that it is said, not that
 * it is said exactly once in the life of the server.
 */
final class AvifVariants
{
    private static bool $reported = false;

    public static function enabled(MakesThumbnails $thumbnailer): bool
    {
        if (! self::requested()) {
            return false;
        }

        if ($thumbnailer instanceof EncodesAvif && $thumbnailer->supportsAvif()) {
            return true;
        }

        if (! self::$reported) {
            self::$reported = true;

            Log::warning(sprintf(
                'wire-module-media.thumbnails.avif is on, but %s cannot write AVIF on this server, so only WebP copies are made. '.
                'GD writes AVIF only when PHP was built with libavif; bind a thumbnailer that implements %s to use another encoder.',
                $thumbnailer::class,
                EncodesAvif::class,
            ));
        }

        return false;
    }

    /**
     * Whether one of these copies has no AVIF twin yet — so a library that
     * turns AVIF on is filled in by the same backfill. Asked only where
     * {@see enabled()} said yes: a server that cannot write AVIF would
     * otherwise read every file again on every run, to make nothing.
     *
     * @param  array<int, int|string>  $keys  `tile`, `640w`, …
     */
    public static function missing(Media $media, array $keys): bool
    {
        return array_diff(array_map(strval(...), $keys), array_map(strval(...), array_keys($media->avif_variants ?? []))) !== [];
    }

    /**
     * The srcset of one file's AVIF copies — see {@see Media::avifSrcset()}.
     */
    public static function srcset(Media $media, ?string $size = null): ?string
    {
        $avif = $media->avif_variants ?? [];

        if ($avif === []) {
            return null;
        }

        $address = static fn (string $key): ?string => is_string($avif[$key] ?? null)
            ? app(MediaUrls::class)->address($media, $avif[$key], $key.'.avif')
            : null;

        // Widths beside widths: the `<source>` and the `<img>` are chosen
        // between by the same `sizes`.
        if ($media->widthSrcset($size) !== null) {
            $original = (int) ($media->width ?: max(array_map(intval(...), array_keys($media->responsive_variants ?? []))));
            $urls = [];

            foreach (ResponsiveWidths::capped(ResponsiveWidths::for($size), $original) as $width) {
                $urls[$width] = $address($width.'w');
            }

            return Srcset::fromWidths($urls);
        }

        $key = $size ?? 'tile';
        $names = array_keys($media->thumb_variants ?? []);
        $index = array_search($key, $names, true);
        $one = $address($key);
        $two = $index !== false && isset($names[$index + 1]) ? $address((string) $names[$index + 1]) : null;

        return match (true) {
            $one === null => null,
            $two === null => $one,
            default => $one.' 1x, '.$two.' 2x',
        };
    }

    /** Whether the configuration asks for AVIF — the switch arrives as a string from the environment. */
    public static function requested(): bool
    {
        return filter_var(config('wire-module-media.thumbnails.avif', false), FILTER_VALIDATE_BOOL);
    }

    /** The AVIF twin of a stored copy: the same path, `.avif` for its extension. */
    public static function pathFor(string $path): string
    {
        $dot = strrpos(basename($path), '.');

        return ($dot === false ? $path : substr($path, 0, strlen($path) - strlen(basename($path)) + $dot)).'.avif';
    }

    /**
     * Forget that the warning was given — for a test that asserts it is given.
     *
     * @internal
     */
    public static function forgetReport(): void
    {
        self::$reported = false;
    }
}
