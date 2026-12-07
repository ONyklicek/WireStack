<?php

declare(strict_types=1);

namespace NyonCode\WireCore\Widgets\Concerns;

use Closure;
use NyonCode\WireCore\Foundation\Concerns\HasEmptyStateHeading;

/**
 * What a widget shows when it has nothing to show.
 *
 * On the base rather than on {@see HasWidgetItems}, where it started. It was
 * put there because the widgets that draw a series were the first to need it,
 * and it stayed there until a widget with no `items()` at all needed the same
 * sentence — `TableWidget`, whose query can come back empty exactly as a list's
 * can. "A card with nothing in it says so" is not a property of having a series;
 * it is a property of being a widget.
 */
trait HasEmptyState
{
    // emptyStateHeading() / getEmptyStateHeading(): the name a table and a
    // repeater use for the same sentence.
    use HasEmptyStateHeading;

    /** The message shown when there is nothing to draw (a string or a Closure); null restores the default. */
    public function emptyState(string|Closure|null $message): static
    {
        return $this->emptyStateHeading($message);
    }

    /** The message shown when there is nothing to draw — the same as {@see getEmptyStateHeading()}. */
    public function getEmptyState(): string
    {
        return (string) $this->getEmptyStateHeading();
    }

    protected function getDefaultEmptyStateHeading(): ?string
    {
        return (string) __('wire-core::messages.widget_empty');
    }
}
