<?php

declare(strict_types=1);

namespace NyonCode\WireCore\Modals\Concerns;

use Closure;
use NyonCode\WireCore\Foundation\Colors\Color;
use NyonCode\WireCore\Foundation\Concerns\InteractsWithColor;
use NyonCode\WireCore\Foundation\Icons\Icon;
use NyonCode\WireCore\Foundation\Support\EnumResolver;
use NyonCode\WireCore\Foundation\Support\EvaluatesClosures;

/**
 * Header icon + accent colour for a modal-style dialog.
 *
 * Owns the icon and its colour; the dialog's accent colour is the canonical
 * {@see InteractsWithColor} slot. Shared by the general Modal, SlideOver, Wizard
 * and ConfirmationDialog — the last only overrides the default icon colour and
 * keeps a chosen icon colour when `icon()` is called again without one.
 *
 * `icon()` takes the icon's colour as its second argument, where the generic
 * `HasIcon::icon()` takes a position: a modal's header icon has no position,
 * and the pairing predates the canonical concern.
 *
 * The host provides `evaluate()` ({@see EvaluatesClosures}).
 */
trait HasModalIcon
{
    use InteractsWithColor;

    protected string|Closure|null $icon = null;

    protected string|Closure|null $iconColor = null;

    /** Set the header icon and, optionally, its colour (each a value or a Closure). */
    public function icon(string|Icon|Closure|null $icon, string|Color|Closure|null $color = null): static
    {
        return $this->setModalIcon($icon, $color);
    }

    protected function setModalIcon(string|Icon|Closure|null $icon, string|Color|Closure|null $color): static
    {
        $this->icon = $icon instanceof Icon ? $icon->value() : $icon;
        $this->iconColor = $color instanceof Color ? $color->value : $color;

        return $this;
    }

    public function getIcon(): ?string
    {
        $icon = $this->evaluate($this->icon);
        $icon = EnumResolver::icon($icon) ?? $icon;

        return $icon instanceof Icon ? $icon->value() : $icon;
    }

    public function getIconColor(): string
    {
        $color = $this->evaluate($this->iconColor);
        $color = EnumResolver::color($color) ?? $color;

        if ($color instanceof Color) {
            return $color->value;
        }

        return $color ?? $this->defaultModalIconColor();
    }

    /** The icon colour when none was chosen. */
    protected function defaultModalIconColor(): string
    {
        return Color::Gray->value;
    }
}
