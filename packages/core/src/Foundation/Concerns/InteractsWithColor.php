<?php

declare(strict_types=1);

namespace NyonCode\WireCore\Foundation\Concerns;

use Closure;
use NyonCode\WireCore\Foundation\Colors\Color;
use NyonCode\WireCore\Foundation\Support\EnumResolver;
use NyonCode\WireCore\Foundation\Support\EvaluatesClosures;

/**
 * Colour STATE for a UI surface — the `$color` slot, its enum-normalising fluent
 * setter, and a nullable getter.
 *
 * The state counterpart to {@see HasColor}, which owns only the class-map
 * resolvers (`getBadgeColorClasses`, `getTextColorClasses`, …). Surfaces that
 * need a non-null fallback override {@see getColor()} — a covariant `: string`
 * return is allowed — and read {@see resolveColorState()} for the value, so the
 * setter, the slot and the Closure rule stay canonical.
 *
 * A Closure is resolved through the host's `evaluate()` (the
 * {@see EvaluatesClosures} trait) and may return a hue string, a {@see Color}
 * or an enum that carries one. A surface whose Closures are asked about a row
 * passes that row through `resolveColorState()`'s named arguments.
 */
trait InteractsWithColor
{
    protected string|Closure|null $color = null;

    /** Set the colour (a hue string, a {@see Color} enum, or a Closure returning either). */
    public function color(string|Color|Closure|null $color): static
    {
        $this->color = $color instanceof Color ? $color->value : $color;

        return $this;
    }

    public function getColor(): ?string
    {
        return $this->resolveColorState();
    }

    /**
     * The stored colour with a Closure resolved and an enum flattened to its hue.
     *
     * @param  array<string, mixed>  $namedArgs  extra Closure arguments (a row, a state)
     */
    protected function resolveColorState(array $namedArgs = []): ?string
    {
        if (! $this->color instanceof Closure) {
            return $this->color;
        }

        $value = $this->evaluate($this->color, $namedArgs);

        if ($value === null) {
            return null;
        }

        $value = EnumResolver::color($value) ?? $value;

        return $value instanceof Color ? $value->value : (string) EnumResolver::scalar($value);
    }
}
