<?php

declare(strict_types=1);

namespace NyonCode\WireCore\Foundation\Html;

use Closure;
use NyonCode\WireCore\Exceptions\HtmlPolicyException;
use NyonCode\WireCore\Foundation\Contracts\SanitizesHtml;

/**
 * What a piece of rich content is allowed to keep: which elements, which of
 * their attributes, which inline styles and classes, and which URLs.
 *
 * An immutable value. Every method returns a changed copy and leaves the
 * original alone, so a field can start from {@see self::richContent()} and take
 * away what its editor cannot produce without touching anybody else's policy:
 *
 * ```php
 * HtmlPolicy::richContent()
 *     ->withoutElements('img')
 *     ->allowElement('iframe', ['src', 'width', 'height']);
 * ```
 *
 * An attribute can be allowed with any value (`'title'`) or only with values
 * that pass an {@see AttributeRule} (`'data-document-id' => AttributeRule::pattern('/^[0-9a-hjkmnp-tv-z]{26}$/i')`).
 * Allowing is additive: when two declarations name the same attribute, a value
 * either of them accepts is kept, and an attribute allowed without a rule
 * accepts any value. A custom node rendered as a `<span data-type="…">` does
 * not take a mention's `data-type` away.
 *
 * The policy only describes. Applying it is the {@see SanitizesHtml} contract's
 * job, which also decides what happens to everything the policy does not name:
 * an ordinary text-bearing element (`div`, `h4`, `font`, a table cell) is
 * unwrapped and its words kept; anything else (`script`, `style`, `iframe`,
 * `object`, form controls, an unknown tag) is removed together with its content.
 */
final class HtmlPolicy
{
    /** Tiptap's own `rel` for a link, forced onto every link that survives. */
    public const LINK_REL = 'noopener noreferrer nofollow';

    /** The elements a table is written with — taken away together by an editor without tables. */
    public const TABLE_ELEMENTS = ['table', 'colgroup', 'col', 'thead', 'tbody', 'tr', 'th', 'td'];

    /** The attributes that carry a stored mention's identity. */
    public const MENTION_ATTRIBUTES = ['data-type', 'data-id', 'data-mention-type', 'data-mention-trigger'];

    /**
     * @param  array<string, list<string>>  $elements  Tag => the attributes it may keep.
     * @param  array<string, array<string, list<AttributeRule>>>  $attributeRules  Tag => attribute => the rules
     *                                                                             a value must pass one of. An allowed
     *                                                                             attribute with no entry takes any value.
     * @param  array<string, string>  $styles  CSS property => regex its value must match.
     * @param  list<string>  $classes  Exact class tokens, or a prefix ending in `*`.
     * @param  list<string>  $linkSchemes
     * @param  list<string>  $mediaSchemes
     */
    private function __construct(
        private readonly array $elements,
        private readonly array $styles,
        private readonly array $classes,
        private readonly array $linkSchemes,
        private readonly array $mediaSchemes,
        private readonly bool $relativeUrls,
        private readonly array $attributeRules = [],
    ) {}

