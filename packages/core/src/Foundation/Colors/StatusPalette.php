<?php

declare(strict_types=1);

namespace NyonCode\WireCore\Foundation\Colors;

use NyonCode\WireCore\Foundation\Concerns\ResolvesColorClasses;

/**
 * Colour for the chrome that reports a state — a field that was rejected, an
 * unread count, a destructive control, a banner that something is not as usual.
 *
 * These used to be literal `red`/`amber`/`green` classes written straight into
 * about sixty views, so re-pointing `danger` in `wire-core.colors` repainted
 * every button and badge and left every field error red. Each surface is one
 * method here now, and every one takes the role it shows — `danger` for the
 * error surfaces, `warning` for the banners — and resolves it through
 * {@see SemanticPalette}, like every other palette.
 *
 * **One literal string per hue, per surface.** The class strings stay literal,
 * never built from a hue name, so Tailwind's scanner sees each one; that is why
 * every method carries an arm for every hue a role can be pointed at. A role
 * pointed at `white` or `black` — which have no numeric scale for a border or a
 * ring — keeps its shipped hue here, and a name that is not a role or a hue is
 * gray.
 *
 * **A field state wins by importance, not by order.** The five field-state
 * slots — {@see control()}, {@see border()}, {@see within()}, {@see ring()},
 * {@see track()} — are laid *over* a control's own chrome: `border-gray-300`,
 * `dark:border-gray-600`, `focus:ring-primary-500`, a switch's gray track. Two
 * utilities of one property and one variant have equal specificity, so the one
 * later in the stylesheet wins — and Tailwind 4 orders them by name. `red` and
 * `rose` happen to sort after `gray`; `amber`, `cyan` and `emerald` do not, and
 * no state carried a `dark:` border at all, so a rejected field lost its border
 * in dark mode whatever the role. Every utility in these slots therefore
 * carries the important modifier (`!border-red-500`, `dark:!bg-red-900/30`),
 * in the leading form both Tailwind 3 and 4 read. The other slots are a
 * surface's only colour and need none.
 *
 * With the shipped roles every method answers the hue and shade the views
 * carried before: the error text is red-600 on white and red-400 on dark, the
 * borders and rings red-500. A bright hue (amber, lime,
 * emerald…) moves its *text* to -700 so it keeps the contrast floor on white.
 *
 * Asked through {@see ResolvesColorClasses} (`Palette` in a Blade view), like
 * the other palettes.
 */
final class StatusPalette
{
    /**
     * A bordered control in this state: the border, and the focus border and ring
     * it keeps while edited. A rejected text input, select, date or time picker.
     */
    public static function control(string $color = 'danger'): string
    {
        return match (self::hue($color)) {
            'red' => '!border-red-500 focus:!border-red-500 focus:!ring-red-500',
            'rose' => '!border-rose-500 focus:!border-rose-500 focus:!ring-rose-500',
            'pink' => '!border-pink-500 focus:!border-pink-500 focus:!ring-pink-500',
            'fuchsia' => '!border-fuchsia-500 focus:!border-fuchsia-500 focus:!ring-fuchsia-500',
            'purple' => '!border-purple-500 focus:!border-purple-500 focus:!ring-purple-500',
            'violet' => '!border-violet-500 focus:!border-violet-500 focus:!ring-violet-500',
            'indigo' => '!border-indigo-500 focus:!border-indigo-500 focus:!ring-indigo-500',
            'blue' => '!border-blue-500 focus:!border-blue-500 focus:!ring-blue-500',
            'primary' => '!border-primary-500 focus:!border-primary-500 focus:!ring-primary-500',
            'sky' => '!border-sky-500 focus:!border-sky-500 focus:!ring-sky-500',
            'cyan' => '!border-cyan-500 focus:!border-cyan-500 focus:!ring-cyan-500',
            'teal' => '!border-teal-500 focus:!border-teal-500 focus:!ring-teal-500',
            'emerald' => '!border-emerald-500 focus:!border-emerald-500 focus:!ring-emerald-500',
            'green' => '!border-green-500 focus:!border-green-500 focus:!ring-green-500',
            'lime' => '!border-lime-500 focus:!border-lime-500 focus:!ring-lime-500',
            'yellow' => '!border-yellow-500 focus:!border-yellow-500 focus:!ring-yellow-500',
            'amber' => '!border-amber-500 focus:!border-amber-500 focus:!ring-amber-500',
            'orange' => '!border-orange-500 focus:!border-orange-500 focus:!ring-orange-500',
            'slate' => '!border-slate-500 focus:!border-slate-500 focus:!ring-slate-500',
            'zinc' => '!border-zinc-500 focus:!border-zinc-500 focus:!ring-zinc-500',
            'neutral' => '!border-neutral-500 focus:!border-neutral-500 focus:!ring-neutral-500',
            'stone' => '!border-stone-500 focus:!border-stone-500 focus:!ring-stone-500',
            default => '!border-gray-500 focus:!border-gray-500 focus:!ring-gray-500',
        };
    }

