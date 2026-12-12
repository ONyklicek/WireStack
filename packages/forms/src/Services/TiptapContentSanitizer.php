<?php

declare(strict_types=1);

namespace NyonCode\WireForms\Services;

use NyonCode\WireCore\Foundation\Contracts\SanitizesHtml;
use NyonCode\WireCore\Foundation\Html\AttributeRule;
use NyonCode\WireCore\Foundation\Html\HtmlPolicy;
use NyonCode\WireForms\Support\TiptapSchema;

/**
 * A TiptapEditor's value, reduced to what its editor can produce — in either
 * of the two shapes the field stores.
 *
 * **HTML** goes through {@see SanitizesHtml} with the schema's policy.
 *
 * **A TipTap JSON document** is walked node by node against the
 * {@see TiptapSchema}: an unknown node is dropped with everything in it, an
 * unknown mark or attribute is dropped, each kept attribute must pass its
 * {@see AttributeRule}, a leaf node keeps no children,
 * and a link's `href` or an image's `src` must use a scheme the policy allows —
 * otherwise the mark or the image goes. A link's `rel` is always
 * {@see HtmlPolicy::LINK_REL}. Nothing in a JSON document is ever HTML, so text
 * is left as text; the risk lives in the attributes, and that is where the walk
 * looks.
 *
 * A JSON-mode value that is not JSON at all (an HTML default the editor has not
 * rewritten yet) is sanitised as HTML; JSON that is not a document becomes an
 * empty one. The shape the value came
 * in is the shape it leaves in: a string stays a string, an array (a model with
 * an `array` cast) stays an array.
 */
final class TiptapContentSanitizer
{
    /** Deeper than any document an author writes; deeper input is cut, not recursed into. */
    public const MAX_DEPTH = 64;

    public function __construct(private readonly SanitizesHtml $html) {}

    /** One stored or submitted value, sanitised in the shape it arrived in. */
    public function sanitize(mixed $state, string $outputFormat, TiptapSchema $schema, HtmlPolicy $policy): mixed
    {
        if (is_array($state)) {
            return $this->document($state, $schema, $policy);
        }

        if (! is_string($state) || trim($state) === '') {
            return $state;
        }

        if ($outputFormat === 'json') {
            $decoded = json_decode($state, true);

            if (is_array($decoded)) {
                return (string) json_encode(
                    $this->document($decoded, $schema, $policy),
                    JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE,
                );
            }
        }

        return $this->html->sanitize($state, $policy);
    }

    /**
     * @param  array<mixed>  $document
     * @return array<string, mixed>
     */
    public function document(array $document, TiptapSchema $schema, HtmlPolicy $policy): array
    {
        if (($document['type'] ?? null) !== 'doc') {
            return ['type' => 'doc', 'content' => []];
        }

        return $this->node($document, $schema, $policy, 0) ?? ['type' => 'doc', 'content' => []];
    }

    /**
     * @return array<string, mixed>|null Null drops the node.
     */
    private function node(mixed $node, TiptapSchema $schema, HtmlPolicy $policy, int $depth): ?array
    {
        if (! is_array($node) || ! is_string($node['type'] ?? null) || $depth > self::MAX_DEPTH) {
            return null;
        }

        if ($node['type'] === 'text') {
            return $this->text($node, $schema, $policy);
        }

        $rules = $schema->nodeAttributes($node['type']);

        if ($rules === null) {
            return null;
        }

        $clean = ['type' => $node['type']];
        $attrs = $this->attributes($node['attrs'] ?? [], $rules, $policy);

        if ($attrs === null) {
            return null;
        }

        if ($attrs !== []) {
            $clean['attrs'] = $attrs;
        }

        // A leaf keeps no children; any other node's children are checked like
        // every other node, so a custom node cannot carry an unknown one in.
        if ($schema->allowsContent($node['type']) && isset($node['content']) && is_array($node['content'])) {
            $clean['content'] = [];

            foreach ($node['content'] as $child) {
                $child = $this->node($child, $schema, $policy, $depth + 1);

                if ($child !== null) {
                    $clean['content'][] = $child;
                }
            }
        }

        return $clean;
    }

    /**
     * @param  array<mixed>  $node
     * @return array<string, mixed>|null
     */
    private function text(array $node, TiptapSchema $schema, HtmlPolicy $policy): ?array
    {
        if (! is_string($node['text'] ?? null) || $node['text'] === '') {
            return null;
        }

        $clean = ['type' => 'text', 'text' => $node['text']];
        $marks = [];

        foreach (is_array($node['marks'] ?? null) ? $node['marks'] : [] as $mark) {
            $mark = $this->mark($mark, $schema, $policy);

            if ($mark !== null) {
                $marks[] = $mark;
            }
        }

        if ($marks !== []) {
            $clean['marks'] = $marks;
        }

        return $clean;
    }

    /**
     * @return array<string, mixed>|null
     */
    private function mark(mixed $mark, TiptapSchema $schema, HtmlPolicy $policy): ?array
    {
        if (! is_array($mark) || ! is_string($mark['type'] ?? null)) {
            return null;
        }

        $rules = $schema->markAttributes($mark['type']);

        if ($rules === null) {
            return null;
        }

        $attrs = $this->attributes($mark['attrs'] ?? [], $rules, $policy);

        if ($attrs === null) {
            return null;
        }

        return $attrs === [] ? ['type' => $mark['type']] : ['type' => $mark['type'], 'attrs' => $attrs];
    }

    /**
     * @param  array<string, AttributeRule>  $rules
     * @return array<string, mixed>|null Null when a required attribute failed.
     */
    private function attributes(mixed $attrs, array $rules, HtmlPolicy $policy): ?array
    {
        $attrs = is_array($attrs) ? $attrs : [];
        $clean = [];

        foreach ($rules as $name => $rule) {
            // A link's rel is not the author's to choose.
            $fixed = $rule->fixedValue();

            if ($fixed !== null) {
                $clean[$name] = $fixed;

                continue;
            }

            if (! array_key_exists($name, $attrs) || $attrs[$name] === null) {
                if ($rule->isRequired()) {
                    return null;
                }

                if (array_key_exists($name, $attrs)) {
                    $clean[$name] = null;
                }

                continue;
            }

            $value = $rule->apply($attrs[$name], $policy);

            if ($value === null && $rule->isRequired()) {
                return null;
            }

            if ($value !== null) {
                $clean[$name] = $value;
            }
        }

        return $clean;
    }
}