    /**
     * Everything a WireStack editor can write, and nothing else.
     *
     * The union of TiptapEditor with every extension switched on (images,
     * tables, highlight, text alignment, mentions), the legacy RichEditor's
     * execCommand vocabulary and the headings older content may carry. Display
     * surfaces use it because they cannot know which editor wrote the column;
     * an editor narrows it to what it was configured to produce.
     */
    public static function richContent(): self
    {
        $aligned = ['style'];
        $cell = ['colspan', 'rowspan', 'colwidth', 'style'];

        return new self(
            elements: [
                'p' => $aligned,
                'br' => [],
                'hr' => [],
                'h1' => $aligned,
                'h2' => $aligned,
                'h3' => $aligned,
                'h4' => $aligned,
                'h5' => $aligned,
                'h6' => $aligned,
                'strong' => [],
                'b' => [],
                'em' => [],
                'i' => [],
                'u' => [],
                's' => [],
                'strike' => [],
                'del' => [],
                'mark' => ['data-color'],
                'code' => ['class'],
                'pre' => [],
                'blockquote' => [],
                'ul' => [],
                'ol' => ['start', 'type'],
                'li' => [],
                'a' => ['href', 'target', 'rel', 'class', 'title'],
                'img' => ['src', 'alt', 'title', 'width', 'height', 'data-media-id'],
                'table' => ['style'],
                'colgroup' => [],
                'col' => ['style'],
                'thead' => [],
                'tbody' => [],
                'tr' => [],
                'th' => $cell,
                'td' => $cell,
                // A stored mention: an identity, read back by MentionRenderer.
                'span' => ['class', ...self::MENTION_ATTRIBUTES],
            ],
            styles: [
                'text-align' => '/^(left|center|right|justify)$/',
                // Tiptap's resizable tables write their column widths inline.
                'width' => '/^\d+(\.\d+)?(px|%)$/',
                'min-width' => '/^\d+(\.\d+)?(px|%)$/',
            ],
            classes: [
                // The classes the editors themselves write — the link styling
                // TiptapEditor configures, the mention node, a code block's language.
                'text-primary-600', 'underline', 'cursor-pointer',
                'wire-mention',
                'language-*',
            ],
            linkSchemes: ['http', 'https', 'mailto', 'tel'],
            mediaSchemes: ['http', 'https'],
            relativeUrls: true,
        );
    }

    /**
     * Allow an element, with these attributes on top of any it already keeps.
     *
     * A listed name takes any value; a name mapped to a rule takes only values
     * that pass it — `['href', 'data-document-id' => AttributeRule::pattern('/^\d+$/')]`.
     * A rule may also be written short: a regex string, a list of values, a Closure.
     *
     * @param  array<int|string, string|AttributeRule|Closure|list<scalar>>  $attributes
     */
    public function allowElement(string $tag, array $attributes = []): static
    {
        $tag = strtolower($tag);
        $elements = $this->elements;
        $rules = $this->attributeRules;
        $allowed = $elements[$tag] ?? [];

        foreach ($attributes as $key => $value) {
            if (is_int($key) && ! is_string($value)) {
                throw HtmlPolicyException::invalidRule((string) $key, $value);
            }

            $name = strtolower(is_int($key) ? $value : $key);

            if (is_int($key)) {
                // Allowed with any value: whatever rule it had no longer narrows it.
                unset($rules[$tag][$name]);
            } elseif (! in_array($name, $allowed, true) || isset($rules[$tag][$name])) {
                // A rule narrows only an attribute that was not already open to any value.
                $rules[$tag][$name][] = AttributeRule::from($value, $name);
            }

            $allowed[] = $name;
        }

        $elements[$tag] = array_values(array_unique($allowed));

        return $this->with(elements: $elements, attributeRules: array_filter($rules));
    }

    /**
     * Allow several elements at once — a tag => attributes map, each entry as
     * {@see allowElement()} takes it.
     *
     * @param  array<string, array<int|string, string|AttributeRule|Closure|list<scalar>>>  $elements
     */
    public function allowElements(array $elements): static
    {
        $policy = $this;

        foreach ($elements as $tag => $attributes) {
            $policy = $policy->allowElement($tag, $attributes);
        }

        return $policy;
    }

    /**
     * Stop allowing these elements. An ordinary text-bearing element is then
     * unwrapped and its words kept; any other is removed with its content.
     */
    public function withoutElements(string ...$tags): static
    {
        $elements = $this->elements;
        $rules = $this->attributeRules;

        foreach ($tags as $tag) {
            unset($elements[strtolower($tag)], $rules[strtolower($tag)]);
        }

        return $this->with(elements: $elements, attributeRules: $rules);
    }

