<?php

declare(strict_types=1);

namespace NyonCode\WireCore\Foundation\Concerns;

use Closure;
use NyonCode\WireCore\Foundation\Enums\FontWeight;

/**
 * Font weight STATE — the `weight()` setter, its getter and the one class it
 * resolves to.
 *
 * The state counterpart to {@see HasFontWeight}, which owns only the keyword →
 * Tailwind class map. A table column and an infolist entry both say
 * `->weight('bold')`; this is where that is kept, so the two cannot drift into
 * different getters again.
 *
 * The host provides `evaluate()`.
 */
trait InteractsWithFontWeight
{
    protected string|Closure|null $fontWeight = null;

    /** Set the font weight (a `FontWeight` enum, a keyword like `semibold`, or a Closure). */
    public function weight(string|FontWeight|Closure|null $weight): static
    {
        $this->fontWeight = $weight instanceof FontWeight ? $weight->value : $weight;

        return $this;
    }

    public function getWeight(): ?string
    {
        $weight = $this->evaluate($this->fontWeight);

        return $weight instanceof FontWeight ? $weight->value : $weight;
    }

    /** The weight's `font-*` class; `font-normal` when none is set. */
    public function getWeightClass(): string
    {
        return HasFontWeight::getFontWeightClasses((string) $this->getWeight());
    }
}
