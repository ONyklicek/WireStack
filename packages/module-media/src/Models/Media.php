<?php

declare(strict_types=1);

namespace NyonCode\WireModuleMedia\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Storage;
use NyonCode\WireCore\Core\Tenancy\Concerns\BelongsToTenant;
use NyonCode\WireCore\Core\Tenancy\Contracts\TogglesTenantScope;
use NyonCode\WireCore\Core\Tenancy\TenantScope;
use NyonCode\WireCore\Foundation\Enums\FileKind;
use NyonCode\WireCore\Foundation\Support\Srcset;
use NyonCode\WireModuleMedia\Actions\MakeThumbnail;
use NyonCode\WireModuleMedia\Routing\MediaRoutes;
use NyonCode\WireModuleMedia\Support\AvifVariants;
use NyonCode\WireModuleMedia\Support\MediaPicture;
use NyonCode\WireModuleMedia\Support\MediaTenancy;
use NyonCode\WireModuleMedia\Support\MediaUrls;
use NyonCode\WireModuleMedia\Support\ResponsiveWidths;
use NyonCode\WireModuleMedia\Support\Thumbnails;
use NyonCode\WireModuleMedia\Support\ThumbnailSizes;
use NyonCode\WireModuleMedia\ValueObjects\FocalPoint;

/**
 * One stored file.
 *
 * The row is the record and the file is the payload, and the two are kept
 * together on purpose: deleting the row deletes the file, because a library that
 * leaves orphans behind fills a disk nobody is looking at.
 *
 * Tenant-owned while `wire-core.tenancy` is on ({@see MediaTenancy}): every
 * query answers for the current tenant and a new file is attributed to it.
 */
class Media extends Model implements TogglesTenantScope
{
    use BelongsToTenant;

    protected $guarded = [];

    public function isTenantScoped(): bool
    {
        return app(MediaTenancy::class)->scoped();
    }

