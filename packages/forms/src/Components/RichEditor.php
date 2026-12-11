<?php

declare(strict_types=1);

namespace NyonCode\WireForms\Components;

use Illuminate\Database\Eloquent\Model;
use NyonCode\WireCore\Foundation\Concerns\InteractsWithHtmlSanitization;
use NyonCode\WireCore\Foundation\Contracts\DehydratesState;
use NyonCode\WireCore\Foundation\Contracts\HydratesState;
use NyonCode\WireCore\Foundation\Html\HtmlPolicy;
use NyonCode\WireForms\Exceptions\FormConfigurationException;
use NyonCode\WireForms\Support\FieldBounds;

/**
 * Rich text editor field with configurable toolbar buttons.
 *
 * The value is sanitised on the server when a record is loaded into the field
 * and when it is saved. Loading matters here more than anywhere: the editor is
 * a `contenteditable` filled through `innerHTML`, so a stored
 * `<img src=x onerror=…>` would run the moment the form opened.
 */
class RichEditor extends Field implements DehydratesState, HydratesState
{
    use InteractsWithHtmlSanitization;

    /** @var array<int, string>|null */
    protected ?array $toolbarButtons = null;

    /** @var array<int, string> */
    protected array $disabledToolbarButtons = [];

    protected ?int $maxLength = null;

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

    /** Allow at most this many characters. */
    /**
     * Cap the character count (adds the `max` validation rule).
     *
     * @throws FormConfigurationException When negative.
     */
    public function maxLength(?int $length): static
    {
        FieldBounds::assertNotNegative(static::class, 'maxLength', $length);

        $this->maxLength = $length;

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

    public function getMaxLength(): ?int
    {
        return $this->maxLength;
    }

    /** A stored value, sanitised before it is written into the contenteditable. */
    public function hydrateState(mixed $value, ?Model $record = null): mixed
    {
        return is_string($value) ? $this->sanitizeHtml($value) : $value;
    }

    /** The submitted value, sanitised before it is written. */
    public function dehydrateState(mixed $state, ?Model $record = null): mixed
    {
        return is_string($state) ? $this->sanitizeHtml($state) : $state;
    }

    /**
     * {@see HtmlPolicy::richContent()} without what this editor cannot write:
     * images, tables, highlight and mention identities.
     */
    protected function defaultHtmlPolicy(): HtmlPolicy
    {
        return HtmlPolicy::richContent()
            ->withoutElements('img', 'mark', ...HtmlPolicy::TABLE_ELEMENTS)
            ->withoutStyles('width', 'min-width')
            ->withoutAttributes('span', ...HtmlPolicy::MENTION_ATTRIBUTES);
    }

    protected function viewName(): string
    {
        return 'wire-forms::components.rich-editor';
    }
}
