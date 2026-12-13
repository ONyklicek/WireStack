<?php

declare(strict_types=1);

namespace NyonCode\WireModuleMedia\Support;

use Illuminate\Contracts\Support\Htmlable;
use NyonCode\WireCore\Foundation\Support\Srcset;
use NyonCode\WireModuleMedia\Models\Media;
use Stringable;

/**
 * One file as a `<picture>`, for a page of your own.
 *
 * ```blade
 * {{ $media->picture('preview')->sizes('(min-width: 1024px) 50vw, 100vw')->class('h-64 w-full object-cover') }}
 * ```
 *
 * What it renders, in order:
 *
 *  1. `<source type="image/avif">` — only where AVIF copies were made
 *     ({@see Media::avifSrcset()}). First, because a browser takes the first
 *     source whose type it understands and AVIF is the smaller file.
 *  2. `<img>` — the WebP copies: `src` is {@see Media::previewUrl()}, `srcset`
 *     the width one where widths were made and the `1x`/`2x` one otherwise,
 *     with `sizes` beside widths only ({@see Srcset::sizesFor()}). The stored
 *     `width` and `height`, the average colour as a background while the file
 *     loads, and — where a focal point was set — `object-position`, so
 *     `object-fit: cover` in any box keeps the point in view.
 *
 * Nothing at all for a file with no address. The markup is a published view,
 * `wire-module-media::picture`.
 */
final class MediaPicture implements Htmlable, Stringable
{
    private ?string $size = null;

    private ?string $sizes = null;

    private ?string $alt = null;

    private ?string $class = null;

    private string $loading = 'lazy';

    private function __construct(private readonly Media $media) {}

    public static function make(Media $media): self
    {
        return new self($media);
    }

    /** Draw this named size — `row`, `tile`, `preview`, a box of your own; null for the tile. */
    public function size(?string $size): static
    {
        $this->size = $size;

        return $this;
    }

    /** How wide the picture is drawn, for a width srcset — default `wire-core.images.sizes`. */
    public function sizes(?string $sizes): static
    {
        $this->sizes = $sizes;

        return $this;
    }

    /** The alt text — default the file's own ({@see Media::altText()}). */
    public function alt(?string $alt): static
    {
        $this->alt = $alt;

        return $this;
    }

    /** Classes for the `<img>` — `object-cover` and a box is where the focal point shows. */
    public function class(?string $class): static
    {
        $this->class = $class;

        return $this;
    }

    /** Load it at once rather than lazily — for the picture at the top of a page. */
    public function eager(bool $eager = true): static
    {
        $this->loading = $eager ? 'eager' : 'lazy';

        return $this;
    }

    /**
     * What the view draws, resolved here rather than in the template.
     *
     * @return array<string, mixed>|null Null for a file with no address.
     */
    public function data(): ?array
    {
        $src = $this->media->previewUrl($this->size);

        if ($src === null) {
            return null;
        }

        $srcset = $this->media->widthSrcset($this->size) ?? ($this->size === null ? null : $this->media->srcset($this->size));
        $avif = $this->media->avifSrcset($this->size);
        $sizes = Srcset::sizesFor($srcset, $this->sizes);
        $position = $this->media->objectPosition();
        $placeholder = $this->media->placeholder;

        return [
            'src' => $src,
            'srcset' => $srcset,
            'sizes' => $sizes,
            'avif' => $avif,
            // A width srcset beside widths, by the same rule as the `<img>`.
            'avifSizes' => Srcset::sizesFor($avif, $this->sizes),
            'alt' => $this->alt ?? $this->media->altText(),
            'class' => $this->class,
            'width' => $this->media->width,
            'height' => $this->media->height,
            'loading' => $this->loading,
            'style' => implode(' ', array_filter([
                $position === null ? null : 'object-position: '.$position.';',
                is_string($placeholder) && preg_match('/^#[0-9a-f]{3,8}$/i', $placeholder) === 1 ? 'background-color: '.$placeholder.';' : null,
            ])),
        ];
    }

    public function toHtml(): string
    {
        $data = $this->data();

        return $data === null ? '' : view('wire-module-media::picture', $data)->render();
    }

    public function __toString(): string
    {
        return $this->toHtml();
    }
}
