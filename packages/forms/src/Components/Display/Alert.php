<?php

declare(strict_types=1);

namespace NyonCode\WireForms\Components\Display;

use Closure;
use NyonCode\WireCore\Foundation\Concerns\InteractsWithCallout;
use NyonCode\WireCore\Foundation\Schema\Callout;

/**
 * Alert/notification display component with color, icon, title, and dismissible options.
 *
 * The field-style twin of the schema {@see Callout}: the same setters
 * ({@see InteractsWithCallout}) and the same shared callout markup, with the
 * body taken from `content()` / `message()`.
 */
class Alert extends Display
{
    use InteractsWithCallout;

    /** Alias for {@see content()}. */
    public function message(string|Closure|null $message): static
    {
        return $this->content($message);
    }

    /** The heading, under the name this field has always used for it. */
    public function getTitle(): ?string
    {
        return $this->getHeading();
    }

    protected function viewName(): string
    {
        return 'wire-forms::components.alert';
    }
}
