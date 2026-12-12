<?php

declare(strict_types=1);

namespace NyonCode\WireForms\Components;

use Closure;
use Illuminate\Database\Eloquent\Model;
use NyonCode\WireCore\Foundation\Concerns\HasDefault;
use NyonCode\WireCore\Foundation\Concerns\InteractsWithHtmlSanitization;
use NyonCode\WireCore\Foundation\Contracts\DehydratesState;
use NyonCode\WireCore\Foundation\Contracts\HydratesState;
use NyonCode\WireCore\Foundation\Html\HtmlPolicy;
use NyonCode\WireCore\Foundation\Html\RichContentExtensions;
use NyonCode\WireCore\Foundation\Mentions\MentionRenderer;
use NyonCode\WireForms\Exceptions\FormConfigurationException;
use NyonCode\WireForms\Services\TiptapContentSanitizer;
use NyonCode\WireForms\Support\FieldBounds;
use NyonCode\WireForms\Support\TiptapSchema;

/**
 * TipTap rich text editor with a fully configurable toolbar and extension system.
 *
 * The editor JS ships pre-bundled inside this package and is injected
 * automatically by the field's Blade view, so no npm install, build step, or
 * manual import is required. See docs/forms/fields/tiptap-editor.md.
 *
 * The value is sanitised on the server in both directions — when a record is
 * loaded into the field and when the field is saved — against what this
 * editor's extensions can produce ({@see TiptapSchema}). The browser's editor
 * is not a security boundary: anybody can post any value to a Livewire
 * property.
 */
class TiptapEditor extends Field implements DehydratesState, HydratesState
{
    use InteractsWithHtmlSanitization;

    /** @var array<int, string> */
    protected array $toolbarButtons = self::DEFAULT_TOOLBAR;

    /** @var array<int, string> */
    protected array $disabledToolbarButtons = [];

    protected string $outputFormat = 'html';

    protected int $minHeight = 240;

    protected ?int $maxLength = null;

    protected bool $withImages = false;

    protected bool $withTables = false;

    protected bool $withTextAlign = false;

    protected bool $withHighlight = false;

    /** @var array<int, Mention> */
    protected array $mentions = [];

    protected ?Closure $schemaCallback = null;

    /** Default toolbar shown when no override is given. */
    public const DEFAULT_TOOLBAR = [
        'bold', 'italic', 'underline', 'strike',
        '|',
        'h1', 'h2', 'h3',
        '|',
        'bulletList', 'orderedList',
        '|',
        'link', 'blockquote', 'codeBlock',
        '|',
        'undo', 'redo',
    ];

    // ─── Toolbar ───────────────────────────────────────────────────

    /**
     * Set the toolbar button layout.
     *
     * @param  array<int, string>  $buttons  Button keys + '|' separators.
     */
    public function toolbarButtons(array $buttons): static
    {
        $this->toolbarButtons = $buttons;

        return $this;
    }

    /**
     * Remove specific buttons from the default toolbar.
     *
     * @param  array<int, string>  $buttons  Keys to remove from the toolbar.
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

    // ─── Output ────────────────────────────────────────────────────

    /** Store the content as HTML (default). */
    public function outputHtml(): static
    {
        $this->outputFormat = 'html';

        return $this;
    }

    /** Store the content as a TipTap JSON document string. */
    public function outputJson(): static
    {
        $this->outputFormat = 'json';

        return $this;
    }

    // ─── Extensions ────────────────────────────────────────────────

    /** Enable image support and add an image button to the toolbar. */
    public function withImages(bool $condition = true): static
    {
        $this->withImages = $condition;

        if ($condition) {
            $this->toolbarButtons = array_merge($this->toolbarButtons, ['|', 'image']);
        }

        return $this;
    }

    /** Enable table support and add a table button to the toolbar. */
    public function withTables(bool $condition = true): static
    {
        $this->withTables = $condition;

        if ($condition) {
            $this->toolbarButtons = array_merge($this->toolbarButtons, ['|', 'table']);
        }

        return $this;
    }

