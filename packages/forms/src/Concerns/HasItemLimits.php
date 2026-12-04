<?php

declare(strict_types=1);

namespace NyonCode\WireForms\Concerns;

use NyonCode\WireForms\Exceptions\FormConfigurationException;
use NyonCode\WireForms\Support\FieldBounds;

/**
 * Minimum / maximum item-count constraints for multi-value fields.
 *
 * Shared by every field that caps how many entries a value may hold
 * (Select in `multiple()` mode, Tags, Repeater), and the one owner of the
 * rules that enforce the cap on the server ({@see itemCountRules()}).
 */
trait HasItemLimits
{
    protected ?int $minItems = null;

    protected ?int $maxItems = null;

    /**
     * Require at least this many items.
     *
     * @throws FormConfigurationException When negative, or above maxItems().
     */
    public function minItems(?int $count): static
    {
        FieldBounds::assertNotNegative(static::class, 'minItems', $count);
        FieldBounds::assertOrdered(static::class, 'minItems', $count, 'maxItems', $this->maxItems);

        $this->minItems = $count;

        return $this;
    }

    /**
     * Allow at most this many items.
     *
     * @throws FormConfigurationException When negative, or below minItems().
     */
    public function maxItems(?int $count): static
    {
        FieldBounds::assertNotNegative(static::class, 'maxItems', $count);
        FieldBounds::assertOrdered(static::class, 'minItems', $this->minItems, 'maxItems', $count);

        $this->maxItems = $count;

        return $this;
    }

    public function getMinItems(): ?int
    {
        return $this->minItems;
    }

    public function getMaxItems(): ?int
    {
        return $this->maxItems;
    }

    /**
     * The count rules for the field's own key: `array`, then `min:` / `max:`
     * for whichever limit is set. Nothing at all when neither is.
     *
     * @return array<int, string>
     */
    public function itemCountRules(): array
    {
        $rules = [];

        if ($this->minItems !== null) {
            $rules[] = 'min:'.$this->minItems;
        }

        if ($this->maxItems !== null) {
            $rules[] = 'max:'.$this->maxItems;
        }

        return $rules === [] ? [] : ['array', ...$rules];
    }
}
