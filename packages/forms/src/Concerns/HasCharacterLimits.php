<?php

declare(strict_types=1);

namespace NyonCode\WireForms\Concerns;

use Closure;
use NyonCode\WireForms\Contracts\ProvidesConstraintValidationRules;
use NyonCode\WireForms\Exceptions\FormConfigurationException;
use NyonCode\WireForms\Support\ConstraintRules;
use NyonCode\WireForms\Support\FieldBounds;

/**
 * Minimum / maximum character-length constraints for text fields.
 *
 * Shared by every field that takes text — TextInput, Textarea and the
 * Markdown, code, rich and Tiptap editors — and the one owner of both halves
 * of the limit: the HTML attribute the view renders, and the server-side rule
 * ({@see constraintValidationRules()}, built by {@see ConstraintRules}) that
 * holds for a request the browser did not build. A host implements
 * {@see ProvidesConstraintValidationRules} to have the rule merged.
 *
 * Distinct from `minValue()` / `maxValue()`, which bound a number — these
 * bound how many characters the text has.
 */
trait HasCharacterLimits
{
    protected int|Closure|null $minLength = null;

    protected int|Closure|null $maxLength = null;

    /**
     * Set the minimum character length (a value or a `$get`-aware Closure; adds the `min` validation rule).
     *
     * @throws FormConfigurationException When negative, or above maxLength().
     */
    public function minLength(int|Closure|null $length): static
    {
        $literal = self::literalLength($length);

        FieldBounds::assertNotNegative(static::class, 'minLength', $literal);
        FieldBounds::assertOrdered(static::class, 'minLength', $literal, 'maxLength', self::literalLength($this->maxLength));

        $this->minLength = $length;

        return $this;
    }

    /**
     * Set the maximum character length (a value or a `$get`-aware Closure; adds the `max` validation rule).
     *
     * @throws FormConfigurationException When negative, or below minLength().
     */
    public function maxLength(int|Closure|null $length): static
    {
        $literal = self::literalLength($length);

        FieldBounds::assertNotNegative(static::class, 'maxLength', $literal);
        FieldBounds::assertOrdered(static::class, 'minLength', self::literalLength($this->minLength), 'maxLength', $literal);

        $this->maxLength = $length;

        return $this;
    }

    public function getMinLength(): ?int
    {
        return $this->resolveLength($this->minLength);
    }

    public function getMaxLength(): ?int
    {
        return $this->resolveLength($this->maxLength);
    }

    /**
     * The length rules, resolved now — a Closure limit reads the live state
     * validation runs against, not the state the schema was declared with.
     *
     * @param  array<int, mixed>  $declaredRules
     * @return array<int, mixed>
     */
    public function constraintValidationRules(array $declaredRules): array
    {
        return $this->characterLimitRules($declaredRules);
    }

    /**
     * @param  array<int, mixed>  $declaredRules
     * @return array<int, mixed>
     */
    protected function characterLimitRules(array $declaredRules): array
    {
        return ConstraintRules::characterLength(
            $this->getMinLength(),
            $this->getMaxLength(),
            $declaredRules,
            $this->isRequired(),
            $this->countsRichText(),
            $this->getValidationMessages(),
        );
    }

    /**
     * Whether the state is markup whose visible text is what the limit counts.
     *
     * A rich editor stores HTML (or Tiptap JSON) and counts what the reader
     * sees; every other text field counts the string it stores.
     */
    protected function countsRichText(): bool
    {
        return false;
    }

    private function resolveLength(int|Closure|null $length): ?int
    {
        $length = $this->evaluate($length);

        return is_numeric($length) ? (int) $length : null;
    }

    private static function literalLength(int|Closure|null $length): ?int
    {
        return $length instanceof Closure ? null : $length;
    }
}
