<?php

declare(strict_types=1);

namespace NyonCode\WireCore\Exceptions;

use InvalidArgumentException;
use NyonCode\WireCore\Foundation\Contracts\WireException;

/**
 * Thrown when markup asks for a stylesheet class its package does not declare.
 *
 * A name nobody declared would render with no style at all once the application
 * imports the stylesheet, and as an empty class before that — so the mistake is
 * refused where it is made, in the view that spelled the name.
 */
final class StylesheetException extends InvalidArgumentException implements WireException
{
    public static function unknownClass(string $name): self
    {
        return new self(
            "[{$name}] is not a declared stylesheet class. Add it to the package's classes map "
            .'(CoreClasses::MAP, TableClasses::MAP) and regenerate its stylesheet.'
        );
    }
}
