<?php

declare(strict_types=1);

namespace NyonCode\WireCore\Core\State;

use NyonCode\WireCore\Foundation\Support\ArrayDotHelper;

/**
 * Resolves dot-notation paths to nested array access.
 *
 * Provides static utilities for reading, writing, and removing
 * values from nested arrays using dot-separated path strings.
 *
 * The path rules have one owner, {@see ArrayDotHelper} in Foundation, so the
 * engine's state and every other caller read and write a path the same way;
 * this class keeps the engine-facing names and delegates.
 */
final class StatePathResolver
{
    /**
     * Get a value at the given dot-notation path.
     *
     * The default is returned only when the path does not exist — an
     * explicitly stored null is returned as null (Arr::get semantics).
     *
     * @param  array<string, mixed>  $state
     */
    public static function resolve(array $state, string $path, mixed $default = null): mixed
    {
        return ArrayDotHelper::get($state, $path, $default);
    }

    /**
     * Set a value at the given dot-notation path.
     *
     * A path that already exists as a literal key (`'price.net' => …`) is
     * written to that key, as {@see resolve()} reads it from there first.
     *
     * @param  array<string, mixed>  $state
     */
    public static function set(array &$state, string $path, mixed $value): void
    {
        ArrayDotHelper::set($state, $path, $value);
    }

    /**
     * Check if a value exists at the given dot-notation path.
     *
     * @param  array<string, mixed>  $state
     */
    public static function has(array $state, string $path): bool
    {
        return ArrayDotHelper::has($state, $path);
    }

    /**
     * Remove a value at the given dot-notation path.
     *
     * A literal key of that name is removed first, matching {@see set()}.
     *
     * @param  array<string, mixed>  $state
     */
    public static function forget(array &$state, string $path): void
    {
        ArrayDotHelper::forget($state, $path);
    }

    /**
     * Split a dot-notation path into its individual segments.
     *
     * @return array<int, string>
     */
    public static function segments(string $path): array
    {
        return explode('.', $path);
    }
}
