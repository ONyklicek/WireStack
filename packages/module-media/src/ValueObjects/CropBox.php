<?php

declare(strict_types=1);

namespace NyonCode\WireModuleMedia\ValueObjects;

/**
 * The rectangle of the original a fixed-ratio copy is cut from, in pixels.
 *
 * **As large as the ratio allows, centred on the focal point, clamped to the
 * picture.** A 16:9 box cut from a 4:3 photograph keeps its full width and
 * loses height; the box is moved so the focal point sits in its middle, and
 * then pushed back inside the picture where the middle would put an edge
 * outside it — a point near the top edge gives a box flush with the top rather
 * than one hanging over it. So the point is always inside the copy, and
 * centred whenever the picture leaves room for it to be.
 */
final readonly class CropBox
{
    public function __construct(
        public int $x,
        public int $y,
        public int $width,
        public int $height,
    ) {}

    /**
     * The largest `$ratio` (width ÷ height) rectangle inside a `$width` × `$height`
     * picture, centred on `$focal` — the picture's centre when null.
     */
    public static function around(int $width, int $height, float $ratio, ?FocalPoint $focal = null): self
    {
        $width = max(1, $width);
        $height = max(1, $height);
        $ratio = $ratio > 0 ? $ratio : $width / $height;
        $focal ??= FocalPoint::centre();

        // Wider than the box: keep the height, trim the sides. Otherwise keep
        // the width and trim the top and bottom.
        [$cropWidth, $cropHeight] = $width / $height > $ratio
            ? [min($width, max(1, (int) round($height * $ratio))), $height]
            : [$width, min($height, max(1, (int) round($width / $ratio)))];

        return new self(
            self::clamp((int) round($focal->x * $width - $cropWidth / 2), $width - $cropWidth),
            self::clamp((int) round($focal->y * $height - $cropHeight / 2), $height - $cropHeight),
            $cropWidth,
            $cropHeight,
        );
    }

    /** The box's own ratio — what a copy cut from it keeps. */
    public function ratio(): float
    {
        return $this->width / max(1, $this->height);
    }

    private static function clamp(int $offset, int $max): int
    {
        return max(0, min($offset, max(0, $max)));
    }
}
