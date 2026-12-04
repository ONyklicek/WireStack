<?php

declare(strict_types=1);

namespace NyonCode\WireForms\Contracts;

use NyonCode\WireForms\Validation\FormValidationResolver;

/**
 * A field whose state lives beside its own key, not under it.
 *
 * A MorphToSelect named `commentable` holds `commentable_type` and
 * `commentable_id`; neither is the field's key nor an item of it, so neither
 * {@see ProvidesImplicitValidationRules} nor {@see ProvidesItemValidationRules}
 * can reach them. {@see FormValidationResolver} mounts what this returns as it
 * is, beside the field's own rules.
 */
interface ProvidesCompanionValidationRules
{
    /**
     * Rules keyed by full state path, derived from the field's own `$key`.
     *
     * @return array<string, array<int, mixed>>
     */
    public function companionValidationRules(string $key): array;
}
