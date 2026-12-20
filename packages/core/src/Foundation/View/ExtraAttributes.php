<?php

declare(strict_types=1);

namespace NyonCode\WireCore\Foundation\View;

use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\Arr;
use Stringable;

/**
 * Attributes an author handed a component, as attribute text for a tag the view
 * opened — `extraAttributes()` on the outer element, `extraInputAttributes()` on
 * the input.
 *
 * **One `class`, always.** A tag that builds its own class list and then echoes
 * an author's `class` as well carries the attribute twice, and the browser keeps
 * only the first: depending on which came first, the author's class was thrown
 * away or the component's own styling was. Both shipped. So a view that has its
 * own classes hands them in through {@see self::withClass()}, and this emits the
 * single merged `class` — the component's first, the author's after.
 *
 * **Values.** `false` and `null` leave the attribute out, `true` writes it bare
 * (`readonly`), anything else is escaped with `e()`. A `class` value may be a
 * string or a list in `@class` form (`['a', 'b' => $on]`).
 *
 * Rendered through the `@wireExtraAttributes` directive rather than an
 * `@include`, and the difference is measurable rather than stylistic: an include
 * is a view render, and the surface that needs this most —
 * `field-wrapper-start` — runs once per field of every form. Routing it through
 * a partial moved a text field from three renders to four, which
 * `FormRenderCountTest` measures on purpose. A directive compiles inline and
 * costs nothing, so one owner and the hot path stop being a trade.
 *
 * Building attribute text in PHP is the one thing this does that a Blade loop
 * would otherwise do; it is the same shape Laravel's own `ComponentAttributeBag`
 * uses, and the escaping is the same `e()`. **Markup is still Blade's** — this
 * emits attributes onto a tag somebody else opened, and cannot open one:
 * {@see self::isSafeName()} refuses a name that is not a plain attribute, and
 * every value is escaped.
 */
final class ExtraAttributes implements Htmlable
{
    /**
     * `array-key`, not `string`, and that is the point of the guard in
     * {@see self::toHtml()}: PHP casts a decimal-string key to an int on the way
     * into an array, so `extraAttributes(['0' => 'x'])` arrives here keyed `0`.
     * A name that is not a string is not an attribute name.
     *
     * @param  array<array-key, mixed>  $attributes
     * @param  array<array-key, mixed>|string  $ownClasses  the tag's own classes, `@class` form
     */
    private function __construct(
        private readonly array $attributes,
        private readonly array|string $ownClasses = [],
    ) {}

    /**
     * Read the outer-element attributes off a component, or none from anything
     * that has none.
     *
     * A caller may pass a layout element that never had the trait — the schema
     * `Callout` renders the same partial as the forms `Alert` — so a missing
     * getter is an empty list rather than a fatal.
     */
    public static function for(mixed $component): self
    {
        return self::read($component, 'getExtraAttributes');
    }

    /** The input-element counterpart: what `extraInputAttributes()` was given. */
    public static function forInput(mixed $component): self
    {
        return self::read($component, 'getExtraInputAttributes');
    }

    /**
     * The same rendering for a caller holding the array rather than the component.
     *
     * A table column is the one: it stores what an author passed and hands the
     * cell a string, so it reaches this from the other end.
     *
     * @param  array<array-key, mixed>  $attributes
     */
    public static function fromArray(array $attributes): self
    {
        return new self($attributes);
    }

    /**
     * What `@wireExtraAttributes($component, [own classes])` compiles to.
     *
     * @param  array<array-key, mixed>|string  $ownClasses
     */
    public static function render(mixed $component, array|string $ownClasses = []): string
    {
        return self::for($component)->withClass($ownClasses)->toHtml();
    }

    /**
     * The tag's own classes, merged ahead of the author's into one `class`.
     *
     * @param  array<array-key, mixed>|string  $ownClasses  a string, or a list in `@class` form
     */
    public function withClass(array|string $ownClasses): self
    {
        return new self($this->attributes, $ownClasses);
    }

    /**
     * Only the author's `class`, resolved — for a caller that assembles the
     * class list in PHP and renders the rest through {@see self::withoutClass()}.
     */
    public function classes(): string
    {
        return self::classString($this->attributes['class'] ?? null);
    }

    /** The same attributes less `class`, which the caller has taken elsewhere. */
    public function withoutClass(): self
    {
        $attributes = $this->attributes;
        unset($attributes['class']);

        return new self($attributes, $this->ownClasses);
    }

    public function toHtml(): string
    {
        // Collapsed: an empty conditional class (a field with no span) would
        // otherwise leave a double space behind.
        $class = trim((string) preg_replace('/\s+/', ' ', self::classString($this->ownClasses).' '.$this->classes()));
        $html = $class !== '' ? ' class="'.e($class).'"' : '';

        foreach ($this->attributes as $name => $value) {
            if ($name === 'class' || ! is_string($name) || ! self::isSafeName($name)) {
                continue;
            }

            if ($value === false || $value === null) {
                continue;
            }

            $html .= $value === true ? ' '.$name : ' '.$name.'="'.e(self::scalar($value)).'"';
        }

        return $html;
    }

    private static function read(mixed $component, string $getter): self
    {
        if (! is_object($component) || ! method_exists($component, $getter)) {
            return new self([]);
        }

        $attributes = $component->{$getter}();

        return new self(is_array($attributes) ? $attributes : []);
    }

    /** `@class` semantics: a string as it is, a list through Laravel's own resolver. */
    private static function classString(mixed $classes): string
    {
        if (is_array($classes)) {
            return Arr::toCssClasses($classes);
        }

        return is_string($classes) ? trim($classes) : '';
    }

    private static function scalar(mixed $value): string
    {
        if (is_scalar($value) || $value instanceof Stringable) {
            return (string) $value;
        }

        // An array or an object has no attribute spelling of its own; JSON is
        // what Alpine and a `data-*` reader expect from one.
        return (string) json_encode($value);
    }

    /**
     * A plain HTML attribute name, and nothing that could end the tag.
     *
     * Values are escaped, so the only way out of the attribute would be through
     * the *name* — which nothing in this framework generates dynamically, but a
     * component may set from an array an application built. Letters, digits,
     * `-`, `_`, `.`, `:` and `@` cover `data-*`, `aria-*`, `wire:*`, `x-*` and
     * Alpine's `@click` / `:class` shorthands.
     */
    private static function isSafeName(string $name): bool
    {
        return preg_match('/^[A-Za-z_:@][A-Za-z0-9_:.@-]*$/', $name) === 1;
    }
}