    /**
     * The border alone, for a control that draws its own focus ring — a native
     * select, a signature pad, a drop zone.
     */
    public static function border(string $color = 'danger'): string
    {
        return match (self::hue($color)) {
            'red' => '!border-red-500',
            'rose' => '!border-rose-500',
            'pink' => '!border-pink-500',
            'fuchsia' => '!border-fuchsia-500',
            'purple' => '!border-purple-500',
            'violet' => '!border-violet-500',
            'indigo' => '!border-indigo-500',
            'blue' => '!border-blue-500',
            'primary' => '!border-primary-500',
            'sky' => '!border-sky-500',
            'cyan' => '!border-cyan-500',
            'teal' => '!border-teal-500',
            'emerald' => '!border-emerald-500',
            'green' => '!border-green-500',
            'lime' => '!border-lime-500',
            'yellow' => '!border-yellow-500',
            'amber' => '!border-amber-500',
            'orange' => '!border-orange-500',
            'slate' => '!border-slate-500',
            'zinc' => '!border-zinc-500',
            'neutral' => '!border-neutral-500',
            'stone' => '!border-stone-500',
            default => '!border-gray-500',
        };
    }

    /**
     * The border of a composite control whose focus lands on a child — an editor,
     * a tags input — so its ring is `focus-within`.
     */
    public static function within(string $color = 'danger'): string
    {
        return match (self::hue($color)) {
            'red' => '!border-red-500 focus-within:!border-red-500 focus-within:!ring-red-500',
            'rose' => '!border-rose-500 focus-within:!border-rose-500 focus-within:!ring-rose-500',
            'pink' => '!border-pink-500 focus-within:!border-pink-500 focus-within:!ring-pink-500',
            'fuchsia' => '!border-fuchsia-500 focus-within:!border-fuchsia-500 focus-within:!ring-fuchsia-500',
            'purple' => '!border-purple-500 focus-within:!border-purple-500 focus-within:!ring-purple-500',
            'violet' => '!border-violet-500 focus-within:!border-violet-500 focus-within:!ring-violet-500',
            'indigo' => '!border-indigo-500 focus-within:!border-indigo-500 focus-within:!ring-indigo-500',
            'blue' => '!border-blue-500 focus-within:!border-blue-500 focus-within:!ring-blue-500',
            'primary' => '!border-primary-500 focus-within:!border-primary-500 focus-within:!ring-primary-500',
            'sky' => '!border-sky-500 focus-within:!border-sky-500 focus-within:!ring-sky-500',
            'cyan' => '!border-cyan-500 focus-within:!border-cyan-500 focus-within:!ring-cyan-500',
            'teal' => '!border-teal-500 focus-within:!border-teal-500 focus-within:!ring-teal-500',
            'emerald' => '!border-emerald-500 focus-within:!border-emerald-500 focus-within:!ring-emerald-500',
            'green' => '!border-green-500 focus-within:!border-green-500 focus-within:!ring-green-500',
            'lime' => '!border-lime-500 focus-within:!border-lime-500 focus-within:!ring-lime-500',
            'yellow' => '!border-yellow-500 focus-within:!border-yellow-500 focus-within:!ring-yellow-500',
            'amber' => '!border-amber-500 focus-within:!border-amber-500 focus-within:!ring-amber-500',
            'orange' => '!border-orange-500 focus-within:!border-orange-500 focus-within:!ring-orange-500',
            'slate' => '!border-slate-500 focus-within:!border-slate-500 focus-within:!ring-slate-500',
            'zinc' => '!border-zinc-500 focus-within:!border-zinc-500 focus-within:!ring-zinc-500',
            'neutral' => '!border-neutral-500 focus-within:!border-neutral-500 focus-within:!ring-neutral-500',
            'stone' => '!border-stone-500 focus-within:!border-stone-500 focus-within:!ring-stone-500',
            default => '!border-gray-500 focus-within:!border-gray-500 focus-within:!ring-gray-500',
        };
    }

    /**
     * A ring around something with no border of its own — a checkbox, an avatar.
     */
    public static function ring(string $color = 'danger'): string
    {
        return match (self::hue($color)) {
            'red' => '!ring-red-500',
            'rose' => '!ring-rose-500',
            'pink' => '!ring-pink-500',
            'fuchsia' => '!ring-fuchsia-500',
            'purple' => '!ring-purple-500',
            'violet' => '!ring-violet-500',
            'indigo' => '!ring-indigo-500',
            'blue' => '!ring-blue-500',
            'primary' => '!ring-primary-500',
            'sky' => '!ring-sky-500',
            'cyan' => '!ring-cyan-500',
            'teal' => '!ring-teal-500',
            'emerald' => '!ring-emerald-500',
            'green' => '!ring-green-500',
            'lime' => '!ring-lime-500',
            'yellow' => '!ring-yellow-500',
            'amber' => '!ring-amber-500',
            'orange' => '!ring-orange-500',
            'slate' => '!ring-slate-500',
            'zinc' => '!ring-zinc-500',
            'neutral' => '!ring-neutral-500',
            'stone' => '!ring-stone-500',
            default => '!ring-gray-500',
        };
    }

