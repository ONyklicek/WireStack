<?php

declare(strict_types=1);

namespace NyonCode\WireCore\Foundation\Concerns;

use Closure;

/**
 * Being visible or hidden.
 *
 * Used across form components, actions, columns, filters and widgets. Composes
 * {@see HasAuthorization}, because an unauthorized component is not visible —
 * that is one question, not two.
 *
 * Two capabilities were bundled in here and have moved out:
 *  - {@see CanBeDisabled} — "can this be seen" and "can this be interacted with"
 *    are separate; a table column is hideable and never disableable.
 *  - {@see InteractsWithStateConditions} — visibleWhen()/hiddenWhen() read a
 *    sibling field's live state, which only exists inside a form.
 */
trait HasVisibility
{
    use HasAuthorization;

    protected bool|Closure $isHidden = false;

    protected bool|Closure $isVisible = true;

    /** Show the component only when the condition is true (a bool or a `$get`-aware Closure). */
    public function visible(bool|Closure $condition = true): static
    {
        $this->isVisible = $condition;

        return $this;
    }

    /**
     * Show the component only when `$condition` holds **as well as** whatever
     * `visible()` already says — for an owner adding a condition of its own to
     * a component it was handed, without replacing the author's. `visible()`
     * would overwrite it: a field its author hid would reappear.
     */
    public function andVisible(bool|Closure $condition): static
    {
        $own = $this->isVisible;

        $this->isVisible = fn (): bool => (bool) $this->evaluate($own) && (bool) $this->evaluate($condition);

        return $this;
    }

    /** Hide the component when the condition is true — the inverse of `visible()`. */
    public function hidden(bool|Closure $condition = true): static
    {
        $this->isHidden = $condition;

        return $this;
    }

    public function isHidden(): bool
    {
        return (bool) $this->evaluate($this->isHidden);
    }

    public function isVisible(): bool
    {
        if (! $this->isAuthorized()) {
            return false;
        }

        return (bool) $this->evaluate($this->isVisible) && ! $this->isHidden();
    }
}
