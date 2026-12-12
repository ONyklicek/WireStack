<?php

declare(strict_types=1);

namespace NyonCode\WireCore\Foundation\Html;

use Closure;
use NyonCode\WireCore\Exceptions\HtmlPolicyException;

/**
 * What one attribute's value must look like to be kept — on an HTML element
 * ({@see HtmlPolicy::allowElement()}) or on a TipTap JSON node or mark.
 *
 * The same vocabulary serves both, so a custom node declares its rule once and
 * the stored JSON and the HTML it renders to are held to the same thing:
 *
 * ```php
 * AttributeRule::pattern('/^[0-9a-hjkmnp-tv-z]{26}$/i')   // a regex the value must match
 * AttributeRule::oneOf(['note', 'warning'])    // one of these values
 * AttributeRule::url()                         // a link: the policy's link schemes
 * AttributeRule::mediaUrl()                    // a source: the policy's media schemes
 * AttributeRule::using(fn ($value) => …)       // your own check, returning bool
 * ```
 *
 * Wherever a rule is accepted, the short forms work too: a regex string is
 * {@see pattern()}, a list is {@see oneOf()}, a Closure is {@see using()}.
 *
 * A value that fails its rule is dropped. A {@see required()} attribute that
 * fails, or is missing, drops the whole node or mark instead — a document
 * reference with no valid id is not a reference.
 *
 * An immutable value: {@see required()} returns a copy.
 */
final class AttributeRule
{
    private const PATTERN = 'pattern';

    private const ONE_OF = 'oneOf';

    private const LINK = 'link';

    private const MEDIA = 'media';

    private const USING = 'using';

    private const STRING = 'string';

    private const INTEGER = 'integer';

    private const INTEGER_LIST = 'integerList';

    private const CLASSES = 'classes';

    private const FIXED = 'fixed';

    private function __construct(
        private readonly string $kind,
        private readonly mixed $argument = null,
        private readonly bool $required = false,
    ) {}

    /** The value must match this regex (delimiters included); it is kept as it was. */
    public static function pattern(string $regex): self
    {
        if (@preg_match($regex, '') === false) {
            throw HtmlPolicyException::invalidPattern($regex);
        }

        return new self(self::PATTERN, $regex);
    }

    /**
     * The value must be one of these. `"2"` matches `2`, and what is kept is the
     * listed value, so a stored document reads back in the listed type.
     *
     * @param  array<mixed>  $values  A list of strings, integers, floats or booleans.
     */
    public static function oneOf(array $values): self
    {
        if ($values === [] || ! array_is_list($values) || array_filter($values, fn (mixed $v): bool => ! is_scalar($v)) !== []) {
            throw HtmlPolicyException::invalidChoices();
        }

        return new self(self::ONE_OF, $values);
    }

    /** A link target: kept only with a scheme the policy allows for links ({@see HtmlPolicy::linkSchemes()}). */
    public static function url(): self
    {
        return new self(self::LINK);
    }

    /** A media source: kept only with a scheme the policy allows for media ({@see HtmlPolicy::mediaSchemes()}). */
    public static function mediaUrl(): self
    {
        return new self(self::MEDIA);
    }

    /**
     * Your own check: `fn (mixed $value): bool`. The value is kept as it was when
     * it returns true. In a JSON document the value may be an array.
     */
    public static function using(Closure $check): self
    {
        return new self(self::USING, $check);
    }

    /** Any string or number, kept as a string. */
    public static function string(): self
    {
        return new self(self::STRING);
    }

    /** A whole number, kept as an integer, optionally within bounds. */
    public static function integer(?int $min = null, ?int $max = null): self
    {
        return new self(self::INTEGER, [$min, $max]);
    }

    /** A list of integers or nulls — a table's column widths. */
    public static function integerList(): self
    {
        return new self(self::INTEGER_LIST);
    }

    /** Class tokens, reduced to the ones the policy allows ({@see HtmlPolicy::allowClasses()}). */
    public static function classes(): self
    {
        return new self(self::CLASSES);
    }

