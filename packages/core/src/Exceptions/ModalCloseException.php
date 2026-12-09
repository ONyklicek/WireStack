<?php

declare(strict_types=1);

namespace NyonCode\WireCore\Exceptions;

use InvalidArgumentException;
use NyonCode\WireCore\Foundation\Contracts\WireException;

/**
 * Thrown when a modal is given a close action or island that is not a plain name.
 *
 * Both are written into an Alpine expression on the dialog, so anything else
 * would run as code in every browser that opens it.
 */
final class ModalCloseException extends InvalidArgumentException implements WireException
{
    public static function invalidAction(string $action): self
    {
        return new self("[{$action}] is not a method name a modal can call to close.");
    }

    public static function invalidIsland(string $island): self
    {
        return new self("[{$island}] is not an island name a modal can close into.");
    }
}
