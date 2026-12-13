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
use NyonCode\WireModuleMedia\Support\AvifVariants;
use NyonCode\WireModuleMedia\Support\DiskFiles;
use NyonCode\WireModuleMedia\Support\ResponsiveWidths;
use NyonCode\WireModuleMedia\Support\StoredFileFacts;
use NyonCode\WireModuleMedia\Support\ThumbnailSizes;
use NyonCode\WireModuleMedia\Support\VariantWriter;
use NyonCode\WireModuleMedia\ValueObjects\CropBox;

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
 * **Boxes and AVIF.** A size configured as a box is cut around the file's
 * focal point ({@see CropBox}); with `thumbnails.avif` on and an encoder that
 * can, every copy gets an AVIF twin, listed in `avif_variants`
 * ({@see AvifVariants}).
 *
 * **Retry-safe.** Copies are written first and the row last, every write
 * overwrites, and a copy the row already lists is kept unless `$force` — so a
 * run that died half-way is finished by the next one, not doubled.
 */
final readonly class MakeThumbnail
{
    /** `$only` that fills in the widths and leaves the named sizes alone. */
    public const WIDTHS = '@widths';

    /** `$only` that remakes the fixed-box sizes — what a moved focal point changes. */
    public const CROPS = '@crops';

    private VariantWriter $writer;

    public function __construct(private MakesThumbnails $thumbnailer, private DiskFiles $files = new DiskFiles)
    {
        $this->writer = new VariantWriter($thumbnailer, $files);
    }

    /**
     * @param  bool  $force  Remake copies that already exist — what the backfill
     *                       command passes when the configured sizes have changed.
     * @param  string|null  $only  One named size, {@see WIDTHS} or {@see CROPS}; null for everything.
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
        $avif = AvifVariants::enabled($this->thumbnailer);
        $existing = $media->thumb_variants ?? [];
        $hadAvif = $media->avif_variants ?? [];
        [$made, $avifs, $fresh] = [[], [], []];
        [$width, $height] = $media->width && $media->height ? [(int) $media->width, (int) $media->height] : StoredFileFacts::dimensions($source);
        $boxes = ThumbnailSizes::boxes();

        // `--size=preview` on the backfill: fill in one name that was added to
        // the config later, without remaking the ones that already exist.
        $sizes = match ($only) {
            null => self::sizes(),
            self::WIDTHS => [],
            self::CROPS => array_intersect_key(self::sizes(), $boxes),
            default => array_intersect_key(self::sizes(), [$only => true]),
        };

        foreach ($sizes as $name => $max) {
            // A box is cut around the focal point, and needs the picture's own
            // size to know where that is; without one it is a scaled copy.
            $box = isset($boxes[$name]) && $width && $height
                ? CropBox::around((int) $width, (int) $height, $boxes[$name][0] / $boxes[$name][1], $media->focalPoint())
                : null;

            $pair = $this->writer->pair($storage, $source, $scratch, (string) $name, self::pathFor($media, (string) $name), $box === null ? $max : $boxes[$name][0], $box, $force ? null : ($existing[$name] ?? null), $hadAvif[$name] ?? null, $avif, $visibility);
            self::collect((string) $name, $pair, $made, $avifs, $fresh);
        }

        $inPlay = $only === null || $only === self::WIDTHS;
        $current = $media->responsive_variants ?? [];
        $widths = [];

        // The contract speaks in longest edges; a portrait picture's longest
        // edge is its height, scaled by the same factor.
        foreach ($inPlay ? ResponsiveWidths::capped(ResponsiveWidths::all(), (int) $width) : [] as $target) {
            $max = (int) max($target, round($target * (int) $height / max(1, (int) $width)));
            $pair = $this->writer->pair($storage, $source, $scratch, $target.'w', self::pathForWidth($media, $target), $max, null, $force ? null : ($current[$target] ?? null), $hadAvif[$target.'w'] ?? null, $avif, $visibility);
            self::collect($target.'w', $pair, $widths, $avifs, $fresh);
        }

        $widths = array_combine(array_map(intval(...), array_keys($widths)), $widths);

        if ($made === [] && $widths === []) {
            return false;
        }

        $variants = [...$existing, ...$made];

        // Every key this run handled is replaced by what it made, so a copy
        // remade without its AVIF twin — AVIF since switched off — loses it.
        $handled = [...array_map(strval(...), array_keys($sizes)), ...array_map(static fn (int|string $w): string => $w.'w', $inPlay ? [...array_keys($current), ...array_keys($widths)] : [])];
        $avifVariants = [...array_diff_key($hadAvif, array_flip($handled)), ...$avifs];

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
            // Kept through a re-crop: the colour is the whole picture's, not a box's.
            'placeholder' => $media->placeholder !== null && (! $force || $only === self::CROPS) ? $media->placeholder : StoredFileFacts::averageColour($fresh[0] ?? $source),
            // Only where widths are in play, so a library that never configured
            // any never writes the column — or needs it migrated.
            'responsive_variants' => ! $inPlay || ($widths === [] && $current === []) ? false : ($widths === [] ? null : $widths),
            // The same for AVIF: never written by a library that never had any.
            'avif_variants' => ! $avif && $hadAvif === [] ? false : ($avifVariants === [] ? null : $avifVariants),
            // Measured from the copy when the upload could not be — an S3 file
            // stored before this read originals through the stream.
            'width' => $media->width ?? $width,
            'height' => $media->height ?? $height,
        ], static fn (mixed $value): bool => $value !== false));

        // Copies nobody asks for any more, removed once the row stops naming
        // them — never before, or a page rendered in between shows a hole.
        foreach (array_unique([...($inPlay ? array_diff($current, $widths) : []), ...array_diff($hadAvif, $avifVariants)]) as $stale) {
            $storage->delete($stale);
        }

        return true;
    }

    /**
     * @param  array{webp: string|null, avif: string|null, local: string|null}  $pair
     * @param  array<string, string>  $made
     * @param  array<string, string>  $avifs
     * @param  array<int, string>  $fresh
     */
    private static function collect(string $key, array $pair, array &$made, array &$avifs, array &$fresh): void
    {
        if ($pair['webp'] !== null) {
            $made[$key] = $pair['webp'];
        }

        if ($pair['avif'] !== null) {
            $avifs[$key] = $pair['avif'];
        }

        if ($pair['local'] !== null) {
            $fresh[] = $pair['local'];
        }
    }

    /** Whether the row is missing what `$only` asks for. */
    private function lacks(Media $media, ?string $only): bool
    {
        $widths = array_map(static fn (int|string $w): string => $w.'w', array_keys($media->responsive_variants ?? []));
        $avif = $only !== self::CROPS && AvifVariants::enabled($this->thumbnailer);

        return match ($only) {
            null => $media->thumb_path === null || $this->missesWidths($media)
                || ($avif && AvifVariants::missing($media, [...array_keys($media->thumb_variants ?? []), ...$widths])),
            self::WIDTHS => $this->missesWidths($media) || ($avif && AvifVariants::missing($media, $widths)),
            self::CROPS => ThumbnailSizes::boxes() !== [],
            default => ! isset(($media->thumb_variants ?? [])[$only]) || ($avif && AvifVariants::missing($media, [$only])),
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

    /**
     * The sizes to make, by name, by their longest edge — see
     * {@see ThumbnailSizes} for the two shapes an entry may take.
     *
     * @return array<string, int>
     */
    public static function sizes(): array
    {
        return ThumbnailSizes::edges();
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
