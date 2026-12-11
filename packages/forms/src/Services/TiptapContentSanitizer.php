<?php

declare(strict_types=1);

namespace NyonCode\WireForms\Services;

use NyonCode\WireCore\Foundation\Contracts\SanitizesHtml;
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
 * unknown mark or attribute is dropped, each kept attribute must pass its rule,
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

    private const ALIGN = ['left', 'center', 'right', 'justify'];

    private const LIST_TYPES = ['1', 'a', 'A', 'i', 'I'];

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

        if (isset($node['content']) && is_array($node['content'])) {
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
     * @param  array<string, string>  $rules
     * @return array<string, mixed>|null Null when a required attribute failed.
     */
    private function attributes(mixed $attrs, array $rules, HtmlPolicy $policy): ?array
    {
        $attrs = is_array($attrs) ? $attrs : [];
        $clean = [];

        foreach ($rules as $name => $rule) {
            $required = str_ends_with($rule, '!');
            $rule = rtrim($rule, '!');

            // A link's rel is not the author's to choose.
            if ($rule === 'rel') {
                $clean[$name] = HtmlPolicy::LINK_REL;

                continue;
            }

            if (! array_key_exists($name, $attrs) || $attrs[$name] === null) {
                if ($required) {
                    return null;
                }

                if (array_key_exists($name, $attrs)) {
                    $clean[$name] = null;
                }

                continue;
            }

            $value = $this->attribute($attrs[$name], $rule, $policy);

            if ($value === null && $required) {
                return null;
            }

            if ($value !== null) {
                $clean[$name] = $value;
            }
        }

        return $clean;
    }

    private function attribute(mixed $value, string $rule, HtmlPolicy $policy): mixed
    {
        if ($rule === 'intList') {
            return $this->intList($value);
        }

        if (! is_scalar($value)) {
            return null;
        }

        $string = (string) $value;

        return match ($rule) {
            'int' => filter_var($value, FILTER_VALIDATE_INT) === false ? null : (int) $value,
            'level' => in_array((int) $value, [1, 2, 3], true) && is_numeric($value) ? (int) $value : null,
            'align' => in_array($string, self::ALIGN, true) ? $string : null,
            'listType' => in_array($string, self::LIST_TYPES, true) ? $string : null,
            'link' => $policy->sanitizeLinkUrl($string),
            'media' => $policy->sanitizeMediaUrl($string),
            'target' => in_array($string, ['_blank', '_self'], true) ? $string : null,
            'class' => $policy->filterClasses($string),
            'language' => preg_match('/^[\w#+.-]{1,64}$/', $string) === 1 ? $string : null,
            'dimension' => preg_match('/^\d+(\.\d+)?(px|%)?$/', $string) === 1 ? $value : null,
            'color' => preg_match('/^(#[0-9a-fA-F]{3,8}|[a-zA-Z]{1,32})$/', $string) === 1 ? $string : null,
            default => $string,
        };
    }

    /**
     * A list of column widths: integers, or null for a column never resized.
     *
     * @return list<int|null>|null
     */
    private function intList(mixed $value): ?array
    {
        if (! is_array($value) || ! array_is_list($value)) {
            return null;
        }

        foreach ($value as $item) {
            if (! is_int($item) && $item !== null) {
                return null;
            }
        }

        return $value;
    }
}