    /**
     * The track of a switch in this state: a tint and a ring, so the knob still reads.
     */
    public static function track(string $color = 'danger'): string
    {
        return match (self::hue($color)) {
            'red' => '!bg-red-100 dark:!bg-red-900/30 !ring-red-500',
            'rose' => '!bg-rose-100 dark:!bg-rose-900/30 !ring-rose-500',
            'pink' => '!bg-pink-100 dark:!bg-pink-900/30 !ring-pink-500',
            'fuchsia' => '!bg-fuchsia-100 dark:!bg-fuchsia-900/30 !ring-fuchsia-500',
            'purple' => '!bg-purple-100 dark:!bg-purple-900/30 !ring-purple-500',
            'violet' => '!bg-violet-100 dark:!bg-violet-900/30 !ring-violet-500',
            'indigo' => '!bg-indigo-100 dark:!bg-indigo-900/30 !ring-indigo-500',
            'blue' => '!bg-blue-100 dark:!bg-blue-900/30 !ring-blue-500',
            'primary' => '!bg-primary-100 dark:!bg-primary-900/30 !ring-primary-500',
            'sky' => '!bg-sky-100 dark:!bg-sky-900/30 !ring-sky-500',
            'cyan' => '!bg-cyan-100 dark:!bg-cyan-900/30 !ring-cyan-500',
            'teal' => '!bg-teal-100 dark:!bg-teal-900/30 !ring-teal-500',
            'emerald' => '!bg-emerald-100 dark:!bg-emerald-900/30 !ring-emerald-500',
            'green' => '!bg-green-100 dark:!bg-green-900/30 !ring-green-500',
            'lime' => '!bg-lime-100 dark:!bg-lime-900/30 !ring-lime-500',
            'yellow' => '!bg-yellow-100 dark:!bg-yellow-900/30 !ring-yellow-500',
            'amber' => '!bg-amber-100 dark:!bg-amber-900/30 !ring-amber-500',
            'orange' => '!bg-orange-100 dark:!bg-orange-900/30 !ring-orange-500',
            'slate' => '!bg-slate-100 dark:!bg-slate-900/30 !ring-slate-500',
            'zinc' => '!bg-zinc-100 dark:!bg-zinc-900/30 !ring-zinc-500',
            'neutral' => '!bg-neutral-100 dark:!bg-neutral-900/30 !ring-neutral-500',
            'stone' => '!bg-stone-100 dark:!bg-stone-900/30 !ring-stone-500',
            default => '!bg-gray-100 dark:!bg-gray-900/30 !ring-gray-500',
        };
    }

    /**
     * The text that names the state — a field error, the required asterisk. -600 on
     * white for the red family and the cool hues, -700 for the bright ones, -400 on dark.
     */
    public static function message(string $color = 'danger'): string
    {
        return match (self::hue($color)) {
            'red' => 'text-red-600 dark:text-red-400',
            'rose' => 'text-rose-600 dark:text-rose-400',
            'pink' => 'text-pink-600 dark:text-pink-400',
            'fuchsia' => 'text-fuchsia-600 dark:text-fuchsia-400',
            'purple' => 'text-purple-600 dark:text-purple-400',
            'violet' => 'text-violet-600 dark:text-violet-400',
            'indigo' => 'text-indigo-600 dark:text-indigo-400',
            'blue' => 'text-blue-600 dark:text-blue-400',
            'primary' => 'text-primary-600 dark:text-primary-400',
            'sky' => 'text-sky-700 dark:text-sky-400',
            'cyan' => 'text-cyan-700 dark:text-cyan-400',
            'teal' => 'text-teal-700 dark:text-teal-400',
            'emerald' => 'text-emerald-700 dark:text-emerald-400',
            'green' => 'text-green-700 dark:text-green-400',
            'lime' => 'text-lime-700 dark:text-lime-400',
            'yellow' => 'text-yellow-700 dark:text-yellow-400',
            'amber' => 'text-amber-700 dark:text-amber-400',
            'orange' => 'text-orange-700 dark:text-orange-400',
            'slate' => 'text-slate-600 dark:text-slate-400',
            'zinc' => 'text-zinc-600 dark:text-zinc-400',
            'neutral' => 'text-neutral-600 dark:text-neutral-400',
            'stone' => 'text-stone-600 dark:text-stone-400',
            default => 'text-gray-600 dark:text-gray-400',
        };
    }

    /**
     * A solid count or dot that asks to be seen — the bell's unread badge. White on
     * -600, or gray-950 on -400 for a bright hue, so the number reads on both.
     */
    public static function count(string $color = 'danger'): string
    {
        return match (self::hue($color)) {
            'red' => 'bg-red-600 text-white',
            'rose' => 'bg-rose-600 text-white',
            'pink' => 'bg-pink-600 text-white',
            'fuchsia' => 'bg-fuchsia-600 text-white',
            'purple' => 'bg-purple-600 text-white',
            'violet' => 'bg-violet-600 text-white',
            'indigo' => 'bg-indigo-600 text-white',
            'blue' => 'bg-blue-600 text-white',
            'primary' => 'bg-primary-600 text-white',
            'sky' => 'bg-sky-400 text-gray-950',
            'cyan' => 'bg-cyan-400 text-gray-950',
            'teal' => 'bg-teal-400 text-gray-950',
            'emerald' => 'bg-emerald-400 text-gray-950',
            'green' => 'bg-green-400 text-gray-950',
            'lime' => 'bg-lime-400 text-gray-950',
            'yellow' => 'bg-yellow-400 text-gray-950',
            'amber' => 'bg-amber-400 text-gray-950',
            'orange' => 'bg-orange-400 text-gray-950',
            'slate' => 'bg-slate-600 text-white',
            'zinc' => 'bg-zinc-600 text-white',
            'neutral' => 'bg-neutral-600 text-white',
            'stone' => 'bg-stone-600 text-white',
            default => 'bg-gray-600 text-white',
        };
    }