    /** Stop allowing these attributes on one element; the element itself stays. */
    public function withoutAttributes(string $tag, string ...$attributes): static
    {
        $tag = strtolower($tag);

        if (! isset($this->elements[$tag])) {
            return $this;
        }

        $attributes = array_map(strtolower(...), $attributes);
        $elements = $this->elements;
        $elements[$tag] = array_values(array_diff($elements[$tag], $attributes));
        $rules = $this->attributeRules;

        foreach ($attributes as $attribute) {
            unset($rules[$tag][$attribute]);
        }

        return $this->with(elements: $elements, attributeRules: array_filter($rules));
    }

    /**
     * Allow inline style properties, each with the regex its value must match.
     * Every other declaration in a `style` attribute is removed.
     *
     * @param  array<string, string>  $properties  e.g. `['color' => '/^#[0-9a-f]{6}$/i']`
     */
    public function allowStyles(array $properties): static
    {
        $styles = $this->styles;

        foreach ($properties as $property => $pattern) {
            $styles[strtolower($property)] = $pattern;
        }

        return $this->with(styles: $styles);
    }

    /** Stop allowing these inline style properties. */
    public function withoutStyles(string ...$properties): static
    {
        $styles = $this->styles;

        foreach ($properties as $property) {
            unset($styles[strtolower($property)]);
        }

        return $this->with(styles: $styles);
    }

    /**
     * Allow class tokens: exact names, or a prefix ending in `*` (`language-*`).
     * Every other token in a `class` attribute is removed.
     */
    public function allowClasses(string ...$classes): static
    {
        return $this->with(classes: array_values(array_unique([...$this->classes, ...$classes])));
    }

    /**
     * The URL schemes a link may use — default `http`, `https`, `mailto`, `tel`.
     *
     * @param  list<string>  $schemes
     */
    public function linkSchemes(array $schemes): static
    {
        return $this->with(linkSchemes: array_map(strtolower(...), $schemes));
    }

    /**
     * The URL schemes an image (or other media) may load from — default `http`, `https`.
     *
     * @param  list<string>  $schemes
     */
    public function mediaSchemes(array $schemes): static
    {
        return $this->with(mediaSchemes: array_map(strtolower(...), $schemes));
    }

    /** Whether a URL with no scheme (`/articles/12`, `#top`) is kept — default true. */
    public function allowRelativeUrls(bool $condition = true): static
    {
        return $this->with(relativeUrls: $condition);
    }

    // ─── Reading ───────────────────────────────────────────────────

    /** @return array<string, list<string>> */
    public function getElements(): array
    {
        return $this->elements;
    }

    public function allowsElement(string $tag): bool
    {
        return isset($this->elements[strtolower($tag)]);
    }

    /**
     * The rules an attribute's value is held to, by tag and attribute. An
     * allowed attribute that is not listed takes any value.
     *
     * @return array<string, array<string, list<AttributeRule>>>
     */
    public function getAttributeRules(): array
    {
        return $this->attributeRules;
    }

    /**
     * An attribute value as it may be kept on this element, or null when it may
     * not: the first of the attribute's rules to accept it decides. An attribute
     * with no rules is returned as it is — whether it is allowed at all is
     * {@see getElements()}'s question.
     */
    public function sanitizeAttributeValue(string $tag, string $attribute, string $value): ?string
    {
        $rules = $this->attributeRules[strtolower($tag)][strtolower($attribute)] ?? null;

        if ($rules === null) {
            return $value;
        }

        foreach ($rules as $rule) {
            $kept = $rule->applyToHtml($value, $this);

            if ($kept !== null) {
                return $kept;
            }
        }

        return null;
    }

    /** @return array<string, string> */
    public function getStyles(): array
    {
        return $this->styles;
    }

    /** @return list<string> */
    public function getClasses(): array
    {
        return $this->classes;
    }

    /** @return list<string> */
    public function getLinkSchemes(): array
    {
        return $this->linkSchemes;
    }

    /** @return list<string> */
    public function getMediaSchemes(): array
    {
        return $this->mediaSchemes;
    }

    public function allowsRelativeUrls(): bool
    {
        return $this->relativeUrls;
    }

    /** Whether one `property: value` declaration may stay. */
    public function allowsStyle(string $property, string $value): bool
    {
        $pattern = $this->styles[strtolower(trim($property))] ?? null;

        return $pattern !== null && preg_match($pattern, trim($value)) === 1;
    }

