<?php

declare(strict_types=1);

namespace NyonCode\WireCore\Foundation\Html;

use NyonCode\WireCore\Foundation\Contracts\SanitizesHtml;
use NyonCode\WireCore\Foundation\Html\AttributeSanitizers\ClassAttributeSanitizer;
use NyonCode\WireCore\Foundation\Html\AttributeSanitizers\RuleAttributeSanitizer;
use NyonCode\WireCore\Foundation\Html\AttributeSanitizers\StyleAttributeSanitizer;
use Symfony\Component\HtmlSanitizer\HtmlSanitizer;
use Symfony\Component\HtmlSanitizer\HtmlSanitizerAction;
use Symfony\Component\HtmlSanitizer\HtmlSanitizerConfig;

/**
 * The default {@see SanitizesHtml}: `symfony/html-sanitizer`, configured from
 * an {@see HtmlPolicy}.
 *
 * What the policy does not name is decided here, in two tiers:
 *
 *  - **unwrapped** — {@see self::UNWRAPPED}: ordinary text-bearing elements. A
 *    `<div>` the legacy editor wrote, a `<h4>` an editor without it cannot
 *    show: the tag goes, the words stay;
 *  - **dropped with its content** — everything else: scripts, styles, embedded
 *    documents, form controls, SVG and MathML, and any element nobody listed.
 *    Their content is code or a second document, never text an author meant
 *    to keep.
 *
 * The default is to drop, and the unwrap list is the exception, on purpose:
 * symfony/html-sanitizer only applies a configured action to an element it
 * expects in the context being sanitised, so with "unwrap" as the default a
 * `<style>` in body content fell through to it and printed its CSS as text.
 *
 * A policy can still allow an element from the first list (an application that
 * embeds videos allows `iframe` on purpose); this only decides the default.
 *
 * Attributes are dropped unless the policy names them. `href` and `src` keep
 * only the schemes the policy allows; `style` and `class` keep only the
 * declarations and tokens it allows; an attribute allowed with an
 * {@see AttributeRule} keeps only a value the rule accepts; a link's `rel` is always
 * {@see HtmlPolicy::LINK_REL}, so `target="_blank"` cannot hand the opened page
 * a `window.opener`.
 *
 * One configured sanitiser per distinct policy: a table of rich-content cells
 * builds it once. The cache is bounded ({@see self::MAX_CACHED}) — a policy
 * holding an {@see AttributeRule::using()} Closure is keyed by that Closure's
 * identity, and a field that builds its Closure per request would otherwise
 * grow it for as long as a long-lived worker (Octane, a queue) runs.
 */
final class SymfonyHtmlSanitizer implements SanitizesHtml
{
    /** Removed but with their content kept, unless a policy allows them. */
    public const UNWRAPPED = [
        'div', 'span', 'p', 'section', 'article', 'header', 'footer', 'main', 'aside', 'nav',
        'hgroup', 'address', 'figure', 'figcaption', 'picture', 'blockquote', 'pre', 'code',
        'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'b', 'i', 'u', 's', 'strike', 'em', 'strong', 'mark',
        'small', 'big', 'tt', 'font', 'center', 'sub', 'sup', 'abbr', 'cite', 'dfn', 'kbd',
        'samp', 'var', 'time', 'data', 'q', 'bdi', 'bdo', 'ins', 'del', 'label', 'legend',
        'fieldset', 'details', 'summary', 'ul', 'ol', 'li', 'dl', 'dt', 'dd', 'menu', 'a',
        'table', 'caption', 'colgroup', 'thead', 'tbody', 'tfoot', 'tr', 'th', 'td',
        'ruby', 'rt', 'rp', 'wbr', 'nobr', 'marquee', 'blink',
    ];

    /**
     * Symfony entity-encodes these in text and attribute values for browsers
     * that no longer exist. They are harmless inside text and inside the
     * double-quoted attributes it writes, and decoding them keeps a document
     * that was already clean byte-for-byte what the editor wrote — an e-mail
     * address stays searchable as `@`.
     */
    private const DECODED = [
        '&#039;' => "'",
        '&#43;' => '+',
        '&#61;' => '=',
        '&#64;' => '@',
        '&#96;' => '`',
    ];

    /** How many configured sanitisers are kept; the oldest goes first. */
    public const MAX_CACHED = 32;

    /** @var array<string, HtmlSanitizer> */
    private array $sanitizers = [];

    public function sanitize(string $html, HtmlPolicy $policy): string
    {
        if (trim($html) === '') {
            return '';
        }

        return strtr($this->sanitizerFor($policy)->sanitize($html), self::DECODED);
    }

    private function sanitizerFor(HtmlPolicy $policy): HtmlSanitizer
    {
        $key = $policy->key();

        if (isset($this->sanitizers[$key])) {
            return $this->sanitizers[$key];
        }

        if (count($this->sanitizers) >= self::MAX_CACHED) {
            unset($this->sanitizers[array_key_first($this->sanitizers)]);
        }

        return $this->sanitizers[$key] = new HtmlSanitizer($this->configure($policy));
    }

    private function configure(HtmlPolicy $policy): HtmlSanitizerConfig
    {
        $config = (new HtmlSanitizerConfig)
            ->defaultAction(HtmlSanitizerAction::Drop)
            // Symfony truncates at 20 000 bytes by default — an article longer
            // than that would lose its end on every save.
            ->withMaxInputLength(-1)
            ->allowLinkSchemes($policy->getLinkSchemes())
            ->allowMediaSchemes($policy->getMediaSchemes())
            ->allowRelativeLinks($policy->allowsRelativeUrls())
            ->allowRelativeMedias($policy->allowsRelativeUrls())
            ->withAttributeSanitizer(new StyleAttributeSanitizer($policy))
            ->withAttributeSanitizer(new ClassAttributeSanitizer($policy));

        if ($policy->getAttributeRules() !== []) {
            $config = $config->withAttributeSanitizer(new RuleAttributeSanitizer($policy));
        }

        foreach (self::UNWRAPPED as $tag) {
            $config = $config->blockElement($tag);
        }

        foreach ($policy->getElements() as $tag => $attributes) {
            $config = $config->allowElement($tag, $attributes);
        }

        if ($policy->allowsElement('a')) {
            $config = $config->forceAttribute('a', 'rel', HtmlPolicy::LINK_REL);
        }

        return $config;
    }
}