    /**
     * An icon button that turns into this state under the pointer — a remove or a
     * delete that is gray until you reach for it.
     */
    public static function hoverText(string $color = 'danger'): string
    {
        return match (self::hue($color)) {
            'red' => 'hover:text-red-600 dark:hover:text-red-400',
            'rose' => 'hover:text-rose-600 dark:hover:text-rose-400',
            'pink' => 'hover:text-pink-600 dark:hover:text-pink-400',
            'fuchsia' => 'hover:text-fuchsia-600 dark:hover:text-fuchsia-400',
            'purple' => 'hover:text-purple-600 dark:hover:text-purple-400',
            'violet' => 'hover:text-violet-600 dark:hover:text-violet-400',
            'indigo' => 'hover:text-indigo-600 dark:hover:text-indigo-400',
            'blue' => 'hover:text-blue-600 dark:hover:text-blue-400',
            'primary' => 'hover:text-primary-600 dark:hover:text-primary-400',
            'sky' => 'hover:text-sky-700 dark:hover:text-sky-400',
            'cyan' => 'hover:text-cyan-700 dark:hover:text-cyan-400',
            'teal' => 'hover:text-teal-700 dark:hover:text-teal-400',
            'emerald' => 'hover:text-emerald-700 dark:hover:text-emerald-400',
            'green' => 'hover:text-green-700 dark:hover:text-green-400',
            'lime' => 'hover:text-lime-700 dark:hover:text-lime-400',
            'yellow' => 'hover:text-yellow-700 dark:hover:text-yellow-400',
            'amber' => 'hover:text-amber-700 dark:hover:text-amber-400',
            'orange' => 'hover:text-orange-700 dark:hover:text-orange-400',
            'slate' => 'hover:text-slate-600 dark:hover:text-slate-400',
            'zinc' => 'hover:text-zinc-600 dark:hover:text-zinc-400',
            'neutral' => 'hover:text-neutral-600 dark:hover:text-neutral-400',
            'stone' => 'hover:text-stone-600 dark:hover:text-stone-400',
            default => 'hover:text-gray-600 dark:hover:text-gray-400',
        };
    }

    /**
     * An icon that carries this state at rest and deepens under the pointer — the
     * remove button of a repeater item.
     */
    public static function icon(string $color = 'danger'): string
    {
        return match (self::hue($color)) {
            'red' => 'text-red-500 hover:text-red-700 dark:text-red-400 dark:hover:text-red-300',
            'rose' => 'text-rose-500 hover:text-rose-700 dark:text-rose-400 dark:hover:text-rose-300',
            'pink' => 'text-pink-500 hover:text-pink-700 dark:text-pink-400 dark:hover:text-pink-300',
            'fuchsia' => 'text-fuchsia-500 hover:text-fuchsia-700 dark:text-fuchsia-400 dark:hover:text-fuchsia-300',
            'purple' => 'text-purple-500 hover:text-purple-700 dark:text-purple-400 dark:hover:text-purple-300',
            'violet' => 'text-violet-500 hover:text-violet-700 dark:text-violet-400 dark:hover:text-violet-300',
            'indigo' => 'text-indigo-500 hover:text-indigo-700 dark:text-indigo-400 dark:hover:text-indigo-300',
            'blue' => 'text-blue-500 hover:text-blue-700 dark:text-blue-400 dark:hover:text-blue-300',
            'primary' => 'text-primary-500 hover:text-primary-700 dark:text-primary-400 dark:hover:text-primary-300',
            'sky' => 'text-sky-700 hover:text-sky-800 dark:text-sky-400 dark:hover:text-sky-300',
            'cyan' => 'text-cyan-700 hover:text-cyan-800 dark:text-cyan-400 dark:hover:text-cyan-300',
            'teal' => 'text-teal-700 hover:text-teal-800 dark:text-teal-400 dark:hover:text-teal-300',
            'emerald' => 'text-emerald-700 hover:text-emerald-800 dark:text-emerald-400 dark:hover:text-emerald-300',
            'green' => 'text-green-700 hover:text-green-800 dark:text-green-400 dark:hover:text-green-300',
            'lime' => 'text-lime-700 hover:text-lime-800 dark:text-lime-400 dark:hover:text-lime-300',
            'yellow' => 'text-yellow-700 hover:text-yellow-800 dark:text-yellow-400 dark:hover:text-yellow-300',
            'amber' => 'text-amber-700 hover:text-amber-800 dark:text-amber-400 dark:hover:text-amber-300',
            'orange' => 'text-orange-700 hover:text-orange-800 dark:text-orange-400 dark:hover:text-orange-300',
            'slate' => 'text-slate-500 hover:text-slate-700 dark:text-slate-400 dark:hover:text-slate-300',
            'zinc' => 'text-zinc-500 hover:text-zinc-700 dark:text-zinc-400 dark:hover:text-zinc-300',
            'neutral' => 'text-neutral-500 hover:text-neutral-700 dark:text-neutral-400 dark:hover:text-neutral-300',
            'stone' => 'text-stone-500 hover:text-stone-700 dark:text-stone-400 dark:hover:text-stone-300',
            default => 'text-gray-500 hover:text-gray-700 dark:text-gray-400 dark:hover:text-gray-300',
        };
    }

