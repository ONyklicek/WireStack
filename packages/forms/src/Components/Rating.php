<?php

declare(strict_types=1);

namespace NyonCode\WireForms\Components;

use NyonCode\WireCore\Foundation\Colors\Color;
use NyonCode\WireCore\Foundation\Colors\SemanticPalette;
use NyonCode\WireCore\Foundation\Concerns\InteractsWithColor;
use NyonCode\WireForms\Exceptions\FormConfigurationException;
use NyonCode\WireForms\Support\FieldBounds;

/**
 * Star rating field with optional half-star precision.
 */
class Rating extends Field
{
    // color(): the canonical colour slot — a hue, a Color enum or a Closure.
    use InteractsWithColor;

    protected int $max = 5;

    protected bool $allowHalf = false;

    protected bool $clearable = true;

    /**
     * Total number of stars/icons.
     *
     * @throws FormConfigurationException When not at least 1 — a rating with no
     *                                    stars renders an empty row.
     */
    public function max(int $max): static
    {
        FieldBounds::assertPositive(static::class, 'max', $max);

        $this->max = $max;

        return $this;
    }

    /** Allow 0.5 precision (half stars). */
    public function allowHalf(bool $condition = true): static
    {
        $this->allowHalf = $condition;

        return $this;
    }

    /** Allow clicking the active star to clear the rating. */
    public function clearable(bool $condition = true): static
    {
        $this->clearable = $condition;

        return $this;
    }

    // ─── Getters ───────────────────────────────────────────────────

    public function getMax(): int
    {
        return $this->max;
    }

    public function isAllowHalf(): bool
    {
        return $this->allowHalf;
    }

    /** Colour token for the filled stars; "warning" (the classic amber star) when none was chosen. */
    public function getColor(): string
    {
        return $this->resolveColorState() ?? Color::Warning->value;
    }

    /**
     * Filled-star color class (bright -500/-400 scale).
     *
     * Owns the rating's star hue map in PHP so the view only consumes the result.
     * Hues are kept in sync with the canonical Foundation palette (success =
     * emerald, not green); the default is the classic amber star.
     */
    public function getColorClasses(): string
    {
        // The role is resolved by the canonical owner rather than encoded again
        // here; only the -500 star vocabulary is this component's own. Every hue
        // a role can be pointed at has an arm, so `info` is cyan and a role moved
        // in `wire-core.colors` moves the stars with it. Amber keeps the classic
        // -400 star, and is what anything unrecognised falls to.
        return match (SemanticPalette::hue($this->getColor())) {
            'primary' => 'text-primary-500',
            'blue' => 'text-blue-500',
            'emerald' => 'text-emerald-500',
            'green' => 'text-green-500',
            'red' => 'text-red-500',
            'yellow' => 'text-yellow-500',
            'cyan' => 'text-cyan-500',
            'orange' => 'text-orange-500',
            'lime' => 'text-lime-500',
            'teal' => 'text-teal-500',
            'sky' => 'text-sky-500',
            'indigo' => 'text-indigo-500',
            'violet' => 'text-violet-500',
            'purple' => 'text-purple-500',
            'fuchsia' => 'text-fuchsia-500',
            'pink' => 'text-pink-500',
            'rose' => 'text-rose-500',
            'slate' => 'text-slate-500',
            'zinc' => 'text-zinc-500',
            'neutral' => 'text-neutral-500',
            'stone' => 'text-stone-500',
            'gray', 'secondary' => 'text-gray-500',
            'black' => 'text-gray-900 dark:text-white',
            'white' => 'text-white',
            default => 'text-amber-400',
        };
    }

    public function isClearable(): bool
    {
        return $this->clearable;
    }

    public function getStateType(): string
    {
        return $this->allowHalf ? 'float' : 'int';
    }

    protected function viewName(): string
    {
        return 'wire-forms::components.rating';
    }
}
