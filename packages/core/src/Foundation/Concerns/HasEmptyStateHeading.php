<?php

declare(strict_types=1);

namespace NyonCode\WireCore\Foundation\Concerns;

use Closure;

/**
 * The heading a surface shows when it has nothing to show.
 *
 * One name on every surface that has an empty state — a table, a widget, a
 * repeater — so `emptyStateHeading()` means the same thing wherever it is
 * written. A surface supplies its own wording through
 * {@see getDefaultEmptyStateHeading()}; a surface with more room (a table's
 * description and icon) adds those beside it.
 *
 * The host provides `evaluate()`.
 */
trait HasEmptyStateHeading
{
    protected string|Closure|null $emptyStateHeading = null;

    /** Set the heading shown when there is nothing to show (a string or a Closure; null restores the default). */
    public function emptyStateHeading(string|Closure|null $heading): static
    {
        $this->emptyStateHeading = $heading;

        return $this;
    }

    public function getEmptyStateHeading(): ?string
    {
        return $this->evaluate($this->emptyStateHeading) ?? $this->getDefaultEmptyStateHeading();
    }

    /** The surface's own wording when none was set. */
    protected function getDefaultEmptyStateHeading(): ?string
    {
        return null;
    }
}
