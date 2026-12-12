<?php

declare(strict_types=1);

namespace NyonCode\WireForms\Support;

use NyonCode\WireForms\Contracts\ProvidesConstraintValidationRules;
use NyonCode\WireForms\Validation\Rules\CharacterLength;

/**
 * The one place a field's limits become server-side rules.
 *
 * `maxLength()`, `minLength()`, `minValue()` and `maxValue()` render as HTML
 * attributes, and an attribute holds only for a request the browser built. The
 * fields hand their limits here ({@see ProvidesConstraintValidationRules}) and
 * get back the rules that hold for every request.
 *
 * Precedence is the author's: a bound already written in `rules()` — `max:`,
 * `min:`, `size:` or `between:` — is not derived a second time, so
 * `->rules(['max:10'])->maxLength(20)` validates against 10 while the browser
 * still stops at 20.
 *
 * A pure-helper `Support` class, like {@see FieldBounds}: no state, the same
 * answer for every field.
 */
final class ConstraintRules
{
    /** Rules that make Laravel's `min:` / `max:` compare a value instead of a length. */
    private const NUMERIC_RULES = ['numeric', 'integer', 'decimal'];

    /**
     * The rules for a character-length limit.
     *
     * Plain `min:` / `max:` where Laravel counts characters. Where it would
     * not — next to a numeric rule, or on rich text whose stored HTML is longer
     * than what the reader sees — a {@see CharacterLength} rule instead, which
     * always counts characters and is always applied.
     *
     * No `string` rule: a text input bound to an integer column holds an int,
     * and `string` would refuse it. `max:` counts the digits of an int all the same.
     *
     * @param  array<int, mixed>  $declared  the rules the field already carries
     * @param  array<string, string>  $messages  the field's own messages, for the `min` / `max` keys
     * @return array<int, mixed>
     */
    public static function characterLength(
        ?int $min,
        ?int $max,
        array $declared,
        bool $required,
        bool $richText = false,
        array $messages = [],
    ): array {
        if ($min === null && $max === null) {
            return [];
        }

        if ($richText || self::declares($declared, self::NUMERIC_RULES)) {
            return [new CharacterLength($min, $max, $richText, $messages['min'] ?? null, $messages['max'] ?? null)];
        }

        $rules = [];

        // `min:` counts a null as zero characters and fails it; an optional
        // field left empty is not too short, so it is marked nullable.
        if ($min !== null && ! self::declares($declared, ['min', 'size', 'between'])) {
            if ($min > 0 && ! $required && ! self::declares($declared, ['nullable'])) {
                $rules[] = 'nullable';
            }

            $rules[] = 'min:'.$min;
        }

        if ($max !== null && ! self::declares($declared, ['max', 'size', 'between'])) {
            $rules[] = 'max:'.$max;
        }

        return $rules;
    }

    /**
     * The rules for a numeric range: `numeric`, then `min:` / `max:`.
     *
     * Only a bound that is a number counts — a string bound may be a date on a
     * `type=date` input, which `min:` cannot compare. `numeric` is what makes
     * Laravel read `min:` / `max:` as values, and `nullable` keeps an optional
     * field that was left empty from failing it.
     *
     * @param  array<int, mixed>  $declared  the rules the field already carries
     * @return array<int, mixed>
     */
    public static function numericRange(
        int|float|string|null $min,
        int|float|string|null $max,
        array $declared,
        bool $required,
    ): array {
        $min = is_numeric($min) ? $min : null;
        $max = is_numeric($max) ? $max : null;

        if ($min === null && $max === null) {
            return [];
        }

        $rules = [];

        if (! $required && ! self::declares($declared, ['nullable'])) {
            $rules[] = 'nullable';
        }

        if (! self::declares($declared, self::NUMERIC_RULES)) {
            $rules[] = 'numeric';
        }

        if ($min !== null && ! self::declares($declared, ['min', 'size', 'between'])) {
            $rules[] = 'min:'.$min;
        }

        if ($max !== null && ! self::declares($declared, ['max', 'size', 'between'])) {
            $rules[] = 'max:'.$max;
        }

        return $rules;
    }

    /**
     * Whether any declared string rule is one of these, by name.
     *
     * A pipe-delimited entry (`'required|max:10'`) is read rule by rule.
     *
     * @param  array<int, mixed>  $declared
     * @param  array<int, string>  $names
     */
    private static function declares(array $declared, array $names): bool
    {
        foreach ($declared as $rule) {
            if (! is_string($rule)) {
                continue;
            }

            foreach (explode('|', $rule) as $part) {
                if (in_array(strtolower(trim(explode(':', $part, 2)[0])), $names, true)) {
                    return true;
                }
            }
        }

        return false;
    }
}
