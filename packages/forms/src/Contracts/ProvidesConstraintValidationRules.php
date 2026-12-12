<?php

declare(strict_types=1);

namespace NyonCode\WireForms\Contracts;

use NyonCode\WireForms\Concerns\HasCharacterLimits;
use NyonCode\WireForms\Concerns\HasFormValidation;
use NyonCode\WireForms\Support\ConstraintRules;

/**
 * A field whose own limits — a length, a numeric range — are enforced on the server.
 *
 * The same limits render as HTML attributes (`maxlength`, `min`, `max`), which
 * hold only for a request the browser built. This is the server half: the
 * rules derived from the field's configuration, merged by
 * {@see HasFormValidation::getValidationRules()} after the rules the author
 * declared. {@see HasCharacterLimits} implements it for every text field;
 * {@see ConstraintRules} owns what the rules are.
 */
interface ProvidesConstraintValidationRules
{
    /**
     * Rules derived from the field's limits, given the rules already declared.
     *
     * The declared rules decide precedence: a bound the author wrote in
     * `rules()` is not added a second time.
     *
     * @param  array<int, mixed>  $declaredRules
     * @return array<int, mixed>
     */
    public function constraintValidationRules(array $declaredRules): array;
}