    /** Whether one class token may stay. */
    public function allowsClass(string $class): bool
    {
        foreach ($this->classes as $allowed) {
            if ($allowed === $class) {
                return true;
            }

            if (str_ends_with($allowed, '*')
                && str_starts_with($class, substr($allowed, 0, -1))
                && preg_match('/^[\w#+.-]+$/', $class) === 1) {
                return true;
            }
        }

        return false;
    }

    /** A `class` attribute with only the allowed tokens, or null when none is left. */
    public function filterClasses(string $value): ?string
    {
        $tokens = preg_split('/\s+/', trim($value), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $kept = array_values(array_filter($tokens, $this->allowsClass(...)));

        return $kept === [] ? null : implode(' ', $kept);
    }

    /** A link target as it may be stored, or null when it may not be stored at all. */
    public function sanitizeLinkUrl(string $url): ?string
    {
        return $this->sanitizeUrl($url, $this->linkSchemes);
    }

    /** A media source as it may be stored, or null when it may not be stored at all. */
    public function sanitizeMediaUrl(string $url): ?string
    {
        return $this->sanitizeUrl($url, $this->mediaSchemes);
    }

    /** Identifies the policy, so a sanitiser built for it can be reused. */
    public function key(): string
    {
        $rules = array_map(
            fn (array $attributes): array => array_map(
                fn (array $list): array => array_map(fn (AttributeRule $rule): string => $rule->key(), $list),
                $attributes,
            ),
            $this->attributeRules,
        );

        return md5(serialize([
            $this->elements, $this->styles, $this->classes,
            $this->linkSchemes, $this->mediaSchemes, $this->relativeUrls, $rules,
        ]));
    }

    // ─── Internals ─────────────────────────────────────────────────

    /**
     * The scheme is read the way a browser reads it: leading and trailing
     * control characters and spaces are ignored, and a tab or a line break
     * anywhere is removed — `java\tscript:` is `javascript:` to a browser, so
     * it is to this check too. What is kept is that cleaned value.
     *
     * @param  list<string>  $schemes
     */
    private function sanitizeUrl(string $url, array $schemes): ?string
    {
        $clean = (string) preg_replace('/[\t\n\r]/', '', trim($url, "\x00..\x20"));

        if ($clean === '') {
            return null;
        }

        if (preg_match('/^([a-zA-Z][a-zA-Z0-9+.\-]*):/', $clean, $match) === 1) {
            return in_array(strtolower($match[1]), $schemes, true) ? $clean : null;
        }

        // `//host/path` borrows the page's scheme; it is a full URL to another
        // host, not a relative one, and is only as safe as http(s) is allowed.
        if (str_starts_with($clean, '//') || str_starts_with($clean, '\\\\') || str_starts_with($clean, '/\\')) {
            return in_array('https', $schemes, true) || in_array('http', $schemes, true) ? $clean : null;
        }

        return $this->relativeUrls ? $clean : null;
    }

    /**
     * @param  array<string, list<string>>|null  $elements
     * @param  array<string, string>|null  $styles
     * @param  list<string>|null  $classes
     * @param  list<string>|null  $linkSchemes
     * @param  list<string>|null  $mediaSchemes
     * @param  array<string, array<string, list<AttributeRule>>>|null  $attributeRules
     */
    private function with(
        ?array $elements = null,
        ?array $styles = null,
        ?array $classes = null,
        ?array $linkSchemes = null,
        ?array $mediaSchemes = null,
        ?bool $relativeUrls = null,
        ?array $attributeRules = null,
    ): static {
        return new self(
            $elements ?? $this->elements,
            $styles ?? $this->styles,
            $classes ?? $this->classes,
            $linkSchemes ?? $this->linkSchemes,
            $mediaSchemes ?? $this->mediaSchemes,
            $relativeUrls ?? $this->relativeUrls,
            $attributeRules ?? $this->attributeRules,
        );
    }
}
