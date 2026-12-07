<?php

declare(strict_types=1);

namespace NyonCode\WireForms\Support;

use NyonCode\WireCore\Foundation\Support\EnumResolver;

/**
 * The one comparison a choice field makes between a submitted value and the
 * keys it offers.
 *
 * Option keys are PHP array keys — ints and strings — while the browser sends
 * strings and a cast model hands back ints, bools and enum cases. All of them
 * reduce to the same string here: an enum to its backing value, a bool to the
 * `1` / `0` its array key became, a number to its digits. Anything that is not
 * a scalar has no key, and is offered by no field.
 */
final class OptionKey
{
    public static function of(mixed $value): ?string
    {
        $value = EnumResolver::scalar($value);

        return match (true) {
            is_bool($value) => $value ? '1' : '0',
            is_int($value), is_float($value), is_string($value) => (string) $value,
            default => null,
        };
    }

    /**
     * Every key of a list, reduced the same way, as a lookup set.
     *
     * @param  iterable<mixed>  $values
     * @return array<string, true>
     */
    public static function set(iterable $values): array
    {
        $set = [];

        foreach ($values as $value) {
            $key = self::of($value);

            if ($key !== null) {
                $set[$key] = true;
            }
        }

        return $set;
    }
}
