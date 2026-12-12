<?php

declare(strict_types=1);

namespace NyonCode\WireCore\Exceptions;

use InvalidArgumentException;
use NyonCode\WireCore\Foundation\Contracts\WireException;

/**
 * Thrown when a rich-content allow-list is declared with a rule that cannot be
 * applied — a regex that does not compile, an empty list of allowed values, a
 * value that is not a rule at all.
 *
 * It throws where the rule is written, at boot, rather than when the first
 * document is saved: a rule that silently allowed nothing would drop the
 * attribute from every document, and the first sign would be content quietly
 * missing weeks later.
 */
final class HtmlPolicyException extends InvalidArgumentException implements WireException
{
    /** A pattern that is not a compilable PCRE regex. */
    public static function invalidPattern(string $pattern): self
    {
        return new self(
            "[{$pattern}] is not a valid regular expression. An attribute pattern is a full PCRE "
            ."regex with delimiters, e.g. '/^[0-9a-hjkmnp-tv-z]{26}$/i'. For a URL use AttributeRule::url()."
        );
    }

    /** A oneOf() with nothing in it, or something that is not a scalar. */
    public static function invalidChoices(): self
    {
        return new self('AttributeRule::oneOf() needs a non-empty list of strings, integers, floats or booleans.');
    }

    /** Something given where an attribute rule was expected. */
    public static function invalidRule(string $attribute, mixed $rule): self
    {
        $given = get_debug_type($rule);

        return new self(
            "The rule for attribute [{$attribute}] is a {$given}. Use an AttributeRule, a regex string, "
            .'a list of allowed values or a Closure(mixed): bool.'
        );
    }
}
