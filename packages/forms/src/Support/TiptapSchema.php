<?php

declare(strict_types=1);

namespace NyonCode\WireForms\Support;

use Closure;
use NyonCode\WireCore\Foundation\Html\AttributeRule;
use NyonCode\WireCore\Foundation\Html\HtmlPolicy;
use NyonCode\WireCore\Foundation\Html\RichContentExtensions;
use NyonCode\WireForms\Components\TiptapEditor;

/**
 * The document a configured {@see TiptapEditor} can produce: its node and mark
 * types, the attributes each may carry, and the HTML they render to.
 *
 * Read from the extensions the editor loads, not from its toolbar. StarterKit
 * is always on, and its input rules write a heading for `# ` or a list for `- `
 * whether a toolbar button exists or not — so a heading is part of every
 * editor's document; a table is part of one only with `withTables()`.
 *
 * Two things are derived from it, so they cannot disagree: the node/mark
 * allow-list a stored TipTap JSON document is checked against, and the
 * {@see HtmlPolicy} stored HTML is sanitised with.
 *
 * An immutable value: {@see allowNode()}, {@see allowMark()},
 * {@see withoutNodes()} and {@see withoutMarks()} return a changed copy. An
 * editor's schema is built in three steps, each on top of the last — what its
 * extensions write ({@see for()}), what the application registered in
 * {@see RichContentExtensions}, then the field's own `schemaUsing()` callback.
 *
 * Each attribute is held to an {@see AttributeRule}. A required rule that fails
 * drops the node or mark (an image with no safe `src`, a link with no safe
 * `href`).
 */
final class TiptapSchema
{
    /**
     * The HTML each built-in node and mark is written as. Taking the type away
     * takes its elements away — unless another type still present writes them.
     */
    private const BUILT_IN_ELEMENTS = [
        'node:paragraph' => ['p'],
        'node:heading' => ['h1', 'h2', 'h3', 'h4', 'h5', 'h6'],
        'node:bulletList' => ['ul'],
        'node:orderedList' => ['ol'],
        'node:listItem' => ['li'],
        'node:blockquote' => ['blockquote'],
        'node:codeBlock' => ['pre', 'code'],
        'node:hardBreak' => ['br'],
        'node:horizontalRule' => ['hr'],
        'node:image' => ['img'],
        'node:table' => ['table', 'colgroup', 'col', 'thead', 'tbody'],
        'node:tableRow' => ['tr'],
        'node:tableHeader' => ['th'],
        'node:tableCell' => ['td'],
        'mark:bold' => ['strong', 'b'],
        'mark:italic' => ['em', 'i'],
        'mark:underline' => ['u'],
        'mark:strike' => ['s', 'strike', 'del'],
        'mark:code' => ['code'],
        'mark:link' => ['a'],
        'mark:highlight' => ['mark'],
    ];

    /**
     * @param  array<string, array<string, AttributeRule>>  $nodes  Type => attribute => rule.
     * @param  array<string, array<string, AttributeRule>>  $marks  Type => attribute => rule.
     * @param  list<string>  $leaves  Node types that hold no child nodes.
     * @param  array<string, list<array<string, array<int|string, mixed>>>>  $renderedAs  `node:type` / `mark:type` => the
     *                                                                                    tag => attributes maps declared for it.
     */
    private function __construct(
        private readonly array $nodes,
        private readonly array $marks,
        private readonly array $leaves,
        private readonly array $renderedAs = [],
    ) {}

