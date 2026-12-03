<?php

declare(strict_types=1);

namespace NyonCode\WireCore\Foundation\Support;

use Closure;
use ReflectionFunction;

/**
 * Whether a context-aware Closure can be asked right now.
 *
 * The one rule every `fn ($record) => …` property shares: with a context the
 * Closure always runs; without one it runs only if it needs no argument, and
 * otherwise the static value answers — a record-scoped rule asked where there
 * is no record falls back instead of failing.
 */
final class ContextualCallback
{
    /**
     * @phpstan-assert-if-true !null $callback
     */
    public static function applies(?Closure $callback, mixed $context): bool
    {
        if ($callback === null) {
            return false;
        }

        return $context !== null || (new ReflectionFunction($callback))->getNumberOfRequiredParameters() === 0;
    }
}
