<?php

declare(strict_types=1);

namespace NyonCode\WireCore\Infolists\Components;

use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use NyonCode\WireCore\Foundation\Concerns\HasImageConfig;

/**
 * Image entry — renders the state as one or more images (avatars, thumbnails).
 *
 * Absolute/data URLs are used verbatim; relative paths are resolved through the
 * configured `disk()`. Array states render as a (optionally stacked) gallery.
 */
class ImageEntry extends Entry
{
    use HasImageConfig;

    protected int $imageSize = 40;

    /** Set the rendered image edge length in pixels (default 40). */
    public function imageSize(int $size): static
    {
        $this->imageSize = $size;

        return $this;
    }

    public function getImageSize(): int
    {
        return $this->imageSize;
    }

    /**
     * Resolved image URLs for the state.
     *
     * @return array<int, string>
     */
    public function getImageUrls(): array
    {
        return array_column($this->getImageSources(), 'url');
    }

    /**
     * Each image to draw: its URL, and its `srcset` and `sizes` when it has
     * them ({@see srcset()}, {@see sizes()}).
     *
     * The fallback image takes no srcset: the candidates describe the record's
     * own picture, and the placeholder is not it.
     *
     * @return array<int, array{url: string, srcset: string|null, sizes: string|null}>
     */
    public function getImageSources(): array
    {
        $state = $this->getState();

        $values = is_iterable($state)
            ? (is_array($state) ? $state : iterator_to_array($state))
            : ($state === null || $state === '' ? [] : [$state]);

        $sources = [];

        foreach ($values as $value) {
            $url = $this->resolveUrl($value);

            if ($url === null) {
                continue;
            }

            $srcset = is_string($value) && $value !== '' ? $this->getSrcset($value, $this->record) : null;

            $sources[] = ['url' => $url, 'srcset' => $srcset, 'sizes' => $this->getSizes($srcset, $this->record)];
        }

        if ($sources === [] && $this->defaultImageUrl !== null) {
            $sources[] = ['url' => $this->defaultImageUrl, 'srcset' => null, 'sizes' => null];
        }

        return $sources;
    }

    private function resolveUrl(mixed $value): ?string
    {
        if (! is_string($value) || $value === '') {
            return $this->defaultImageUrl;
        }

        if (Str::startsWith($value, ['http://', 'https://', 'data:', '//', '/'])) {
            return $value;
        }

        if ($this->disk !== null) {
            /** @var FilesystemAdapter $diskInstance */
            $diskInstance = Storage::disk($this->disk);

            return $diskInstance->url($value);
        }

        return $value;
    }

    protected function viewName(): string
    {
        return 'wire-core::infolists.entries.image';
    }
}