    /** The schema of one configured editor — its extensions only. */
    public static function for(TiptapEditor $editor): self
    {
        $string = AttributeRule::string();
        $align = AttributeRule::oneOf(['left', 'center', 'right', 'justify']);
        $cell = ['colspan' => AttributeRule::integer(), 'rowspan' => AttributeRule::integer(), 'colwidth' => AttributeRule::integerList()];

        $nodes = [
            'doc' => [],
            'paragraph' => [],
            'heading' => ['level' => AttributeRule::oneOf([1, 2, 3])],
            'bulletList' => [],
            'orderedList' => ['start' => AttributeRule::integer(), 'type' => AttributeRule::oneOf(['1', 'a', 'A', 'i', 'I'])],
            'listItem' => [],
            'blockquote' => [],
            'codeBlock' => ['language' => AttributeRule::pattern('/^[\w#+.-]{1,64}$/')],
            'hardBreak' => [],
            'horizontalRule' => [],
        ];
        $marks = [
            'bold' => [],
            'italic' => [],
            'underline' => [],
            'strike' => [],
            'code' => [],
            'link' => [
                'href' => AttributeRule::url()->required(),
                'target' => AttributeRule::oneOf(['_blank', '_self']),
                'rel' => AttributeRule::fixed(HtmlPolicy::LINK_REL),
                'class' => AttributeRule::classes(),
                'title' => $string,
            ],
        ];
        $leaves = ['hardBreak', 'horizontalRule'];

        if ($editor->isWithTextAlign()) {
            $nodes['paragraph']['textAlign'] = $align;
            $nodes['heading']['textAlign'] = $align;
        }

        if ($editor->isWithImages()) {
            $dimension = AttributeRule::pattern('/^\d+(\.\d+)?(px|%)?$/');
            $nodes['image'] = [
                'src' => AttributeRule::mediaUrl()->required(), 'alt' => $string, 'title' => $string,
                'width' => $dimension, 'height' => $dimension, 'mediaId' => $string,
            ];
            $leaves[] = 'image';
        }

        if ($editor->isWithTables()) {
            $nodes['table'] = [];
            $nodes['tableRow'] = [];
            $nodes['tableHeader'] = $cell;
            $nodes['tableCell'] = $cell;
        }

        if ($editor->isWithHighlight()) {
            $marks['highlight'] = ['color' => AttributeRule::pattern('/^(#[0-9a-fA-F]{3,8}|[a-zA-Z]{1,32})$/')];
        }

        // The JS names one node per trigger — `mention@`, `mention#`.
        foreach ($editor->getMentions() as $mention) {
            $type = 'mention'.$mention->getTrigger();
            $nodes[$type] = ['id' => $string, 'mentionType' => $string, 'trigger' => $string, 'label' => $string];
            $leaves[] = $type;
        }

        return new self($nodes, $marks, $leaves);
    }

    // ─── Extending ─────────────────────────────────────────────────

    /**
     * Allow a node type — a custom TipTap extension's. On a type the schema
     * already has, the attributes are added to its own, and a redeclared
     * attribute takes the new rule.
     *
     * @param  array<string, AttributeRule|string|Closure|list<scalar>>  $attributes  JSON attribute => rule (a regex, a list, a Closure are short forms).
     * @param  bool  $content  Whether the node may hold child nodes. They are checked one by one like any other; false drops them.
     * @param  array<string, array<int|string, mixed>>  $renderedAs  The HTML it renders to: tag => attributes, as HtmlPolicy::allowElement() takes them.
     */
    public function allowNode(string $type, array $attributes = [], bool $content = true, array $renderedAs = []): self
    {
        $nodes = $this->nodes;
        $nodes[$type] = [...($nodes[$type] ?? []), ...RichContentExtensions::rules($attributes)];

        $leaves = array_values(array_diff($this->leaves, [$type]));

        if (! $content) {
            $leaves[] = $type;
        }

        return new self($nodes, $this->marks, $leaves, $this->withRendering('node:'.$type, $renderedAs));
    }

    /**
     * Allow a mark type — a custom TipTap extension's. On a type the schema
     * already has, the attributes are added to its own.
     *
     * @param  array<string, AttributeRule|string|Closure|list<scalar>>  $attributes  JSON attribute => rule.
     * @param  array<string, array<int|string, mixed>>  $renderedAs  The HTML it renders to: tag => attributes.
     */
    public function allowMark(string $type, array $attributes = [], array $renderedAs = []): self
    {
        $marks = $this->marks;
        $marks[$type] = [...($marks[$type] ?? []), ...RichContentExtensions::rules($attributes)];

        return new self($this->nodes, $marks, $this->leaves, $this->withRendering('mark:'.$type, $renderedAs));
    }

    /**
     * Stop allowing these node types: a stored node of one is dropped with
     * everything in it, and the HTML it renders to goes too.
     */
    public function withoutNodes(string ...$types): self
    {
        return new self(
            array_diff_key($this->nodes, array_flip($types)),
            $this->marks,
            $this->leaves,
            array_diff_key($this->renderedAs, array_flip(array_map(fn (string $type): string => 'node:'.$type, $types))),
        );
    }

