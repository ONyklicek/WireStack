<?php

declare(strict_types=1);

namespace NyonCode\WireCore\Foundation\Concerns;

use NyonCode\WireCore\Foundation\Colors\Color;
use NyonCode\WireCore\Foundation\Icons\Icon;

/**
 * The boolean() display mode shared by icon-driven surfaces.
 *
 * A surface in boolean mode derives its icon and colour from the truthiness of
 * the state — a truthy state shows the true icon/colour, a falsy state the false
 * one — before any author-supplied map is consulted. This trait owns that mode's
 * state (the flag plus the four true/false defaults) and its resolving logic.
 *
 * The consuming class keeps a one-line {@see InteractsWithStateIcon::resolveStateIconOverride()}
 * / {@see InteractsWithStateColor::resolveStateColorOverride()} override that
 * delegates here: those hooks already carry a default no-op body in the state
 * traits, so a same-named method here would collide. Delegation keeps one owner
 * for the truthiness rule without a trait-method conflict, and leaves each
 * surface free to expose its own fluent setters (which differ in signature).
 */
trait InteractsWithBooleanState
{
    protected bool $boolean = false;

    protected string $trueIcon = 'check-circle';

    protected string $falseIcon = 'x-circle';

    protected string $trueColor = 'success';

    protected string $falseColor = 'danger';

    /** Set the icon shown for a truthy state; null restores the check icon. */
    public function trueIcon(string|Icon|null $icon): static
    {
        $this->trueIcon = $icon instanceof Icon ? $icon->value() : ($icon ?? 'check-circle');

        return $this;
    }

    /** Set the icon shown for a falsy state; null restores the x icon. */
    public function falseIcon(string|Icon|null $icon): static
    {
        $this->falseIcon = $icon instanceof Icon ? $icon->value() : ($icon ?? 'x-circle');

        return $this;
    }

    /** Set the colour used for a truthy state; null restores success. */
    public function trueColor(string|Color|null $color): static
    {
        $this->trueColor = $color instanceof Color ? $color->value : ($color ?? 'success');

        return $this;
    }

    /** Set the colour used for a falsy state; null restores danger. */
    public function falseColor(string|Color|null $color): static
    {
        $this->falseColor = $color instanceof Color ? $color->value : ($color ?? 'danger');

        return $this;
    }

    /** In boolean() mode the icon is the truthiness of the state; otherwise defer. */
    protected function booleanStateIcon(mixed $state): ?string
    {
        if (! $this->boolean) {
            return null;
        }

        return $state ? $this->trueIcon : $this->falseIcon;
    }

    /** In boolean() mode the colour is the truthiness of the state; otherwise defer. */
    protected function booleanStateColor(mixed $state): ?string
    {
        if (! $this->boolean) {
            return null;
        }

        return $state ? $this->trueColor : $this->falseColor;
    }
}
