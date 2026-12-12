<?php

declare(strict_types=1);

namespace NyonCode\WireModuleMedia\Actions;

use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use League\Flysystem\FilesystemException;
use NyonCode\WireModuleMedia\Contracts\MakesThumbnails;
use NyonCode\WireModuleMedia\Exceptions\MediaException;
use NyonCode\WireModuleMedia\Models\Media;
use NyonCode\WireModuleMedia\Support\DiskFiles;
use NyonCode\WireModuleMedia\Support\ResponsiveWidths;
use NyonCode\WireModuleMedia\Support\StoredFileFacts;

/**
 * Give one file its scaled copies, if it can have them.
 *
 * Needed twice: when a file arrives ({@see StoreUpload}), and for every file
 * that arrived before — what `php artisan wire-module-media:thumbnails` walks.
 * Two families of copy come from one read of the original: the **named sizes**
 * (`row`, `tile`, `preview` — the longest edge each surface draws) and, when
 * `thumbnails.responsive` lists any, the **widths** of a width srcset
 * ({@see ResponsiveWidths}).
 *
 * **Any disk.** The original is read through the disk's stream into a temporary
 * file, resized there, and every copy is written back through the disk with its
 * content type and the original's visibility ({@see DiskFiles}). Nothing here
 * asks a disk for a local path.
 *
 * **It never fails the thing that called it.** Thumbnails switched off, a file
 * with no pixels, a server without GD, a file the disk does not have — each is
 * a false, and every view falls back to the original. A disk that fails mid-way
 * is reported and answered false too, except through {@see orFail()}, which a
 * queued job uses so it can try again.
 *
 * **Retry-safe.** Copies are written first and the row last, every write
 * overwrites, and a copy the row already lists is kept unless `$force` — so a
 * run that died half-way is finished by the next one, not doubled.
 */
