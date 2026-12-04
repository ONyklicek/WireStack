<?php

declare(strict_types=1);

namespace NyonCode\WireForms\Validation\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * Passes a value the field offers, and nothing else.
 *
 * What "offers" means belongs to the field — options a closure returns at
 * validation time, a label a remote search can resolve, a row of a scoped
 * relationship query — so the rule holds the field's own answer rather than a
 * list frozen up front. Fails with Laravel's `validation.in`, the message a
 * literal option list gets from `Rule::in()`.
 */
final class OfferedOption implements ValidationRule
{
    /**
     * @param  Closure(mixed): bool  $offers
     */
    public function __construct(private readonly Closure $offers) {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (is_array($value) || ! ($this->offers)($value)) {
            $fail('validation.in')->translate();
        }
    }
}