    /** Stop allowing these mark types: the text stays, the mark and its HTML go. */
    public function withoutMarks(string ...$types): self
    {
        return new self(
            $this->nodes,
            array_diff_key($this->marks, array_flip($types)),
            $this->leaves,
            array_diff_key($this->renderedAs, array_flip(array_map(fn (string $type): string => 'mark:'.$type, $types))),
        );
    }

    /** This schema with every node and mark the application registered, in registration order. */
    public function extendedBy(RichContentExtensions $extensions): self
    {
        $schema = $this;

        foreach ($extensions->nodes() as $node) {
            $schema = $schema->allowNode($node['type'], $node['attributes'], $node['content'], $node['renderedAs']);
        }

        foreach ($extensions->marks() as $mark) {
            $schema = $schema->allowMark($mark['type'], $mark['attributes'], $mark['renderedAs']);
        }

        return $schema;
    }

    // ─── Reading ───────────────────────────────────────────────────

    /**
     * The attribute rules of a node type, or null when the editor has no such node.
     *
     * @return array<string, AttributeRule>|null
     */
    public function nodeAttributes(string $type): ?array
    {
        return $this->nodes[$type] ?? null;
    }

    /**
     * The attribute rules of a mark type, or null when the editor has no such mark.
     *
     * @return array<string, AttributeRule>|null
     */
    public function markAttributes(string $type): ?array
    {
        return $this->marks[$type] ?? null;
    }

    /** Whether a node of this type may hold child nodes. */
    public function allowsContent(string $type): bool
    {
        return ! in_array($type, $this->leaves, true);
    }

    /**
     * {@see HtmlPolicy::richContent()} without what this editor cannot write,
     * and with what its custom nodes and marks render to: no `img` without
     * images, no table elements or widths without tables, no `mark` without
     * highlight, no `text-align` without alignment, no mention identity without
     * mentions — then the `renderedAs` HTML of every allowed node and mark.
     */
    public function htmlPolicy(): HtmlPolicy
    {
        $policy = HtmlPolicy::richContent()->withoutElements(...$this->missingElements());

        if (! isset($this->nodes['table'])) {
            $policy = $policy->withoutStyles('width', 'min-width');
        }

        if (! isset($this->nodes['paragraph']['textAlign']) && ! isset($this->nodes['heading']['textAlign'])) {
            $policy = $policy->withoutStyles('text-align');
        }

        if (! $this->hasMentions()) {
            $policy = $policy->withoutAttributes('span', ...HtmlPolicy::MENTION_ATTRIBUTES);
        }

        foreach ($this->renderedAs as $declarations) {
            foreach ($declarations as $elements) {
                $policy = $policy->allowElements($elements);
            }
        }

        return $policy;
    }

    // ─── Internals ─────────────────────────────────────────────────

    /**
     * The elements written only by built-in types this schema lacks.
     *
     * @return list<string>
     */
    private function missingElements(): array
    {
        $kept = [];
        $missing = [];

        foreach (self::BUILT_IN_ELEMENTS as $key => $elements) {
            [$kind, $type] = explode(':', $key, 2);
            $present = $kind === 'node' ? isset($this->nodes[$type]) : isset($this->marks[$type]);

            if ($present) {
                array_push($kept, ...$elements);
            } else {
                array_push($missing, ...$elements);
            }
        }

        return array_values(array_diff($missing, $kept));
    }

    /** Whether a mention node — `mention@`, carrying a `mentionType` — is in the schema. */
    private function hasMentions(): bool
    {
        foreach ($this->nodes as $type => $attributes) {
            if (str_starts_with($type, 'mention') && isset($attributes['mentionType'])) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param  array<string, array<int|string, mixed>>  $elements
     * @return array<string, list<array<string, array<int|string, mixed>>>>
     */
    private function withRendering(string $key, array $elements): array
    {
        $renderedAs = $this->renderedAs;

        if ($elements !== []) {
            // Applied once now, so a bad rule throws where it is declared, not at the first save.
            HtmlPolicy::richContent()->allowElements($elements);
            $renderedAs[$key][] = $elements;
        }

        return $renderedAs;
    }
}
