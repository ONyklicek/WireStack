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
use NyonCode\WireForms\Concerns\HasCharacterLimits;
use NyonCode\WireForms\Contracts\ProvidesConstraintValidationRules;
use NyonCode\WireForms\Exceptions\FormConfigurationException;
use NyonCode\WireForms\Services\TiptapContentSanitizer;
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
class TiptapEditor extends Field implements DehydratesState, HydratesState, ProvidesConstraintValidationRules
{
    use HasCharacterLimits;
    use InteractsWithHtmlSanitization;

    /** @var array<int, string> */
    protected array $toolbarButtons = self::DEFAULT_TOOLBAR;

    /** @var array<int, string> */
    protected array $disabledToolbarButtons = [];

    protected string $outputFormat = 'html';

    protected int $minHeight = 240;

    protected bool $withImages = false;

    protected bool $withTables = false;

    protected bool $withTextAlign = false;

    protected bool $withHighlight = false;

    /** @var array<int, Mention> */
    protected array $mentions = [];

    protected ?Closure $schemaCallback = null;

    /** @var list<string> Names of the application's own extensions, as registered in the browser. */
    protected array $extensions = [];

    /** @var list<string> URLs of the scripts that register them. */
    protected array $extensionScripts = [];

    /** @var array<string, array{title: string, icon: ?string, label: ?string}> */
    protected array $extensionButtons = [];

    protected int $extensionTimeout = 5000;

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

    /** The keys the view draws a built-in button for; an extension button may not reuse one. */
    public const BUILT_IN_BUTTONS = [
        'bold' => true, 'italic' => true, 'underline' => true, 'strike' => true, 'code' => true,
        'highlight' => true, 'h1' => true, 'h2' => true, 'h3' => true, 'bulletList' => true,
        'orderedList' => true, 'blockquote' => true, 'codeBlock' => true, 'link' => true,
        'image' => true, 'table' => true, 'alignLeft' => true, 'alignCenter' => true,
        'alignRight' => true, 'undo' => true, 'redo' => true,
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

    /**
     * Load the application's own TipTap extensions in this editor's browser half.
     *
     * The server half — which nodes, marks and attributes a saved document may
     * keep — is {@see RichContentExtensions::allowNode()} or {@see schemaUsing()}.
     * This is the other half: the code that teaches the editor in the browser the
     * same nodes, registered under these names with
     * `window.WireTiptapExtensions.register(name, factory)`. The editor waits for
     * every name it declares before it opens, so the registering script may arrive
     * in any order — with the page, through `$scripts`, or after a `wire:navigate`.
     *
     * A name that never registers (the script failed, the factory threw, the wait
     * ran out) does not open an editor that silently drops the node: the editor
     * locks itself read-only, says why, and never writes the field's state, so a
     * save keeps the stored value as it was.
     *
     * @param  array<int, string>  $names  Names the scripts register.
     * @param  string|array<int, string>  $scripts  URLs of ES module scripts that register them, delivered with the editor.
     */
    public function extensions(array $names, string|array $scripts = []): static
    {
        foreach ($names as $name) {
            self::assertExtensionName($this->getName(), $name);

            if (! in_array($name, $this->extensions, true)) {
                $this->extensions[] = $name;
            }
        }

        foreach ((array) $scripts as $script) {
            if (! in_array($script, $this->extensionScripts, true)) {
                $this->extensionScripts[] = $script;
            }
        }

        return $this;
    }

    /**
     * How long the editor waits for its declared extensions to register before it
     * gives up and locks itself. Five seconds by default.
     */
    public function extensionTimeout(int $milliseconds): static
    {
        $this->extensionTimeout = max(0, $milliseconds);

        return $this;
    }

    /**
     * A toolbar button that runs a registered extension's command — the
     * `command` option of `WireTiptapExtensions.register(name, factory, { command })`
     * — and reads its active state from `isActive` (or `editor.isActive(name)`).
     * Appended to the toolbar; place it yourself with {@see toolbarButtons()}.
     *
     * @param  string|null  $icon  An icon name, as `icon()` takes it. Without one the button shows `$label`, or the title's first letters.
     */
    public function extensionButton(string $name, string $title, ?string $icon = null, ?string $label = null): static
    {
        self::assertExtensionName($this->getName(), $name);

        if (isset(self::BUILT_IN_BUTTONS[$name])) {
            throw FormConfigurationException::extensionButtonShadowsBuiltIn($this->getName(), $name);
        }

        $this->extensionButtons[$name] = ['title' => $title, 'icon' => $icon, 'label' => $label];

        if (! in_array($name, $this->toolbarButtons, true)) {
            $this->toolbarButtons = array_merge($this->toolbarButtons, [$name]);
        }

        return $this;
    }

    /** Set the minimum editor height in pixels. */
    public function minHeight(int $pixels): static
    {
        $this->minHeight = $pixels;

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

    /** @return list<string> */
    public function getExtensions(): array
    {
        return $this->extensions;
    }

    /** @return list<string> */
    public function getExtensionScripts(): array
    {
        return $this->extensionScripts;
    }

    /** @return array<string, array{title: string, icon: ?string, label: ?string}> */
    public function getExtensionButtons(): array
    {
        return $this->extensionButtons;
    }

    public function getOutputFormat(): string
    {
        return $this->outputFormat;
    }

    public function getMinHeight(): int
    {
        return $this->minHeight;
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
            'maxLength' => $this->getMaxLength(),
            'withImages' => $this->withImages,
            'withTables' => $this->withTables,
            'withTextAlign' => $this->withTextAlign,
            'withHighlight' => $this->withHighlight,
            'extensions' => $this->extensions,
            'extensionTimeout' => $this->extensionTimeout,
            'mentions' => array_map(
                static fn (Mention $mention): array => $mention->toAlpineConfig(),
                $this->mentions,
            ),
        ];
    }

    /** The limit counts the text a reader sees, as the editor's counter does, not the stored markup. */
    protected function countsRichText(): bool
    {
        return true;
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

    /** A name the view writes into an Alpine expression and a data-testid: an identifier, nothing else. */
    private static function assertExtensionName(string $field, mixed $name): void
    {
        if (! is_string($name) || preg_match('/^[A-Za-z][A-Za-z0-9_-]*$/', $name) !== 1) {
            throw FormConfigurationException::invalidEditorExtensionName($field, $name);
        }
    }

    protected function viewName(): string
    {
        return 'wire-forms::components.tiptap-editor';
    }
}
