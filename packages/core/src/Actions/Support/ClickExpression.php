<?php

declare(strict_types=1);

namespace NyonCode\WireCore\Actions\Support;

use NyonCode\WireCore\Actions\Contracts\DelegatesActionClick;

/**
 * A bare Livewire click expression — `method('a', 'b')` — read as a method and
 * its arguments, so the client can make the call without evaluating a string.
 *
 * Two readers, which differ only in how much they trust the shape:
 *
 *  - {@see split()} is what a lazy menu has always used: whatever the
 *    parentheses hold, the single-quoted strings in it are the arguments.
 *  - {@see isPlainCall()} says whether that reading loses nothing — every
 *    argument a single-quoted string without an escape, nothing else between
 *    them. Only then may a button carry the expression as data
 *    ({@see DelegatesActionClick}); the
 *    client reads it with the same grammar.
 */
final class ClickExpression
{
    private const CALL = '/^(\w+)\((.*)\)$/s';

    private const PLAIN_ARGUMENTS = "/^\\s*(?:'[^'\\\\]*'\\s*(?:,\\s*'[^'\\\\]*'\\s*)*)?$/";

    /**
     * @return array{0: string, 1: array<int, string>}
     */
    public static function split(string $expression): array
    {
        if (! preg_match(self::CALL, $expression, $m)) {
            return [$expression, []];
        }

        preg_match_all("/'([^']*)'/", $m[2], $args);

        return [$m[1], $args[1]];
    }

    public static function isPlainCall(string $expression): bool
    {
        return preg_match(self::CALL, $expression, $m) === 1
            && preg_match(self::PLAIN_ARGUMENTS, $m[2]) === 1;
    }
}
