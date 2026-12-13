<?php

declare(strict_types=1);

namespace NyonCode\WireModuleMedia\Contracts;

/**
 * A thumbnailer that can write AVIF as well as WebP.
 *
 * Whether it can is a fact about the *server* — GD built with libavif, an
 * Imagick with an AVIF delegate — so it is asked at run time rather than
 * assumed. A thumbnailer that does not implement this is taken to write WebP
 * only, and AVIF copies are skipped.
 *
 * Answering true promises that {@see MakesThumbnails::make()} and
 * {@see CropsThumbnails::crop()} write AVIF to a destination ending in `.avif`.
 */
interface EncodesAvif
{
    public function supportsAvif(): bool;
}
