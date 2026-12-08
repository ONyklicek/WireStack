<?php

declare(strict_types=1);

namespace NyonCode\WireCore\Foundation\Concerns;

use Closure;
use NyonCode\WireCore\Foundation\Colors\Color;
use NyonCode\WireCore\Foundation\View\Palette;

/**
 * The callout vocabulary — a soft, coloured notice with a heading, an icon and
 * a dismiss button.
 *
 * One owner for the schema `Callout` and the forms `Alert` display field, which
 * render the same `wire-core::partials.callout` markup and used to carry two
 * copies of these setters. `title()` is the same heading under the name a form
 * author reaches for first.
 *
 * The host provides `evaluate()`.
 */
trait InteractsWithCallout
{
    use HasIcon;
    use InteractsWithColor;

    protected string|Closure|null $heading = null;

    protected bool $dismissible = false;

    /** Set the heading shown above the body (a string or a Closure). */
    public function heading(string|Closure|null $heading): static
    {
        $this->heading = $heading;

        return $this;
    }

    /** Alias for {@see heading()}. */
    public function title(string|Closure|null $title): static
    {
        return $this->heading($title);
    }

    /** Shortcut for the informational (blue) color. */
    public function info(): static
    {
        return $this->color(Color::Info);
    }

    /** Shortcut for the success (green) color. */
    public function success(): static
    {
        return $this->color(Color::Success);
    }

    /** Shortcut for the warning (amber) color. */
    public function warning(): static
    {
        return $this->color(Color::Warning);
    }

    /** Shortcut for the danger (red) color. */
    public function danger(): static
    {
        return $this->color(Color::Danger);
    }

    /** Allow the user to dismiss the notice. */
    public function dismissible(bool $condition = true): static
    {
        $this->dismissible = $condition;

        return $this;
    }

    public function getHeading(): ?string
    {
        return $this->evaluate($this->heading);
    }

    /** The colour hue; "info" when none was chosen. */
    public function getColor(): string
    {
        return $this->resolveColorState() ?? Color::Info->value;
    }

    /**
     * Soft surface color classes (background + border + text), delegated to the
     * canonical alert palette.
     */
    public function getColorClasses(): string
    {
        return Palette::getAlertColorClasses($this->getColor());
    }

    public function isDismissible(): bool
    {
        return $this->dismissible;
    }
}
