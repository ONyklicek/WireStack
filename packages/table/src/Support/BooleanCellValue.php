<?php

declare(strict_types=1);

namespace NyonCode\WireTable\Support;

/**
 * What a boolean cell (toggle, checkbox) was sent, read as a boolean.
 *
 * The editor posts true/false, but the endpoint takes whatever a request
 * carries, and a cell that stores what it was sent would put `'pwned'` in a
 * boolean column. The spellings a boolean comes in — `true`, `1`, `"1"`,
 * `"true"`, `"on"`, `"yes"` and their negatives, plus `null` and `""` as off —
 * are a boolean; anything else is not a value for this cell at all.
 */
final class BooleanCellValue
{
    /** The boolean the state spells, or null when it spells none. */
    public static function from(mixed $state): ?bool
    {
        if (is_bool($state)) {
            return $state;
        }

        if ($state === null || $state === '') {
            return false;
        }

        if (! is_int($state) && ! is_string($state)) {
            return null;
        }

        return filter_var($state, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
    }
}