    /**
     * A quiet icon button that takes a tint and this state's text under the pointer.
     */
    public static function hoverTint(string $color = 'danger'): string
    {
        return match (self::hue($color)) {
            'red' => 'hover:bg-red-50 hover:text-red-700 dark:hover:bg-red-900/30 dark:hover:text-red-400',
            'rose' => 'hover:bg-rose-50 hover:text-rose-700 dark:hover:bg-rose-900/30 dark:hover:text-rose-400',
            'pink' => 'hover:bg-pink-50 hover:text-pink-700 dark:hover:bg-pink-900/30 dark:hover:text-pink-400',
            'fuchsia' => 'hover:bg-fuchsia-50 hover:text-fuchsia-700 dark:hover:bg-fuchsia-900/30 dark:hover:text-fuchsia-400',
            'purple' => 'hover:bg-purple-50 hover:text-purple-700 dark:hover:bg-purple-900/30 dark:hover:text-purple-400',
            'violet' => 'hover:bg-violet-50 hover:text-violet-700 dark:hover:bg-violet-900/30 dark:hover:text-violet-400',
            'indigo' => 'hover:bg-indigo-50 hover:text-indigo-700 dark:hover:bg-indigo-900/30 dark:hover:text-indigo-400',
            'blue' => 'hover:bg-blue-50 hover:text-blue-700 dark:hover:bg-blue-900/30 dark:hover:text-blue-400',
            'primary' => 'hover:bg-primary-50 hover:text-primary-700 dark:hover:bg-primary-900/30 dark:hover:text-primary-400',
            'sky' => 'hover:bg-sky-50 hover:text-sky-700 dark:hover:bg-sky-900/30 dark:hover:text-sky-400',
            'cyan' => 'hover:bg-cyan-50 hover:text-cyan-700 dark:hover:bg-cyan-900/30 dark:hover:text-cyan-400',
            'teal' => 'hover:bg-teal-50 hover:text-teal-700 dark:hover:bg-teal-900/30 dark:hover:text-teal-400',
            'emerald' => 'hover:bg-emerald-50 hover:text-emerald-700 dark:hover:bg-emerald-900/30 dark:hover:text-emerald-400',
            'green' => 'hover:bg-green-50 hover:text-green-700 dark:hover:bg-green-900/30 dark:hover:text-green-400',
            'lime' => 'hover:bg-lime-50 hover:text-lime-700 dark:hover:bg-lime-900/30 dark:hover:text-lime-400',
            'yellow' => 'hover:bg-yellow-50 hover:text-yellow-700 dark:hover:bg-yellow-900/30 dark:hover:text-yellow-400',
            'amber' => 'hover:bg-amber-50 hover:text-amber-700 dark:hover:bg-amber-900/30 dark:hover:text-amber-400',
            'orange' => 'hover:bg-orange-50 hover:text-orange-700 dark:hover:bg-orange-900/30 dark:hover:text-orange-400',
            'slate' => 'hover:bg-slate-50 hover:text-slate-700 dark:hover:bg-slate-900/30 dark:hover:text-slate-400',
            'zinc' => 'hover:bg-zinc-50 hover:text-zinc-700 dark:hover:bg-zinc-900/30 dark:hover:text-zinc-400',
            'neutral' => 'hover:bg-neutral-50 hover:text-neutral-700 dark:hover:bg-neutral-900/30 dark:hover:text-neutral-400',
            'stone' => 'hover:bg-stone-50 hover:text-stone-700 dark:hover:bg-stone-900/30 dark:hover:text-stone-400',
            default => 'hover:bg-gray-50 hover:text-gray-700 dark:hover:bg-gray-900/30 dark:hover:text-gray-400',
        };
    }

    /**
     * A menu item in this state — the delete at the bottom of a row's menu.
     */
    public static function menuItem(string $color = 'danger'): string
    {
        return match (self::hue($color)) {
            'red' => 'text-red-700 hover:bg-red-50 dark:text-red-400 dark:hover:bg-red-900/30',
            'rose' => 'text-rose-700 hover:bg-rose-50 dark:text-rose-400 dark:hover:bg-rose-900/30',
            'pink' => 'text-pink-700 hover:bg-pink-50 dark:text-pink-400 dark:hover:bg-pink-900/30',
            'fuchsia' => 'text-fuchsia-700 hover:bg-fuchsia-50 dark:text-fuchsia-400 dark:hover:bg-fuchsia-900/30',
            'purple' => 'text-purple-700 hover:bg-purple-50 dark:text-purple-400 dark:hover:bg-purple-900/30',
            'violet' => 'text-violet-700 hover:bg-violet-50 dark:text-violet-400 dark:hover:bg-violet-900/30',
            'indigo' => 'text-indigo-700 hover:bg-indigo-50 dark:text-indigo-400 dark:hover:bg-indigo-900/30',
            'blue' => 'text-blue-700 hover:bg-blue-50 dark:text-blue-400 dark:hover:bg-blue-900/30',
            'primary' => 'text-primary-700 hover:bg-primary-50 dark:text-primary-400 dark:hover:bg-primary-900/30',
            'sky' => 'text-sky-700 hover:bg-sky-50 dark:text-sky-400 dark:hover:bg-sky-900/30',
            'cyan' => 'text-cyan-700 hover:bg-cyan-50 dark:text-cyan-400 dark:hover:bg-cyan-900/30',
            'teal' => 'text-teal-700 hover:bg-teal-50 dark:text-teal-400 dark:hover:bg-teal-900/30',
            'emerald' => 'text-emerald-700 hover:bg-emerald-50 dark:text-emerald-400 dark:hover:bg-emerald-900/30',
            'green' => 'text-green-700 hover:bg-green-50 dark:text-green-400 dark:hover:bg-green-900/30',
            'lime' => 'text-lime-700 hover:bg-lime-50 dark:text-lime-400 dark:hover:bg-lime-900/30',
            'yellow' => 'text-yellow-700 hover:bg-yellow-50 dark:text-yellow-400 dark:hover:bg-yellow-900/30',
            'amber' => 'text-amber-700 hover:bg-amber-50 dark:text-amber-400 dark:hover:bg-amber-900/30',
            'orange' => 'text-orange-700 hover:bg-orange-50 dark:text-orange-400 dark:hover:bg-orange-900/30',
            'slate' => 'text-slate-700 hover:bg-slate-50 dark:text-slate-400 dark:hover:bg-slate-900/30',
            'zinc' => 'text-zinc-700 hover:bg-zinc-50 dark:text-zinc-400 dark:hover:bg-zinc-900/30',
            'neutral' => 'text-neutral-700 hover:bg-neutral-50 dark:text-neutral-400 dark:hover:bg-neutral-900/30',
            'stone' => 'text-stone-700 hover:bg-stone-50 dark:text-stone-400 dark:hover:bg-stone-900/30',
            default => 'text-gray-700 hover:bg-gray-50 dark:text-gray-400 dark:hover:bg-gray-900/30',
        };
    }

