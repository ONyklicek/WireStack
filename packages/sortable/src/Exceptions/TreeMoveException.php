<?php

declare(strict_types=1);

namespace NyonCode\WireSortable\Exceptions;

use InvalidArgumentException;
use NyonCode\WireCore\Foundation\Contracts\WireException;

/**
 * A move the tree refused before writing anything.
 *
 * Every case is a move the browser asked for and the server will not make. The
 * host (`WithTree`) catches it, writes nothing and tells the user why; the
 * reason is carried as `$reason` so a handler can tell them apart without
 * reading the message.
 */
final class TreeMoveException extends InvalidArgumentException implements WireException
{
    private function __construct(string $message, public readonly string $reason)
    {
        parent::__construct($message);
    }

    public static function outsideTree(int|string|null $key): self
    {
        return new self("[{$key}] is not a node of this tree.", 'outside');
    }

    public static function cycle(int|string $key, int|string $parent): self
    {
        return new self("[{$key}] cannot move under [{$parent}], which lies inside it.", 'cycle');
    }

    public static function tooDeep(int|string $key, int $levels): self
    {
        return new self("[{$key}] would take the tree past {$levels} levels.", 'depth');
    }

    public static function stale(int|string $key): self
    {
        return new self("[{$key}] has moved since the tree was drawn.", 'stale');
    }

    public static function notReorderable(): self
    {
        return new self('This tree cannot be reordered.', 'forbidden');
    }
}
