<?php

declare(strict_types=1);

namespace NyonCode\WireBoost\Exceptions;

use InvalidArgumentException;
use NyonCode\WireCore\Foundation\Contracts\WireException;

/**
 * A `--path` that `wire-boost:install` will not write into.
 *
 * Refused rather than created: a mistyped path would otherwise grow a fresh
 * directory holding one `CLAUDE.md`, and the run would report success.
 */
final class InvalidProjectRootException extends InvalidArgumentException implements WireException
{
    public static function notADirectory(string $path): self
    {
        return new self("[{$path}] is not a directory. Pass --path the root of the project the agents work in.");
    }
}
