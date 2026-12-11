<?php

declare(strict_types=1);

namespace NyonCode\WireCore\Foundation\Concerns;

use Closure;
use NyonCode\WireCore\Foundation\Support\Srcset;

/**
 * Shared display configuration for image surfaces (the ImageEntry infolist
 * component and the ImageColumn).
 *
 * Owns the source disk, a fallback URL, the circular / stacked layout flags and
 * the responsive pair — `srcset` and `sizes`, resolved per image through
 * {@see Srcset}. Deliberately excludes size and URL resolution: the
 * pixel-vs-scale size default and the per-surface URL ladder genuinely differ,
 * so those stay local.
 */
trait HasImageConfig
{
    protected ?string $disk = null;

    protected bool $circular = false;

    protected bool $stacked = false;

    protected ?string $defaultImageUrl = null;

    protected string|Closure|null $srcset = null;

    protected string|Closure|null $sizes = null;

    /** Set the storage disk the image path is resolved against. */
    public function disk(?string $disk): static
    {
        $this->disk = $disk;

        return $this;
    }

    /** Render the image as a circle instead of a rounded square. */
    public function circular(bool $condition = true): static
    {
        $this->circular = $condition;

        return $this;
    }

    public function isCircular(): bool
    {
        return $this->circular;
    }

    /** Overlap several images into a stacked avatar group. */
    public function stacked(bool $condition = true): static
    {
        $this->stacked = $condition;

        return $this;
    }

    public function isStacked(): bool
    {
        return $this->stacked;
    }

    /** Set the URL shown when the state has no image. */
    public function defaultImageUrl(?string $url): static
    {
        $this->defaultImageUrl = $url;

        return $this;
    }

    /** Offer the browser candidates — `url 640w, …` or `url 2x` — or a closure answering them per image. */
    public function srcset(string|Closure|null $srcset): static
    {
        $this->srcset = $srcset;

        return $this;
    }

    /** Say how wide the image is drawn, so a width srcset picks the right file — default `wire-core.images.sizes`. */
    public function sizes(string|Closure|null $sizes): static
    {
        $this->sizes = $sizes;

        return $this;
    }

    /**
     * The srcset for one image of the state, or null for none.
     *
     * A closure is asked once per image, with that image's own `$state` and the
     * `$record`, because a gallery's candidates differ from picture to picture.
     */
    public function getSrcset(mixed $state = null, mixed $record = null): ?string
    {
        $srcset = $this->evaluate($this->srcset, ['state' => $state, 'record' => $record]);

        return is_string($srcset) && trim($srcset) !== '' ? trim($srcset) : null;
    }

    /**
     * The `sizes` attribute to render beside that srcset — null for a density
     * srcset or none at all, the configured default when none was set.
     */
    public function getSizes(?string $srcset, mixed $record = null): ?string
    {
        $sizes = $this->evaluate($this->sizes, ['record' => $record]);

        return Srcset::sizesFor($srcset, is_string($sizes) ? $sizes : null);
    }

    public function getDisk(): ?string
    {
        return $this->disk;
    }

    public function getDefaultImageUrl(): ?string
    {
        return $this->defaultImageUrl;
    }
}
