<?php

declare(strict_types=1);

namespace NyonCode\WireForms\Concerns;

use Closure;
use NyonCode\WireCore\Foundation\Support\EnumResolver;
use NyonCode\WireForms\Components\Field;

/**
 * A line of helper text under each option of a choice list.
 *
 * Shared by the fields that lay their options out as rows with room for a
 * second line: Radio, CheckboxList, and Select — whose combobox list and touch
 * sheet draw it under the label. The browser's own `<select>` has no room for
 * it, so a native control shows the labels alone. The search of a list finds
 * an option by its description too.
 *
 * @phpstan-require-extends Field
 */
trait HasOptionDescriptions
{
    /** @var array<string|int, string>|Closure */
    protected array|Closure $descriptions = [];

    /**
     * Set per-option helper descriptions as a value => description map.
     *
     * @param  array<string|int, string>|Closure  $descriptions
     */
    public function descriptions(array|Closure $descriptions): static
    {
        $this->descriptions = $descriptions;

        return $this;
    }

    /**
     * @return array<string|int, string>
     */
    public function getDescriptions(): array
    {
        $descriptions = EnumResolver::normalizeOptions($this->evaluate($this->descriptions));

        return is_array($descriptions) ? $descriptions : [];
    }
}