final readonly class MakeThumbnail
{
    /** `$only` that fills in the widths and leaves the named sizes alone. */
    public const WIDTHS = '@widths';

    public function __construct(private MakesThumbnails $thumbnailer, private DiskFiles $files = new DiskFiles) {}

    /**
     * @param  bool  $force  Remake copies that already exist — what the backfill
     *                       command passes when the configured sizes have changed.
     * @param  string|null  $only  One named size, or {@see WIDTHS}; null for everything.
     */
    public function __invoke(Media $media, bool $force = false, ?string $only = null): bool
    {
        try {
            return $this->orFail($media, $force, $only);
        } catch (FilesystemException|MediaException $e) {
            // Reported, not raised: an upload must not fail because a disk
            // hiccuped while making its preview. The backfill finishes it.
            report($e);

            return false;
        }
    }

    /**
     * The same, except that a disk which fails is an exception rather than
     * false — the difference between "cannot have one" and "try again".
     *
     * @throws MediaException when the disk will not give up the original or take a copy
     * @throws FilesystemException when a disk configured to throw does so
     */
    public function orFail(Media $media, bool $force = false, ?string $only = null): bool
    {
        if (! config('wire-module-media.thumbnails.enabled', true)) {
            return false;
        }

        // Nothing missing, so nothing is read — what makes a re-run over a
        // bucket of fifty thousand files cheap. A size, or the widths, asked
        // for by name and already there is a yes; "everything" already there
        // is the no it always was.
        if (! $force && ! $this->lacks($media, $only)) {
            return $only !== null;
        }

        if (! $this->thumbnailer->supports((string) $media->mime_type)) {
            return false;
        }

        $storage = Storage::disk((string) $media->disk);

        // A row that outlived its file: nothing to read, nothing to retry.
        if (! $storage->exists((string) $media->path)) {
            return false;
        }

        return $this->files->withLocalCopy(
            $storage,
            (string) $media->path,
            fn (string $source, string $scratch): bool => $this->makeFrom($media, $storage, $source, $scratch, $force, $only),
        );
    }

    private function makeFrom(Media $media, Filesystem $storage, string $source, string $scratch, bool $force, ?string $only): bool
    {
        $visibility = $this->files->visibilityFor($storage, (string) $media->path);
        $existing = $media->thumb_variants ?? [];
        $made = [];
        $fresh = [];

        // `--size=preview` on the backfill: fill in one name that was added to
        // the config later, without remaking the ones that already exist.
        $sizes = $only === self::WIDTHS ? [] : self::sizes();
        $sizes = $only === null || $only === self::WIDTHS ? $sizes : array_intersect_key($sizes, [$only => true]);

        foreach ($sizes as $name => $max) {
            if (! $force && isset($existing[$name])) {
                $made[$name] = $existing[$name];

                continue;
            }

            $local = $scratch.'/'.$name.'.webp';

            if ($this->write($storage, $source, $local, self::pathFor($media, $name), $max, $visibility)) {
                $made[$name] = self::pathFor($media, $name);
                $fresh[] = $local;
            }
        }

        $inPlay = $only === null || $only === self::WIDTHS;
        [$width, $height] = $media->width && $media->height ? [(int) $media->width, (int) $media->height] : StoredFileFacts::dimensions($source);
        $current = $media->responsive_variants ?? [];
        $widths = $inPlay ? $this->makeWidths($media, $storage, $source, $scratch, (int) $width, (int) $height, $force, $visibility, $fresh) : [];

        if ($made === [] && $widths === []) {
            return false;
        }

        $variants = [...$existing, ...$made];

        // Written last, and only on success: a row pointing at a thumbnail that
        // was never made is a broken image in every grid, which is worse than
        // the full-size original this was meant to avoid.
        //
        // `thumb_path` keeps holding the tile. Every view that predates variants
        // reads it, and a library that upgrades has to render before it has
        // remade anything.
        $media->update(array_filter([
            'thumb_path' => $variants['tile'] ?? $media->thumb_path ?? (reset($variants) ?: null),
            'thumb_variants' => $variants === [] ? $media->thumb_variants : $variants,
            'placeholder' => $media->placeholder !== null && ! $force ? $media->placeholder : StoredFileFacts::averageColour($fresh[0] ?? $source),
            // Only where widths are in play, so a library that never configured
            // any never writes the column — or needs it migrated.
            'responsive_variants' => ! $inPlay || ($widths === [] && $current === []) ? false : ($widths === [] ? null : $widths),
            // Measured from the copy when the upload could not be — an S3 file
            // stored before this read originals through the stream.
            'width' => $media->width ?? $width,
            'height' => $media->height ?? $height,
        ], static fn (mixed $value): bool => $value !== false));

        // Widths nobody asks for any more, removed once the row stops naming
        // them — never before, or a page rendered in between shows a hole.
        foreach ($inPlay ? array_diff($current, $widths) : [] as $stale) {
            $storage->delete($stale);
        }

        return true;
    }

    /**
     * Make the configured widths, capped to the original's, keeping those the
     * row already lists.
     *
     * @param  array<int, string>  $fresh  Local copies written in this run, appended to.
     * @return array<int, string> `[640 => 'thumbnails/x-640w.webp', …]`
     */
    private function makeWidths(Media $media, Filesystem $storage, string $source, string $scratch, int $width, int $height, bool $force, ?string $visibility, array &$fresh): array
    {
        $current = $media->responsive_variants ?? [];
        $made = [];

        foreach (ResponsiveWidths::capped(ResponsiveWidths::all(), $width) as $target) {
            if (! $force && isset($current[$target])) {
                $made[$target] = $current[$target];

                continue;
            }

            // The contract speaks in longest edges; a portrait picture's
            // longest edge is its height, scaled by the same factor.
            $max = (int) max($target, round($target * $height / max(1, $width)));
            $local = $scratch.'/'.$target.'w.webp';

            if ($this->write($storage, $source, $local, self::pathForWidth($media, $target), $max, $visibility)) {
                $made[$target] = self::pathForWidth($media, $target);
                $fresh[] = $local;
            }
        }

        return $made;
    }

    /** Whether the row is missing what `$only` asks for. */
    private function lacks(Media $media, ?string $only): bool
    {
        return match ($only) {
            null => $media->thumb_path === null || $this->missesWidths($media),
            self::WIDTHS => $this->missesWidths($media),
            default => ! isset(($media->thumb_variants ?? [])[$only]),
        };
    }

    /** Whether widths are configured that this row does not have yet. */
    private function missesWidths(Media $media): bool
    {
        $wanted = ResponsiveWidths::all();

        if ($wanted === []) {
            return false;
        }

        // Not measured yet (an S3 upload from before): the only way to know is to look.
        if (! $media->width) {
            return true;
        }

        $have = array_keys($media->responsive_variants ?? []);

        return array_diff(ResponsiveWidths::capped($wanted, (int) $media->width), array_map(intval(...), $have)) !== [];
    }

    /** Resize into a local file, then write it to the disk; false when the thumbnailer made nothing. */
    private function write(Filesystem $storage, string $source, string $local, string $relative, int $max, ?string $visibility): bool
    {
        if (! $this->thumbnailer->make($source, $local, $max) || ! is_file($local)) {
            return false;
        }

        // What the copy is, read from the copy: GD writes WebP, and a
        // thumbnailer bound in its place may not.
        $type = @mime_content_type($local);

        $this->files->put($storage, $relative, $local, is_string($type) && str_starts_with($type, 'image/') ? $type : 'image/webp', $visibility);

        return true;
    }

    /**
     * The sizes to make, by name.
     *
     * A config published before variants existed names one `width`, and the
     * honest reading of it is "this is the tile" — so it becomes exactly that
     * rather than turning an upgrade into a library with no thumbnails.
     *
     * @return array<string, int>
     */
    public static function sizes(): array
    {
        $configured = config('wire-module-media.thumbnails.sizes');
        $sizes = is_array($configured) ? $configured : [];

        // `width` names the tile and always has. Keeping that knob meaningful is
        // what makes this an addition rather than a rename: a published config
        // or an env var that sets it goes on doing exactly what it did.
        $sizes['tile'] = config('wire-module-media.thumbnails.width', 400);

        $sizes = array_map(intval(...), array_filter($sizes, static fn ($max): bool => (int) $max > 0));

        // Ascending, so "the next size up" is a fact about the array rather than
        // about the order somebody happened to write the config in — which is
        // what `Media::srcset()` reads.
        asort($sizes);

        return $sizes;
    }

    /** Where one named copy of one file lives, on the same disk as the original. */
    public static function pathFor(Media $media, string $size): string
    {
        $directory = trim((string) config('wire-module-media.thumbnails.directory', 'thumbnails'), '/');
        $base = Str::beforeLast(basename((string) $media->path), '.');

        // The tile keeps the name it has always had, so an upgrade does not
        // orphan every thumbnail already on the disk.
        return $size === 'tile'
            ? $directory.'/'.$base.'.webp'
            : $directory.'/'.$base.'-'.$size.'.webp';
    }

    /** Where one width of one file lives, beside its named sizes. */
    public static function pathForWidth(Media $media, int $width): string
    {
        $directory = trim((string) config('wire-module-media.thumbnails.directory', 'thumbnails'), '/');

        return $directory.'/'.Str::beforeLast(basename((string) $media->path), '.').'-'.$width.'w.webp';
    }
}
