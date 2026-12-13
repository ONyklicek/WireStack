<?php

declare(strict_types=1);

namespace NyonCode\WireModuleMedia\Contracts;

use NyonCode\WireModuleMedia\ValueObjects\CropBox;

/**
 * Something that can cut a fixed-ratio copy out of an image.
 *
 * A capability of its own beside {@see MakesThumbnails}, so a thumbnailer an
 * application bound before this existed keeps compiling and keeps working: a
 * size with a fixed box is then made as an ordinary scaled copy, and a view
 * drawing it with `object-fit: cover` and the focal point's
 * `object-position` still keeps the point in frame.
 *
 * The same rule as the contract beside it: answer false, never throw.
 */
interface CropsThumbnails
{
    /**
     * Write the `$box` of `$source` to `$destination`, scaled to `$width`
     * pixels wide with the box's ratio kept — never wider than the box itself.
     *
     * The format is the destination's extension, as for {@see MakesThumbnails::make()}.
     *
     * @return bool Whether a file now exists at `$destination`.
     */
    public function crop(string $source, string $destination, CropBox $box, int $width): bool;
}
