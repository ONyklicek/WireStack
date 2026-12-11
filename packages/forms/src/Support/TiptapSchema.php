<?php

declare(strict_types=1);

namespace NyonCode\WireForms\Support;

use NyonCode\WireCore\Foundation\Html\HtmlPolicy;
use NyonCode\WireForms\Components\TiptapEditor;

/**
 * The document a configured {@see TiptapEditor} can produce: its node and mark
 * types, and the attributes each may carry.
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
 * Attribute rules are a small closed vocabulary:
 * `string`, `int`, `level` (1–3), `align`, `link`, `media`, `target`, `rel`,
 * `class`, `language`, `listType`, `dimension`, `intList`, `color`. A rule
 * ending in `!` is required: a node or mark whose value fails it is dropped
 * (an image with no safe `src`, a link with no safe `href`).
 */
final class TiptapSchema
{
    /** The node types every editor has, from StarterKit. */
    private const BASE_NODES = [
        'doc' => [],
        'paragraph' => [],
        'heading' => ['level' => 'level'],
        'bulletList' => [],
        'orderedList' => ['start' => 'int', 'type' => 'listType'],
        'listItem' => [],
        'blockquote' => [],
        'codeBlock' => ['language' => 'language'],
        'hardBreak' => [],
        'horizontalRule' => [],
    ];

    /** The mark types every editor has, from StarterKit. */
    private const BASE_MARKS = [
        'bold' => [],
        'italic' => [],
        'underline' => [],
        'strike' => [],
        'code' => [],
        'link' => ['href' => 'link!', 'target' => 'target', 'rel' => 'rel', 'class' => 'class', 'title' => 'string'],
    ];

    private const TABLE_CELL = ['colspan' => 'int', 'rowspan' => 'int', 'colwidth' => 'intList'];

    /**
     * @param  array<string, array<string, string>>  $nodes  Type => attribute => rule.
     * @param  array<string, array<string, string>>  $marks  Type => attribute => rule.
     */
    private function __construct(
        private readonly array $nodes,
        private readonly array $marks,
        private readonly bool $images,
        private readonly bool $tables,
        private readonly bool $highlight,
        private readonly bool $textAlign,
        private readonly bool $mentions,
    ) {}

    /** The schema of one configured editor. */
    public static function for(TiptapEditor $editor): self
    {
        $nodes = self::BASE_NODES;
        $marks = self::BASE_MARKS;

        if ($editor->isWithTextAlign()) {
            $nodes['paragraph']['textAlign'] = 'align';
            $nodes['heading']['textAlign'] = 'align';
        }

        if ($editor->isWithImages()) {
            $nodes['image'] = [
                'src' => 'media!', 'alt' => 'string', 'title' => 'string',
                'width' => 'dimension', 'height' => 'dimension', 'mediaId' => 'string',
            ];
        }

        if ($editor->isWithTables()) {
            $nodes['table'] = [];
            $nodes['tableRow'] = [];
            $nodes['tableHeader'] = self::TABLE_CELL;
            $nodes['tableCell'] = self::TABLE_CELL;
        }

        if ($editor->isWithHighlight()) {
            $marks['highlight'] = ['color' => 'color'];
        }

        // The JS names one node per trigger — `mention@`, `mention#`.
        foreach ($editor->getMentions() as $mention) {
            $nodes['mention'.$mention->getTrigger()] = [
                'id' => 'string', 'mentionType' => 'string', 'trigger' => 'string', 'label' => 'string',
            ];
        }

        return new self(
            $nodes,
            $marks,
            images: $editor->isWithImages(),
            tables: $editor->isWithTables(),
            highlight: $editor->isWithHighlight(),
            textAlign: $editor->isWithTextAlign(),
            mentions: $editor->hasMentions(),
        );
    }

    /**
     * The attribute rules of a node type, or null when the editor has no such node.
     *
     * @return array<string, string>|null
     */
    public function nodeAttributes(string $type): ?array
    {
        return $this->nodes[$type] ?? null;
    }

    /**
     * The attribute rules of a mark type, or null when the editor has no such mark.
     *
     * @return array<string, string>|null
     */
    public function markAttributes(string $type): ?array
    {
        return $this->marks[$type] ?? null;
    }

    /**
     * {@see HtmlPolicy::richContent()} without what this editor cannot write:
     * no `img` without images, no table elements or widths without tables, no
     * `mark` without highlight, no `text-align` without alignment, no mention
     * identity without mentions.
     */
    public function htmlPolicy(): HtmlPolicy
    {
        $policy = HtmlPolicy::richContent();

        if (! $this->images) {
            $policy = $policy->withoutElements('img');
        }

        if (! $this->tables) {
            $policy = $policy->withoutElements(...HtmlPolicy::TABLE_ELEMENTS)->withoutStyles('width', 'min-width');
        }

        if (! $this->highlight) {
            $policy = $policy->withoutElements('mark');
        }

        if (! $this->textAlign) {
            $policy = $policy->withoutStyles('text-align');
        }

        if (! $this->mentions) {
            $policy = $policy->withoutAttributes('span', ...HtmlPolicy::MENTION_ATTRIBUTES);
        }

        return $policy;
    }
}