    /** Enable text alignment and add alignment buttons to the toolbar. */
    public function withTextAlign(bool $condition = true): static
    {
        $this->withTextAlign = $condition;

        if ($condition) {
            $this->toolbarButtons = array_merge(
                $this->toolbarButtons,
                ['|', 'alignLeft', 'alignCenter', 'alignRight'],
            );
        }

        return $this;
    }

    /** Enable text highlighting and add a highlight button to the toolbar. */
    public function withHighlight(bool $condition = true): static
    {
        $this->withHighlight = $condition;

        if ($condition) {
            $this->toolbarButtons = array_merge($this->toolbarButtons, ['highlight']);
        }

        return $this;
    }

    /**
     * Offer mention triggers — `@` for people, `#` for anything the site
     * publishes.
     *
     * A trigger may stand for several models at once ({@see Mention::sources()}),
     * so what lands in the document is a morph type beside the id and never a
     * finished link:
     *
     * ```html
     * <span data-type="mention" data-mention-trigger="#"
     *       data-mention-type="article" data-id="12">#Ceník 2026</span>
     * ```
     *
     * Which means stored content is no longer displayed by echoing it. It is
     * read back through {@see MentionRenderer}
     * — `<x-wire::rich-content>` in Blade, `HtmlEntry` in an infolist,
     * `TextColumn::asHtml()` in a table — which looks every mention up again, so
     * a renamed record reads renamed everywhere it was ever named.
     *
     * @param  Mention|array<int, Mention>  ...$mentions
     */
    public function mentions(Mention|array ...$mentions): static
    {
        foreach ($mentions as $mention) {
            foreach (is_array($mention) ? $mention : [$mention] as $one) {
                $this->mentions[] = $one;
            }
        }

        return $this;
    }

