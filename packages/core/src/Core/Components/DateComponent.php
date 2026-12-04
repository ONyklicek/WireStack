<?php

declare(strict_types=1);

namespace NyonCode\WireCore\Core\Components;

/**
 * Shared date-specific behavior for date columns and date pickers.
 *
 * Never adopted: no column or field extends it, and nothing in the stack
 * reads it.
 *
 * @deprecated since 2.11, no replacement; removed in 3.0.
 */
class DateComponent extends DataComponent
{
    protected ?string $format = null;

    protected ?string $timezone = null;

    public function format(string $format): static
    {
        $this->format = $format;

        return $this;
    }

    public function getFormat(): ?string
    {
        return $this->format;
    }

    public function timezone(string $timezone): static
    {
        $this->timezone = $timezone;

        return $this;
    }

    public function getTimezone(): ?string
    {
        return $this->timezone;
    }
}