    public function getTable(): string
    {
        return (string) config('wire-module-media.table', 'wire_media');
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'size' => 'integer',
            'width' => 'integer',
            'height' => 'integer',
            'thumb_variants' => 'array',
            'responsive_variants' => 'array',
            'avif_variants' => 'array',
            'focal_x' => 'float',
            'focal_y' => 'float',
        ];
    }

    protected static function booted(): void
    {
        static::deleted(static function (self $media): void {
            // A crop of this file is a file in its own right — its own URL, its
            // own alt text, quite possibly its own uses — so it survives its
            // original and only loses the pointer back to it.
            //
            // The column says `nullOnDelete` as well, and this is not redundant:
            // SQLite enforces foreign keys only when the pragma is on, and an
            // application running on it would otherwise be left with a
            // derivative pointing at a row that is gone.
            //
            // Past the tenant scope: a crop is always cut inside its original's
            // tenant, and a delete run from the console — in no tenant — must
            // still reach it.
            self::query()->withoutGlobalScope(TenantScope::class)
                ->where('derived_from_id', $media->getKey())
                ->update(['derived_from_id' => null]);

            // Deliberately after the row is gone rather than before: a delete
            // that removes the file and then fails on the row leaves a record
            // pointing at nothing, which is the worse of the two half-states.
            $disk = Storage::disk($media->disk);

            $disk->delete($media->path);

            // The scaled copy goes too. It is not a file anybody uploaded and
            // nothing else points at it, so leaving it behind is litter that
            // only grows.
            if ($media->thumb_path !== null) {
                $disk->delete($media->thumb_path);
            }

            // And every other size of it. They are not files anybody uploaded
            // and nothing else points at them, so leaving them behind is litter
            // that only grows.
            foreach ([...($media->thumb_variants ?? []), ...($media->responsive_variants ?? []), ...($media->avif_variants ?? [])] as $variant) {
                if (is_string($variant) && $variant !== $media->thumb_path) {
                    $disk->delete($variant);
                }
            }
        });
    }

    /**
     * The folder this file is filed under, or none for the library root.
     *
     * @return BelongsTo<MediaFolder, $this>
     */
    /**
     * The file this one was cut from, when it was made in the editor.
     *
     * Nullable and usually null: most files are uploads. What it buys is that a
     * crop can be traced back to its original rather than being related to it
     * only by a name somebody typed — and that the panel can say so.
     */
    public function derivedFrom(): BelongsTo
    {
        return $this->belongsTo(self::class, 'derived_from_id');
    }

    /** @return HasMany<self, $this> */
    public function derivatives(): HasMany
    {
        return $this->hasMany(self::class, 'derived_from_id');
    }

    public function folder(): BelongsTo
    {
        return $this->belongsTo(MediaFolder::class, 'folder_id');
    }

    /**
     * File it somewhere else.
     *
     * Nothing on the disk moves. A folder is a row this points at, and rewriting
     * the path would change the URL of a file a published page already links to
     * — see {@see MediaFolder} for why that trade goes this way.
     */
    public function moveTo(?MediaFolder $folder): self
    {
        $this->update(['folder_id' => $folder?->id]);

        return $this;
    }

    /**
     * Change the name it is listed under.
     *
     * The *name*, not the path. Renaming the stored file would break every link
     * to it that already exists, and this library's rule is that the bytes under
     * a path never change meaning — a different file is a different row.
     */
    public function rename(string $name): self
    {
        $name = trim($name);

        if ($name !== '') {
            $this->update(['name' => $name]);
        }

        return $this;
    }

    /**
     * Where the file can be read.
     *
     * A disk an application publishes answers its own URL and the browser
     * fetches the file directly, which is the fastest thing that can happen. A
     * disk it does not publish has no such address: the answer is a temporary
     * URL where `wire-module-media.urls.temporary` is on and the disk can sign
     * one, and otherwise the module's route, which streams the file behind the
     * application's middleware, the Media policy and the tenant check. See
     * {@see MediaUrls} for the order and why.
     *
     * **"Published" is the disk's own `url` key, not what `Storage::url()`
     * says.** Laravel answers `/storage/{path}` for *any* local disk, whether or
     * not that address resolves: it is a convenience for the `public` disk and a
     * wrong guess for every other one, and taking it at its word is how a
     * private contract ends up linked from a page as though it were public.
     */
    public function url(): ?string
    {
        return app(MediaUrls::class)->address($this, (string) $this->path);
    }

    /**
     * The address the **editor** reads from: this module's own route.
     *
     * Not `url()`, and the difference is the whole reason this method exists. A
     * public bucket answers a cross-origin address, and a canvas that has drawn
     * a cross-origin image refuses `toBlob()` — after the person has finished
     * composing their crop. The route is same-origin whatever disk the row
     * names, so the editor works the same on `public` and on S3. See ADR 0035.
     *
     * Null where the route is switched off, and the editor then falls back to
     * `url()` and is offered only where that is same-origin anyway.
     */
    public function streamUrl(): ?string
    {
        return app(MediaUrls::class)->route($this, MediaRoutes::SHOW);
    }

    /** The download URL — the streamed route when there is one, else the file. */
    public function downloadUrl(): ?string
    {
        return app(MediaUrls::class)->route($this, MediaRoutes::DOWNLOAD) ?? $this->url();
    }

    /**
     * What a grid should show for this file.
     *
     * The scaled copy when there is one, the original otherwise — which is what
     * makes thumbnails optional everywhere rather than a second code path in
     * every view. A PDF, an SVG, a file uploaded before thumbnails existed and a
     * server built without GD all answer the same way they always did.
     */
    public function previewUrl(?string $size = null): ?string
    {
        $path = $this->thumbPathFor($size);

        if ($path === null) {
            return $this->url();
        }

        // Same rule as the original: a thumbnail of a private file is just as
        // private as the file, and the route names which size it is asked for.
        return app(MediaUrls::class)->address($this, $path, $size);
    }

    /**
     * The stored path of one named size, or the best thing there is.
     *
     * Falls back to the tile and then to nothing, so a library that has not
     * remade its thumbnails since the sizes were configured shows the copy it
     * has rather than a broken image.
     */
    public function thumbPathFor(?string $size = null): ?string
    {
        // `tile.avif`, `640w.avif` — the AVIF twin of a copy, where there is one.
        if ($size !== null && str_ends_with($size, '.avif')) {
            $size = substr($size, 0, -5);
            $twin = ($this->avif_variants ?? [])[$size] ?? null;

            if (is_string($twin)) {
                return $twin;
            }
        }

        $variants = $this->thumb_variants ?? [];

        if ($size !== null && isset($variants[$size]) && is_string($variants[$size])) {
            return $variants[$size];
        }

        // `640w` — one of the widths a width srcset offers.
        $widths = $this->responsive_variants ?? [];

        if ($size !== null && preg_match('/^(\d+)w$/', $size, $match) === 1 && is_string($widths[$match[1]] ?? null)) {
            return $widths[$match[1]];
        }

        return $this->thumb_path;
    }

    /**
     * A `srcset` in resolution descriptors: this size at 1×, the next one up at 2×.
     *
     * Deliberately `1x`/`2x` rather than width descriptors, which would need a
     * `sizes` attribute — and a `sizes` attribute is a guess about a layout this
     * model cannot see. Each surface asks for the size it actually draws, so the
     * only thing left to answer is a retina screen. A surface that does know
     * its layout asks {@see widthSrcset()} instead and says so in `sizes`.
     *
     * Null when there is nothing better to offer, and then the `src` alone is
     * the whole answer.
     */
    public function srcset(string $size): ?string
    {
        $variants = $this->thumb_variants ?? [];
        $sizes = array_keys($variants);
        $index = array_search($size, $sizes, true);

        if ($index === false || ! isset($sizes[$index + 1])) {
            return null;
        }

        $one = $this->previewUrl($size);
        $two = $this->previewUrl($sizes[$index + 1]);

        return $one === null || $two === null || $one === $two ? null : $one.' 1x, '.$two.' 2x';
    }

    /**
     * A `srcset` in width descriptors — `… 480w, … 960w, … 1440w` — for a
     * picture drawn at a width the page decides.
     *
     * The widths come from `thumbnails.responsive`: the list configured for
     * `$size` when there is one, the global list otherwise, each capped to the
     * original's own width ({@see ResponsiveWidths}). Only the copies that were
     * actually made are offered.
     *
     * Null when there are none — nothing configured, a file with no pixels, a
     * library not yet backfilled — and then {@see Srcset()} or the `src` alone
     * is the answer, exactly as before. Pair it with a `sizes` attribute: the
     * image entry, the image column and `<x-wire::file-thumb>` add the
     * configured default themselves.
     */
    public function widthSrcset(?string $size = null): ?string
    {
        $made = $this->responsive_variants ?? [];

        if ($made === []) {
            return null;
        }

        $widths = ResponsiveWidths::capped(ResponsiveWidths::for($size), (int) ($this->width ?: max(array_map(intval(...), array_keys($made)))));
        $urls = [];

        foreach ($widths as $width) {
            if (is_string($made[$width] ?? null)) {
                $urls[$width] = app(MediaUrls::class)->address($this, $made[$width], $width.'w');
            }
        }

        return Srcset::fromWidths($urls);
    }

    /**
     * The `srcset` of the AVIF twins, for a `<source type="image/avif">` in
     * front of the WebP `<img>` — or null where there are none.
     *
     * Shaped like the srcset it stands beside: widths where
     * {@see widthSrcset()} offers widths, so one `sizes` picks from both;
     * otherwise this size at `1x` and the next one up at `2x`, as
     * {@see Srcset()} does; otherwise this size alone.
     */
    public function avifSrcset(?string $size = null): ?string
    {
        return AvifVariants::srcset($this, $size);
    }

    /**
     * This file as a `<picture>`: an AVIF `<source>` where there are AVIF
     * copies, then the `<img>` with its WebP srcset, its dimensions, its
     * placeholder colour and the focal point as `object-position`.
     */
    public function picture(?string $size = null): MediaPicture
    {
        return MediaPicture::make($this)->size($size);
    }

    /** Where a crop of this picture is centred, or null where nobody chose. */
    public function focalPoint(): ?FocalPoint
    {
        return FocalPoint::fromColumns($this->focal_x, $this->focal_y);
    }

    /**
     * Choose where a crop of this picture is centred — null to forget it.
     *
     * The copies cut to a fixed box are remade around the new point, inline or
     * on the queue as every thumbnail is ({@see Thumbnails}); nothing else is
     * touched — the original, its address and the scaled copies stay as they were.
     */
    public function setFocalPoint(?FocalPoint $point): self
    {
        $this->update(['focal_x' => $point?->x, 'focal_y' => $point?->y]);

        if (ThumbnailSizes::boxes() !== [] && $this->thumb_variants !== null) {
            Thumbnails::make($this, force: true, only: MakeThumbnail::CROPS);
        }

        return $this;
    }

    /** `30% 70%` for CSS `object-position`, or null where no point was set and the centre is right. */
    public function objectPosition(): ?string
    {
        return $this->focalPoint()?->objectPosition();
    }

    /**
     * The text a screen reader is given for this file.
     *
     * Falls back to the name, because an image inserted into a page with no alt
     * at all is worse than one described by its file name — and the file name is
     * at least what the person who uploaded it called it.
     */
    public function altText(): string
    {
        $alt = trim((string) $this->alt);

        return $alt !== '' ? $alt : (string) $this->name;
    }

    /** `1920 × 1080`, or nothing at all for a file that has no pixels. */
    public function dimensions(): ?string
    {
        return $this->width && $this->height ? $this->width.' × '.$this->height : null;
    }

    /**
     * What this file is, as a family: an image, a spreadsheet, an archive.
     *
     * The vocabulary lives in `wire-core` rather than here because two packages
     * ask the question — the library's own screens and the file upload field —
     * and a second copy of it would answer differently within a release. See
     * ADR 0033.
     */
    public function kind(): FileKind
    {
        return FileKind::for($this->mime_type, $this->name);
    }

    /**
     * Whether there are pixels worth previewing.
     *
     * Derived from {@see self::kind()} rather than matched on the mime type a
     * second time: half this model's callers want the family and half want this
     * question, and the two must not be able to disagree — a row whose kind is
     * `Image` and whose `isImage()` is false is a tile that shows a card next to
     * a detail panel showing a photograph.
     */
    public function isImage(): bool
    {
        return $this->kind()->isImage();
    }

    /** A size a person reads, rather than a number of bytes. */
    public function humanSize(): string
    {
        $bytes = max(0, (int) $this->size);
        $units = ['B', 'kB', 'MB', 'GB'];
        $power = $bytes > 0 ? (int) min(floor(log($bytes, 1024)), count($units) - 1) : 0;

        return round($bytes / (1024 ** $power), $power === 0 ? 0 : 1).' '.$units[$power];
    }
}
