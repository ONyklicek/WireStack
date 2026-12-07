<?php

declare(strict_types=1);

namespace NyonCode\WireCore\Foundation\Concerns;

use Closure;

/**
 * Text placed before and after a value — a currency sign, a unit.
 *
 * The one owner of `prefix()` / `suffix()`: a form field draws them inside its
 * input ({@see HasPrefixAndSuffix}, which adds icons and actions on top), a
 * table column around the cell's text. Either may be a Closure; the host
 * provides `evaluate()` and passes whatever context it has (a column hands in
 * the row's `$record`).
 */
trait HasAffixText
{
    protected string|Closure|null $prefix = null;

    protected string|Closure|null $suffix = null;

    /** Set the text placed before the value (a string or a Closure). */
    public function prefix(string|Closure|null $prefix): static
    {
        $this->prefix = $prefix;

        return $this;
    }

    /** Set the text placed after the value (a string or a Closure). */
    public function suffix(string|Closure|null $suffix): static
    {
        $this->suffix = $suffix;

        return $this;
    }

    public function getPrefix(): ?string
    {
        return $this->evaluate($this->prefix);
    }

    public function getSuffix(): ?string
    {
        return $this->evaluate($this->suffix);
    }
}