    /** Set the minimum editor height in pixels. */
    public function minHeight(int $pixels): static
    {
        $this->minHeight = $pixels;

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

    // ─── Getters ───────────────────────────────────────────────────

    /**
     * @return array<int, string>
     */
    public function getToolbarButtons(): array
    {
        return array_values(
            array_filter(
                $this->toolbarButtons,
                fn (string $btn) => ! in_array($btn, $this->disabledToolbarButtons, true),
            )
        );
    }

    public function getOutputFormat(): string
    {
        return $this->outputFormat;
    }

    public function getMinHeight(): int
    {
        return $this->minHeight;
    }

    public function getMaxLength(): ?int
    {
        return $this->maxLength;
    }

    public function isWithImages(): bool
    {
        return $this->withImages;
    }

    public function isWithTables(): bool
    {
        return $this->withTables;
    }

    public function isWithTextAlign(): bool
    {
        return $this->withTextAlign;
    }

    public function isWithHighlight(): bool
    {
        return $this->withHighlight;
    }

    /**
     * @return array<int, Mention>
     */
    public function getMentions(): array
    {
        return $this->mentions;
    }

    public function hasMentions(): bool
    {
        return $this->mentions !== [];
    }

    /** The trigger a search request names, or null when this editor has no such trigger. */
    public function findMention(string $trigger): ?Mention
    {
        foreach ($this->mentions as $mention) {
            if ($mention->getTrigger() === $trigger) {
                return $mention;
            }
        }

        return null;
    }

    /**
     * The canonical {@see HasDefault::default()} value as editor content.
     *
     * The default is pre-formatted markup, not plain text: `->default('<p>Draft
     * <strong>notes</strong></p>')` opens the editor on that document. It is a
     * string because that is what the field stores — HTML for `outputHtml()`, a
     * TipTap JSON document string for `outputJson()`; an HTML default is parsed
     * into a document by the editor either way. Anything non-string (an int, an
     * enum, a closure returning null) is not editor content and yields ''.
     */
    public function getDefaultContent(): string
    {
        $default = $this->getDefault();

        return is_string($default) ? $default : '';
    }

    /**
     * Localised titles for the browser prompts the editor opens (link, image).
     *
     * Resolved here rather than in JS so they follow the app locale like every
     * other string in the field — the bundle ships no vocabulary of its own.
     *
     * @return array<string, string>
     */
    protected function getPromptLabels(): array
    {
        return [
            'linkUrl' => (string) trans('wire-forms::fields.editor.link_url'),
            'imageUrl' => (string) trans('wire-forms::fields.editor.image_url'),
        ];
    }

    /**
     * Whether this editor needs the opt-in extension addon chunk (tables, images,
     * highlight, text-align). When false — the default — the page loads only the
     * core editor entry + shared chunk and never downloads the addon.
     */
    public function needsExtensionAddon(): bool
    {
        return $this->withImages || $this->withTables || $this->withTextAlign || $this->withHighlight;
    }

    /**
     * Whether this editor needs the mention chunk (the Mention node plus TipTap's
     * suggestion utility). A third split entry rather than a flag on the existing
     * addon: an editor with tables and no mentions should not pay for a
     * suggestion engine it never opens.
     */
    public function needsMentionAddon(): bool
    {
        return $this->hasMentions();
    }

    /**
     * @return array<string, mixed> Config passed to the Alpine tiptapEditor() component.
     */
    public function getAlpineConfig(): array
    {
        return [
            'wireAttribute' => $this->getWireModelAttribute(),
            // Mention search re-resolves the field server-side by state path, the
            // same lookup a remote select uses.
            'statePath' => $this->getStatePath(),
            'outputFormat' => $this->outputFormat,
            'disabled' => $this->isDisabled(),
            'readOnly' => $this->isReadOnly(),
            'placeholder' => $this->getPlaceholder(),
            'default' => $this->getDefaultContent(),
            'prompts' => $this->getPromptLabels(),
            'maxLength' => $this->maxLength,
            'withImages' => $this->withImages,
            'withTables' => $this->withTables,
            'withTextAlign' => $this->withTextAlign,
            'withHighlight' => $this->withHighlight,
            'mentions' => array_map(
                static fn (Mention $mention): array => $mention->toAlpineConfig(),
                $this->mentions,
            ),
        ];
    }

    // ─── Sanitisation ──────────────────────────────────────────────

    /**
     * Adjust this field's document schema: the callback receives the schema
     * derived from the editor's extensions and the application's
     * {@see RichContentExtensions}, and returns the one to use —
     * `fn (TiptapSchema $schema) => $schema->allowNode('nexusLink', ['documentId' => '/^[0-9a-hjkmnp-tv-z]{26}$/i'])`.
     */
    public function schemaUsing(?Closure $callback): static
    {
        $this->schemaCallback = $callback;

        return $this;
    }

    /**
     * The node, mark and attribute allow-list of this editor's document: its
     * extensions, then the application's registered nodes and marks, then this
     * field's {@see schemaUsing()} callback.
     */
    public function getDocumentSchema(): TiptapSchema
    {
        $schema = TiptapSchema::for($this)->extendedBy(app(RichContentExtensions::class));

        if ($this->schemaCallback === null) {
            return $schema;
        }

        $schema = ($this->schemaCallback)($schema);

        if (! $schema instanceof TiptapSchema) {
            throw FormConfigurationException::schemaCallbackReturnedNothing($this->getName(), $schema);
        }

        return $schema;
    }

    /** A stored value, sanitised before the editor (or the browser) sees it. */
    public function hydrateState(mixed $value, ?Model $record = null): mixed
    {
        return $this->sanitizeState($value);
    }

    /** The submitted value, sanitised before it is written. */
    public function dehydrateState(mixed $state, ?Model $record = null): mixed
    {
        return $this->sanitizeState($state);
    }

    /** The value reduced to this editor's schema, in the shape it came in. */
    public function sanitizeState(mixed $state): mixed
    {
        if (! $this->isHtmlSanitized()) {
            return $state;
        }

        return app(TiptapContentSanitizer::class)->sanitize(
            $state,
            $this->outputFormat,
            $this->getDocumentSchema(),
            $this->getHtmlPolicy(),
        );
    }

    /** What this editor's extensions can write — see {@see TiptapSchema::htmlPolicy()}. */
    protected function defaultHtmlPolicy(): HtmlPolicy
    {
        return $this->getDocumentSchema()->htmlPolicy();
    }

    protected function viewName(): string
    {
        return 'wire-forms::components.tiptap-editor';
    }
}
