<?php

declare(strict_types=1);

namespace NyonCode\WireForms\Components;

use NyonCode\WireForms\Concerns\HasCharacterLimits;
use NyonCode\WireForms\Contracts\ProvidesConstraintValidationRules;

/**
 * Code editor — monospace textarea with line numbers and Tab-key support.
 */
class CodeEditor extends Field implements ProvidesConstraintValidationRules
{
    use HasCharacterLimits;

    protected string $language = 'plaintext';

    protected int $minHeight = 200;

    protected bool $withLineNumbers = true;

    /** Syntax language hint shown in the header (display only, no highlighting). */
    public function language(string $language): static
    {
        $this->language = $language;

        return $this;
    }

    /** Set the minimum editor height in pixels. */
    public function minHeight(int $pixels): static
    {
        $this->minHeight = $pixels;

        return $this;
    }

    /** Show a line-number gutter. */
    public function withLineNumbers(bool $condition = true): static
    {
        $this->withLineNumbers = $condition;

        return $this;
    }

    // ─── Getters ───────────────────────────────────────────────────

    public function getLanguage(): string
    {
        return $this->language;
    }

    public function getMinHeight(): int
    {
        return $this->minHeight;
    }

    public function hasLineNumbers(): bool
    {
        return $this->withLineNumbers;
    }

    protected function viewName(): string
    {
        return 'wire-forms::components.code-editor';
    }
}