    /**
     * A banner across a page that something is not as usual — an unsaved draft.
     */
    public static function banner(string $color = 'warning'): string
    {
        return match (self::hue($color)) {
            'red' => 'bg-red-50 text-red-900 ring-red-200 dark:bg-red-400/10 dark:text-red-200 dark:ring-red-400/30',
            'rose' => 'bg-rose-50 text-rose-900 ring-rose-200 dark:bg-rose-400/10 dark:text-rose-200 dark:ring-rose-400/30',
            'pink' => 'bg-pink-50 text-pink-900 ring-pink-200 dark:bg-pink-400/10 dark:text-pink-200 dark:ring-pink-400/30',
            'fuchsia' => 'bg-fuchsia-50 text-fuchsia-900 ring-fuchsia-200 dark:bg-fuchsia-400/10 dark:text-fuchsia-200 dark:ring-fuchsia-400/30',
            'purple' => 'bg-purple-50 text-purple-900 ring-purple-200 dark:bg-purple-400/10 dark:text-purple-200 dark:ring-purple-400/30',
            'violet' => 'bg-violet-50 text-violet-900 ring-violet-200 dark:bg-violet-400/10 dark:text-violet-200 dark:ring-violet-400/30',
            'indigo' => 'bg-indigo-50 text-indigo-900 ring-indigo-200 dark:bg-indigo-400/10 dark:text-indigo-200 dark:ring-indigo-400/30',
            'blue' => 'bg-blue-50 text-blue-900 ring-blue-200 dark:bg-blue-400/10 dark:text-blue-200 dark:ring-blue-400/30',
            'primary' => 'bg-primary-50 text-primary-900 ring-primary-200 dark:bg-primary-400/10 dark:text-primary-200 dark:ring-primary-400/30',
            'sky' => 'bg-sky-50 text-sky-900 ring-sky-200 dark:bg-sky-400/10 dark:text-sky-200 dark:ring-sky-400/30',
            'cyan' => 'bg-cyan-50 text-cyan-900 ring-cyan-200 dark:bg-cyan-400/10 dark:text-cyan-200 dark:ring-cyan-400/30',
            'teal' => 'bg-teal-50 text-teal-900 ring-teal-200 dark:bg-teal-400/10 dark:text-teal-200 dark:ring-teal-400/30',
            'emerald' => 'bg-emerald-50 text-emerald-900 ring-emerald-200 dark:bg-emerald-400/10 dark:text-emerald-200 dark:ring-emerald-400/30',
            'green' => 'bg-green-50 text-green-900 ring-green-200 dark:bg-green-400/10 dark:text-green-200 dark:ring-green-400/30',
            'lime' => 'bg-lime-50 text-lime-900 ring-lime-200 dark:bg-lime-400/10 dark:text-lime-200 dark:ring-lime-400/30',
            'yellow' => 'bg-yellow-50 text-yellow-900 ring-yellow-200 dark:bg-yellow-400/10 dark:text-yellow-200 dark:ring-yellow-400/30',
            'amber' => 'bg-amber-50 text-amber-900 ring-amber-200 dark:bg-amber-400/10 dark:text-amber-200 dark:ring-amber-400/30',
            'orange' => 'bg-orange-50 text-orange-900 ring-orange-200 dark:bg-orange-400/10 dark:text-orange-200 dark:ring-orange-400/30',
            'slate' => 'bg-slate-50 text-slate-900 ring-slate-200 dark:bg-slate-400/10 dark:text-slate-200 dark:ring-slate-400/30',
            'zinc' => 'bg-zinc-50 text-zinc-900 ring-zinc-200 dark:bg-zinc-400/10 dark:text-zinc-200 dark:ring-zinc-400/30',
            'neutral' => 'bg-neutral-50 text-neutral-900 ring-neutral-200 dark:bg-neutral-400/10 dark:text-neutral-200 dark:ring-neutral-400/30',
            'stone' => 'bg-stone-50 text-stone-900 ring-stone-200 dark:bg-stone-400/10 dark:text-stone-200 dark:ring-stone-400/30',
            default => 'bg-gray-50 text-gray-900 ring-gray-200 dark:bg-gray-400/10 dark:text-gray-200 dark:ring-gray-400/30',
        };
    }

