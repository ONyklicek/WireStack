<?php

declare(strict_types=1);

namespace NyonCode\WireCore\Foundation\Concerns;

use Closure;
use NyonCode\WireCore\Foundation\Support\NameLabel;
use NyonCode\WireCore\Foundation\Support\ReadPass;

/**
 * Provides a label property with auto-generation from name.
 */
trait HasLabel
{
    use InteractsWithReadPass;

    protected string|Closure|null $label = null;

    protected bool $labelHidden = false;

    /** Set the display label (defaults to a humanised version of the name). */
    public function label(string|Closure|null $label): static
    {
        $this->label = $label;
        $this->forgetForReadPass('label');

        return $this;
    }

    /**
     * Hide the label visually while keeping it for accessibility.
     *
     * The label still resolves — it stays available as an `aria-label` or a
     * column heading — so this is not the same as clearing it. Use it where the
     * surrounding layout already names the value (a table repeater's column
     * header, a toolbar).
     */
    public function hiddenLabel(bool $condition = true): static
    {
        $this->labelHidden = $condition;

        return $this;
    }

    public function isLabelHidden(): bool
    {
        return $this->labelHidden;
    }

    /**
     * Whether a surface should draw this label as visible markup.
     *
     * Two rules decide it and both belong here rather than in each view:
     * `hiddenLabel()` suppresses the markup, and an empty label has nothing to
     * draw — {@see getLabel()} falls back to a humanised name, so `label('')` is
     * how a caller says "no label at all" and must not render an empty heading.
     *
     * Surfaces that render a label element gate on this. A surface with its own
     * extra rule (the form field wrapper takes a `$hideLabel` override from the
     * including view) ands it with this one instead of restating these two.
     */
    public function hasVisibleLabel(): bool
    {
        if ($this->labelHidden) {
            return false;
        }

        $label = $this->getLabel();

        return $label !== null && $label !== '';
    }

    /**
     * The label, given or humanised from the name.
     *
     * A field asks for it several times while it draws — the `<label>`, the
     * accessible name, the sheet title — so within one {@see ReadPass} it is
     * worked out once. A closure label is still read with the state of that
     * pass; outside a pass every call reads it afresh.
     */
    public function getLabel(): ?string
    {
        if (is_string($this->label)) {
            return $this->label;
        }

        return $this->rememberForReadPass(
            'label',
            fn (): string => $this->evaluate($this->label) ?? NameLabel::for($this->getName()),
        );
    }
}
