<?php

declare(strict_types=1);

namespace NyonCode\WireModuleMedia\ValueObjects;

use NyonCode\WireModuleMedia\Exceptions\FocalPointException;

/**
 * The part of a picture that must survive a crop: a face, a product, a logo.
 *
 * Two fractions of the picture rather than two pixel counts, so the point means
 * the same thing on the original, on every scaled copy and on a crop of any
 * width — `0.5, 0.5` is the centre whatever size the picture is drawn at, and
 * it is also what CSS's own `object-position` defaults to.
 */
final readonly class FocalPoint
{
    /**
     * @throws FocalPointException when either coordinate lies outside 0–1
     */
    public function __construct(public float $x, public float $y)
    {
        foreach (['x' => $x, 'y' => $y] as $axis => $value) {
            if (! is_finite($value) || $value < 0.0 || $value > 1.0) {
                throw FocalPointException::outOfRange($axis, $value);
            }
        }
    }

    /** The middle of the picture — where a crop is centred when nobody chose. */
    public static function centre(): self
    {
        return new self(0.5, 0.5);
    }

    /**
     * The point two stored columns describe, or null when either is empty.
     *
     * Half a point is no point: a row with an `x` and no `y` is treated as one
     * nobody set, rather than guessed at.
     */
    public static function fromColumns(mixed $x, mixed $y): ?self
    {
        if (! is_numeric($x) || ! is_numeric($y)) {
            return null;
        }

        return new self((float) $x, (float) $y);
    }

    /** `30% 70%` — what CSS `object-position` takes, so `object-fit: cover` keeps the point in view. */
    public function objectPosition(): string
    {
        return self::percent($this->x).' '.self::percent($this->y);
    }

    /** @return array{x: float, y: float} */
    public function toArray(): array
    {
        return ['x' => $this->x, 'y' => $this->y];
    }

    private static function percent(float $fraction): string
    {
        return rtrim(rtrim(number_format($fraction * 100, 2, '.', ''), '0'), '.').'%';
    }
}