    /**
     * The same banner, louder — something that applies to everything you do until it
     * ends, such as impersonating another user.
     */
    public static function bannerStrong(string $color = 'warning'): string
    {
        return match (self::hue($color)) {
            'red' => 'bg-red-100 text-red-900 ring-red-300 dark:bg-red-400/15 dark:text-red-200 dark:ring-red-400/30',
            'rose' => 'bg-rose-100 text-rose-900 ring-rose-300 dark:bg-rose-400/15 dark:text-rose-200 dark:ring-rose-400/30',
            'pink' => 'bg-pink-100 text-pink-900 ring-pink-300 dark:bg-pink-400/15 dark:text-pink-200 dark:ring-pink-400/30',
            'fuchsia' => 'bg-fuchsia-100 text-fuchsia-900 ring-fuchsia-300 dark:bg-fuchsia-400/15 dark:text-fuchsia-200 dark:ring-fuchsia-400/30',
            'purple' => 'bg-purple-100 text-purple-900 ring-purple-300 dark:bg-purple-400/15 dark:text-purple-200 dark:ring-purple-400/30',
            'violet' => 'bg-violet-100 text-violet-900 ring-violet-300 dark:bg-violet-400/15 dark:text-violet-200 dark:ring-violet-400/30',
            'indigo' => 'bg-indigo-100 text-indigo-900 ring-indigo-300 dark:bg-indigo-400/15 dark:text-indigo-200 dark:ring-indigo-400/30',
            'blue' => 'bg-blue-100 text-blue-900 ring-blue-300 dark:bg-blue-400/15 dark:text-blue-200 dark:ring-blue-400/30',
            'primary' => 'bg-primary-100 text-primary-900 ring-primary-300 dark:bg-primary-400/15 dark:text-primary-200 dark:ring-primary-400/30',
            'sky' => 'bg-sky-100 text-sky-900 ring-sky-300 dark:bg-sky-400/15 dark:text-sky-200 dark:ring-sky-400/30',
            'cyan' => 'bg-cyan-100 text-cyan-900 ring-cyan-300 dark:bg-cyan-400/15 dark:text-cyan-200 dark:ring-cyan-400/30',
            'teal' => 'bg-teal-100 text-teal-900 ring-teal-300 dark:bg-teal-400/15 dark:text-teal-200 dark:ring-teal-400/30',
            'emerald' => 'bg-emerald-100 text-emerald-900 ring-emerald-300 dark:bg-emerald-400/15 dark:text-emerald-200 dark:ring-emerald-400/30',
            'green' => 'bg-green-100 text-green-900 ring-green-300 dark:bg-green-400/15 dark:text-green-200 dark:ring-green-400/30',
            'lime' => 'bg-lime-100 text-lime-900 ring-lime-300 dark:bg-lime-400/15 dark:text-lime-200 dark:ring-lime-400/30',
            'yellow' => 'bg-yellow-100 text-yellow-900 ring-yellow-300 dark:bg-yellow-400/15 dark:text-yellow-200 dark:ring-yellow-400/30',
            'amber' => 'bg-amber-100 text-amber-900 ring-amber-300 dark:bg-amber-400/15 dark:text-amber-200 dark:ring-amber-400/30',
            'orange' => 'bg-orange-100 text-orange-900 ring-orange-300 dark:bg-orange-400/15 dark:text-orange-200 dark:ring-orange-400/30',
            'slate' => 'bg-slate-100 text-slate-900 ring-slate-300 dark:bg-slate-400/15 dark:text-slate-200 dark:ring-slate-400/30',
            'zinc' => 'bg-zinc-100 text-zinc-900 ring-zinc-300 dark:bg-zinc-400/15 dark:text-zinc-200 dark:ring-zinc-400/30',
            'neutral' => 'bg-neutral-100 text-neutral-900 ring-neutral-300 dark:bg-neutral-400/15 dark:text-neutral-200 dark:ring-neutral-400/30',
            'stone' => 'bg-stone-100 text-stone-900 ring-stone-300 dark:bg-stone-400/15 dark:text-stone-200 dark:ring-stone-400/30',
            default => 'bg-gray-100 text-gray-900 ring-gray-300 dark:bg-gray-400/15 dark:text-gray-200 dark:ring-gray-400/30',
        };
    }

