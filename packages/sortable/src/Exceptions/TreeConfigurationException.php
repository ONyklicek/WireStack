<?php

declare(strict_types=1);

namespace NyonCode\WireSortable\Exceptions;

use InvalidArgumentException;
use NyonCode\WireCore\Foundation\Contracts\WireException;

/**
 * A tree declared too little to be drawn.
 */
final class TreeConfigurationException extends InvalidArgumentException implements WireException
{
    public static function noModel(): self
    {
        return new self('The tree names no model. Call ->model(MenuItem::class) in tree().');
    }
}
