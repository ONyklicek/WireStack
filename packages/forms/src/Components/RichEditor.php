<?php

declare(strict_types=1);

namespace NyonCode\WireForms\Components;

use NyonCode\WireForms\Concerns\HasCharacterLimits;
use NyonCode\WireForms\Contracts\ProvidesConstraintValidationRules;

/**
 * Rich text editor field with configurable toolbar buttons.
 */
class RichEditor extends Field implements ProvidesConstraintValidationRules
{
    use HasCharacterLimits;

    /** @var array<int, string>|null */
    protected ?array $toolbarButtons = null;

    /** @var array<int, string> */
    protected array $disabledToolbarButtons = [];

    /**
     * Set the toolbar button layout.
     *
     * @param  array<int, string>  $buttons
     */
    public function toolbarButtons(array $buttons): static
    {
        $this->toolbarButtons = $buttons;

        return $this;
    }

    /**
     * Remove specific buttons from the default toolbar.
     *
     * @param  array<int, string>  $buttons
     */
    public function disableToolbarButtons(array $buttons): static
    {
        $this->disabledToolbarButtons = $buttons;

        return $this;
    }

    /** Hide the toolbar entirely. */
    public function disableAllToolbarButtons(): static
    {
        $this->toolbarButtons = [];

        return $this;
    }

    /**
     * @return array<int, string>
     */
    public function getToolbarButtons(): array
    {
        $buttons = $this->toolbarButtons ?? config('wire-forms.rich_editor.toolbar', [
            'bold', 'italic', 'underline', 'strike',
            'h2', 'h3',
            'bulletList', 'orderedList',
            'link', 'blockquote', 'codeBlock',
            'undo', 'redo',
        ]);

        return array_diff($buttons, $this->disabledToolbarButtons);
    }

    /** The limit counts the text a reader sees, as the editor's counter does, not the stored markup. */
    protected function countsRichText(): bool
    {
        return true;
    }

    protected function viewName(): string
    {
        return 'wire-forms::components.rich-editor';
    }
}
