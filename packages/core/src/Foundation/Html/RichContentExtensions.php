<?php

declare(strict_types=1);

namespace NyonCode\WireCore\Foundation\Html;

use Closure;

/**
 * The application's own rich-content vocabulary: the custom TipTap nodes and
 * marks its editors write, the attributes they carry, and the HTML they render
 * to. Registered once and honoured everywhere — by every TiptapEditor when it
 * sanitises a value, and by every display surface (`<x-wire::rich-content>`,
 * `HtmlEntry`, `TextColumn::richContent()`) when it prints one, so a surface
 * never strips what a save kept.
 *
 * ```php
 * // AppServiceProvider::boot()
 * app(RichContentExtensions::class)->allowNode(
 *     'nexusLink',
 *     attributes: ['documentId' => AttributeRule::pattern('/^[0-9a-hjkmnp-tv-z]{26}$/i')->required()],
 *     content: true,
 *     renderedAs: ['a' => ['data-type' => ['nexus-link'], 'data-document-id' => '/^[0-9a-hjkmnp-tv-z]{26}$/i']],
 * );
 * ```
 *
 * `attributes` is what a TipTap JSON document may store on the node; each is
 * held to its {@see AttributeRule}. `renderedAs` is the HTML the node renders
 * to — tag => attributes, as {@see HtmlPolicy::allowElement()} takes it — and is
 * what a stored HTML value, and every display surface, keeps of it.
 *
 * A singleton filled at boot. It is read on every sanitisation and never
 * changed by one, so it is safe under Octane — as long as it is only written
 * from a service provider, not per request.
 */
final class RichContentExtensions
{
    /**
     * @var list<array{type: string, attributes: array<string, AttributeRule>, content: bool, renderedAs: array<string, array<int|string, mixed>>}>
     */
    private array $nodes = [];

    /**
     * @var list<array{type: string, attributes: array<string, AttributeRule>, renderedAs: array<string, array<int|string, mixed>>}>
     */
    private array $marks = [];

    /** The default-based policy, built once — a table prints with it per cell. */
    private ?HtmlPolicy $policy = null;

    /**
     * Allow a node type in every rich-text document.
     *
     * @param  array<string, AttributeRule|string|Closure|list<scalar>>  $attributes  JSON attribute => rule.
     * @param  bool  $content  Whether the node may hold child nodes (still checked one by one); false keeps it a leaf.
     * @param  array<string, array<int|string, mixed>>  $renderedAs  HTML tag => its attributes, as allowElement() takes them.
     */
    public function allowNode(string $type, array $attributes = [], bool $content = true, array $renderedAs = []): static
    {
        $this->policy = null;
        $this->nodes[] = [
            'type' => $type,
            'attributes' => self::rules($attributes),
            'content' => $content,
            'renderedAs' => self::validated($renderedAs),
        ];

        return $this;
    }

    /**
     * Allow a mark type in every rich-text document.
     *
     * @param  array<string, AttributeRule|string|Closure|list<scalar>>  $attributes  JSON attribute => rule.
     * @param  array<string, array<int|string, mixed>>  $renderedAs  HTML tag => its attributes, as allowElement() takes them.
     */
    public function allowMark(string $type, array $attributes = [], array $renderedAs = []): static
    {
        $this->policy = null;
        $this->marks[] = [
            'type' => $type,
            'attributes' => self::rules($attributes),
            'renderedAs' => self::validated($renderedAs),
        ];

        return $this;
    }

    /**
     * The registered nodes, in registration order.
     *
     * @return list<array{type: string, attributes: array<string, AttributeRule>, content: bool, renderedAs: array<string, array<int|string, mixed>>}>
     */
    public function nodes(): array
    {
        return $this->nodes;
    }

    /**
     * The registered marks, in registration order.
     *
     * @return list<array{type: string, attributes: array<string, AttributeRule>, renderedAs: array<string, array<int|string, mixed>>}>
     */
    public function marks(): array
    {
        return $this->marks;
    }

    /**
     * The policy every display surface prints with: the given one — by default
     * {@see HtmlPolicy::richContent()} — plus the HTML every registered node and
     * mark renders to.
     */
    public function htmlPolicy(?HtmlPolicy $base = null): HtmlPolicy
    {
        if ($base === null) {
            return $this->policy ??= $this->htmlPolicy(HtmlPolicy::richContent());
        }

        $policy = $base;

        foreach ([...$this->nodes, ...$this->marks] as $declaration) {
            $policy = $policy->allowElements($declaration['renderedAs']);
        }

        return $policy;
    }

    /**
     * Every attribute's rule in its long form, so a bad rule throws here, at boot.
     *
     * @param  array<string, mixed>  $attributes
     * @return array<string, AttributeRule>
     */
    public static function rules(array $attributes): array
    {
        $rules = [];

        foreach ($attributes as $name => $rule) {
            $rules[(string) $name] = AttributeRule::from($rule, (string) $name);
        }

        return $rules;
    }

    /**
     * The HTML a node renders to, checked now rather than at the first render.
     *
     * @param  array<string, array<int|string, mixed>>  $renderedAs
     * @return array<string, array<int|string, mixed>>
     */
    private static function validated(array $renderedAs): array
    {
        HtmlPolicy::richContent()->allowElements($renderedAs);

        return $renderedAs;
    }
}