    /** Always this value, whatever was sent and whether anything was — a link's `rel`. */
    public static function fixed(string $value): self
    {
        return new self(self::FIXED, $value);
    }

    /**
     * A rule from any of its accepted forms: an AttributeRule, a regex string,
     * a list of allowed values, or a Closure(mixed): bool.
     */
    public static function from(mixed $rule, string $attribute = ''): self
    {
        return match (true) {
            $rule instanceof self => $rule,
            is_string($rule) => self::pattern($rule),
            is_array($rule) => self::oneOf($rule),
            $rule instanceof Closure => self::using($rule),
            default => throw HtmlPolicyException::invalidRule($attribute, $rule),
        };
    }

    /** A node or mark whose value is missing or fails this rule is dropped whole. */
    public function required(bool $condition = true): self
    {
        return new self($this->kind, $this->argument, $condition);
    }

    public function isRequired(): bool
    {
        return $this->required;
    }

    /** The value a {@see fixed()} rule always writes, or null for any other rule. */
    public function fixedValue(): ?string
    {
        return $this->kind === self::FIXED ? $this->argument : null;
    }

    /**
     * The value as it may be kept, or null when it may not be kept at all.
     *
     * @param  HtmlPolicy  $policy  Whose schemes a URL rule, and whose classes a class rule, answers to.
     */
    public function apply(mixed $value, HtmlPolicy $policy): mixed
    {
        return match ($this->kind) {
            self::USING => ($this->argument)($value) === true ? $value : null,
            self::INTEGER_LIST => $this->integerListValue($value),
            self::FIXED => $this->argument,
            default => is_scalar($value) ? $this->scalar($value, $policy) : null,
        };
    }

    /** The value as an HTML attribute may carry it, or null when it may not. */
    public function applyToHtml(string $value, HtmlPolicy $policy): ?string
    {
        $kept = $this->apply($value, $policy);

        return is_scalar($kept) ? (string) $kept : null;
    }

    /** Identifies the rule, so a policy holding it can be cached by what it allows. */
    public function key(): string
    {
        $argument = $this->argument instanceof Closure
            ? 'closure#'.spl_object_id($this->argument)
            : serialize($this->argument);

        return $this->kind.':'.$argument.($this->required ? '!' : '');
    }

    private function scalar(string|int|float|bool $value, HtmlPolicy $policy): mixed
    {
        $string = (string) $value;

        return match ($this->kind) {
            self::PATTERN => preg_match($this->argument, $string) === 1 ? $value : null,
            self::ONE_OF => $this->choice($value),
            self::LINK => $policy->sanitizeLinkUrl($string),
            self::MEDIA => $policy->sanitizeMediaUrl($string),
            self::INTEGER => $this->integerValue($value),
            self::CLASSES => $policy->filterClasses($string),
            default => $string,
        };
    }

    private function choice(string|int|float|bool $value): string|int|float|bool|null
    {
        foreach ($this->argument as $allowed) {
            if ($allowed === $value) {
                return $allowed;
            }
        }

        // A boolean only ever matches itself: `true` is not "1".
        if (is_bool($value)) {
            return null;
        }

        foreach ($this->argument as $allowed) {
            if (! is_bool($allowed) && (string) $allowed === (string) $value) {
                return $allowed;
            }
        }

        return null;
    }

    private function integerValue(string|int|float|bool $value): ?int
    {
        $int = filter_var($value, FILTER_VALIDATE_INT);
        [$min, $max] = $this->argument;

        if ($int === false || ($min !== null && $int < $min) || ($max !== null && $int > $max)) {
            return null;
        }

        return $int;
    }

    /** @return list<int|null>|null */
    private function integerListValue(mixed $value): ?array
    {
        if (! is_array($value) || ! array_is_list($value)) {
            return null;
        }

        foreach ($value as $item) {
            if (! is_int($item) && $item !== null) {
                return null;
            }
        }

        return $value;
    }
}