    /**
     * The button a banner offers — solid -400 with gray-950 text in both themes.
     */
    public static function bannerAction(string $color = 'warning'): string
    {
        return match (self::hue($color)) {
            'red' => 'bg-red-400 text-gray-950 hover:bg-red-300 focus-visible:ring-red-500',
            'rose' => 'bg-rose-400 text-gray-950 hover:bg-rose-300 focus-visible:ring-rose-500',
            'pink' => 'bg-pink-400 text-gray-950 hover:bg-pink-300 focus-visible:ring-pink-500',
            'fuchsia' => 'bg-fuchsia-400 text-gray-950 hover:bg-fuchsia-300 focus-visible:ring-fuchsia-500',
            'purple' => 'bg-purple-400 text-gray-950 hover:bg-purple-300 focus-visible:ring-purple-500',
            'violet' => 'bg-violet-400 text-gray-950 hover:bg-violet-300 focus-visible:ring-violet-500',
            'indigo' => 'bg-indigo-400 text-gray-950 hover:bg-indigo-300 focus-visible:ring-indigo-500',
            'blue' => 'bg-blue-400 text-gray-950 hover:bg-blue-300 focus-visible:ring-blue-500',
            'primary' => 'bg-primary-400 text-gray-950 hover:bg-primary-300 focus-visible:ring-primary-500',
            'sky' => 'bg-sky-400 text-gray-950 hover:bg-sky-300 focus-visible:ring-sky-500',
            'cyan' => 'bg-cyan-400 text-gray-950 hover:bg-cyan-300 focus-visible:ring-cyan-500',
            'teal' => 'bg-teal-400 text-gray-950 hover:bg-teal-300 focus-visible:ring-teal-500',
            'emerald' => 'bg-emerald-400 text-gray-950 hover:bg-emerald-300 focus-visible:ring-emerald-500',
            'green' => 'bg-green-400 text-gray-950 hover:bg-green-300 focus-visible:ring-green-500',
            'lime' => 'bg-lime-400 text-gray-950 hover:bg-lime-300 focus-visible:ring-lime-500',
            'yellow' => 'bg-yellow-400 text-gray-950 hover:bg-yellow-300 focus-visible:ring-yellow-500',
            'amber' => 'bg-amber-400 text-gray-950 hover:bg-amber-300 focus-visible:ring-amber-500',
            'orange' => 'bg-orange-400 text-gray-950 hover:bg-orange-300 focus-visible:ring-orange-500',
            'slate' => 'bg-slate-400 text-gray-950 hover:bg-slate-300 focus-visible:ring-slate-500',
            'zinc' => 'bg-zinc-400 text-gray-950 hover:bg-zinc-300 focus-visible:ring-zinc-500',
            'neutral' => 'bg-neutral-400 text-gray-950 hover:bg-neutral-300 focus-visible:ring-neutral-500',
            'stone' => 'bg-stone-400 text-gray-950 hover:bg-stone-300 focus-visible:ring-stone-500',
            default => 'bg-gray-400 text-gray-950 hover:bg-gray-300 focus-visible:ring-gray-500',
        };
    }

    /**
     * The quieter second choice in a banner.
     */
    public static function bannerLink(string $color = 'warning'): string
    {
        return match (self::hue($color)) {
            'red' => 'text-red-900 hover:bg-red-100 dark:text-red-200 dark:hover:bg-red-400/15',
            'rose' => 'text-rose-900 hover:bg-rose-100 dark:text-rose-200 dark:hover:bg-rose-400/15',
            'pink' => 'text-pink-900 hover:bg-pink-100 dark:text-pink-200 dark:hover:bg-pink-400/15',
            'fuchsia' => 'text-fuchsia-900 hover:bg-fuchsia-100 dark:text-fuchsia-200 dark:hover:bg-fuchsia-400/15',
            'purple' => 'text-purple-900 hover:bg-purple-100 dark:text-purple-200 dark:hover:bg-purple-400/15',
            'violet' => 'text-violet-900 hover:bg-violet-100 dark:text-violet-200 dark:hover:bg-violet-400/15',
            'indigo' => 'text-indigo-900 hover:bg-indigo-100 dark:text-indigo-200 dark:hover:bg-indigo-400/15',
            'blue' => 'text-blue-900 hover:bg-blue-100 dark:text-blue-200 dark:hover:bg-blue-400/15',
            'primary' => 'text-primary-900 hover:bg-primary-100 dark:text-primary-200 dark:hover:bg-primary-400/15',
            'sky' => 'text-sky-900 hover:bg-sky-100 dark:text-sky-200 dark:hover:bg-sky-400/15',
            'cyan' => 'text-cyan-900 hover:bg-cyan-100 dark:text-cyan-200 dark:hover:bg-cyan-400/15',
            'teal' => 'text-teal-900 hover:bg-teal-100 dark:text-teal-200 dark:hover:bg-teal-400/15',
            'emerald' => 'text-emerald-900 hover:bg-emerald-100 dark:text-emerald-200 dark:hover:bg-emerald-400/15',
            'green' => 'text-green-900 hover:bg-green-100 dark:text-green-200 dark:hover:bg-green-400/15',
            'lime' => 'text-lime-900 hover:bg-lime-100 dark:text-lime-200 dark:hover:bg-lime-400/15',
            'yellow' => 'text-yellow-900 hover:bg-yellow-100 dark:text-yellow-200 dark:hover:bg-yellow-400/15',
            'amber' => 'text-amber-900 hover:bg-amber-100 dark:text-amber-200 dark:hover:bg-amber-400/15',
            'orange' => 'text-orange-900 hover:bg-orange-100 dark:text-orange-200 dark:hover:bg-orange-400/15',
            'slate' => 'text-slate-900 hover:bg-slate-100 dark:text-slate-200 dark:hover:bg-slate-400/15',
            'zinc' => 'text-zinc-900 hover:bg-zinc-100 dark:text-zinc-200 dark:hover:bg-zinc-400/15',
            'neutral' => 'text-neutral-900 hover:bg-neutral-100 dark:text-neutral-200 dark:hover:bg-neutral-400/15',
            'stone' => 'text-stone-900 hover:bg-stone-100 dark:text-stone-200 dark:hover:bg-stone-400/15',
            default => 'text-gray-900 hover:bg-gray-100 dark:text-gray-200 dark:hover:bg-gray-400/15',
        };
    }

    /**
     * The hue a surface is drawn in: the role's configured hue, `gray` for its
     * `secondary` alias, and the role's shipped hue for anything with no scale.
     */
    private static function hue(string $color): string
    {
        $hue = SemanticPalette::hue($color);

        return match ($hue) {
            'secondary' => 'gray',
            'white', 'black' => SemanticPalette::ROLES[$color] ?? 'gray',
            default => $hue,
        };
    }
}
