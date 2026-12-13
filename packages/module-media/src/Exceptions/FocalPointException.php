<?php

declare(strict_types=1);

namespace NyonCode\WireModuleMedia\Exceptions;

use InvalidArgumentException;
use NyonCode\WireCore\Foundation\Contracts\WireException;

/**
 * A focal point that is not a point on the picture.
 *
 * A bad argument rather than a bad state, so `InvalidArgumentException` is the
 * base: the coordinates are fractions of the picture's width and height, and
 * anything outside 0–1 names a place the picture does not have.
 */
final class FocalPointException extends InvalidArgumentException implements WireException
{
    public function __construct(string $message, public readonly ?string $axis = null, public readonly ?float $value = null)
    {
        parent::__construct($message);
    }

    public static function outOfRange(string $axis, float $value): self
    {
        // NAN and INF are named rather than converted: PHP 8.5 warns when a
        // NAN is coerced, and the warning would replace this exception.
        $shown = match (true) {
            is_nan($value) => 'NaN',
            is_infinite($value) => ($value > 0 ? '' : '-').'infinity',
            default => (string) $value,
        };

        return new self(
            "A focal point's {$axis} must lie between 0 and 1, and {$shown} does not. ".
            'Both coordinates are fractions of the picture — 0 is the left or top edge, 1 the right or bottom one.',
            $axis,
            $value,
        );
    }
}
