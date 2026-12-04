<?php

declare(strict_types=1);

namespace NyonCode\WireForms\Concerns;

use NyonCode\WireForms\Components\Field;

/**
 * The Yes/No preset of a single-choice field (Radio, Select).
 *
 * One signature for both: an optional condition, then the two labels. The
 * options are a closure, so the default labels are translated when the field
 * renders rather than when the schema is declared — and, like any options from
 * a closure, they are held to on submit: `1` and `0` pass, nothing else does.
 *
 * @phpstan-require-extends Field
 */
trait HasBooleanOptions
{
    /** Preset the options to Yes/No for a boolean value, optionally with your own labels. */
    public function boolean(bool $condition = true, ?string $trueLabel = null, ?string $falseLabel = null): static
    {
        if (! $condition) {
            return $this;
        }

        return $this->options(static fn (): array => [
            1 => $trueLabel ?? self::booleanLabel('yes', 'Yes'),
            0 => $falseLabel ?? self::booleanLabel('no', 'No'),
        ]);
    }

    /**
     * The shipped label, or its English default when no translator is bound —
     * a field used standalone, the same case the modals guard.
     */
    private static function booleanLabel(string $key, string $fallback): string
    {
        try {
            return (string) trans("wire-forms::fields.{$key}");
        } catch (\Throwable) {
            return $fallback;
        }
    }
}
