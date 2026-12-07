<?php

declare(strict_types=1);

namespace NyonCode\WireCore\Foundation\Support;

/**
 * Canonical comparison used by state-driven conditioning helpers
 * (`visibleWhen()`, `hiddenWhen()`, `disabledWhen()`, `requiredIf()`, ...).
 *
 * A scalar expectation is a strict equality check; an array expectation is an
 * "is one of" (in-array) check. Centralised here so every surface — fields,
 * layouts, columns, filters, actions — resolves sibling-state conditions the
 * same way rather than re-encoding the branch locally.
 */
final class StateMatcher
{
    /**
     * Whether the current value matches the expected value/set.
     */
    public static function matches(mixed $current, mixed $expected): bool
    {
        if (is_array($expected)) {
            return in_array($current, $expected, true);
        }

        return $current === $expected;
    }

    /**
     * Whether a live state value matches an expectation, across the shapes a
     * browser round-trip gives the same value.
     *
     * Still strict — `0` never matches `false`, `'05'` never matches `5` — but
     * the expected side is widened first: an integer or float also matches its
     * canonical string (a `<select>` sends `"5"` for the option `5`), a
     * canonical numeric string also matches the number, and an enum case also
     * matches its backing value (or, for a pure enum, its name).
     */
    public static function matchesState(mixed $current, mixed $expected): bool
    {
        $candidates = [];

        foreach (is_array($expected) ? $expected : [$expected] as $value) {
            array_push($candidates, ...self::representations($value));
        }

        return in_array($current, $candidates, true);
    }

    /**
     * The representations one expected value may arrive in.
     *
     * @return list<mixed>
     */
    private static function representations(mixed $value): array
    {
        if ($value instanceof \BackedEnum) {
            return [$value, ...self::representations($value->value)];
        }

        if ($value instanceof \UnitEnum) {
            return [$value, $value->name];
        }

        if (is_int($value) || is_float($value)) {
            return [$value, (string) $value];
        }

        if (is_string($value) && is_numeric($value)) {
            $number = $value + 0;

            return (string) $number === $value ? [$value, $number] : [$value];
        }

        return [$value];
    }

    /**
     * A condition comparing a sibling field's live value against an expectation.
     *
     * `$get` is injected by {@see EvaluatesClosures} only on state-aware
     * components; elsewhere it arrives null and the condition answers
     * `$whenMissing`, so a surface with no state context keeps its default
     * rather than guessing.
     */
    public static function condition(string $field, mixed $value, bool $whenMissing): \Closure
    {
        return static function (?callable $get = null) use ($field, $value, $whenMissing): bool {
            if ($get === null) {
                return $whenMissing;
            }

            return self::matchesState($get($field), $value);
        };
    }
}
