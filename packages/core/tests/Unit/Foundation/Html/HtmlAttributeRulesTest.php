<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Blade;
use NyonCode\WireCore\Foundation\Contracts\SanitizesHtml;
use NyonCode\WireCore\Foundation\Html\AttributeRule;
use NyonCode\WireCore\Foundation\Html\HtmlPolicy;
use NyonCode\WireCore\Foundation\Html\RichContentExtensions;
use NyonCode\WireCore\Foundation\Html\SymfonyHtmlSanitizer;
use NyonCode\WireCore\Infolists\Components\HtmlEntry;

/*
 * An attribute allowed with a rule keeps only a value the rule accepts — and an
 * application's registered nodes reach every surface that prints rich content,
 * so nothing a save kept is stripped on display.
 */

const CORE_NEXUS_ULID = '01HZY3K4M5N6P7Q8R9S0T1V2W3';

const CORE_LINK_REL = ' rel="'.HtmlPolicy::LINK_REL.'"';

function nexusPolicy(): HtmlPolicy
{
    return HtmlPolicy::richContent()->allowElement('a', [
        'data-type' => ['nexus-link'],
        'data-document-id' => '/^[0-9A-Z]{26}$/',
        'data-href' => AttributeRule::url(),
    ]);
}

function sanitizeWith(HtmlPolicy $policy, string $html): string
{
    return app(SanitizesHtml::class)->sanitize($html, $policy);
}

it('keeps an attribute whose value passes its rule', function () {
    $html = '<p><a data-type="nexus-link" data-document-id="'.CORE_NEXUS_ULID.'"'.CORE_LINK_REL.'>Smlouva</a></p>';

    expect(sanitizeWith(nexusPolicy(), $html))->toBe($html);
});

it('drops an attribute whose value fails its rule, and keeps the element', function () {
    expect(sanitizeWith(nexusPolicy(), '<p><a data-type="other" data-document-id="1 OR 1=1">x</a></p>'))
        ->toBe('<p><a'.CORE_LINK_REL.'>x</a></p>');
});

it('holds a url-kind attribute to the link schemes', function () {
    expect(sanitizeWith(nexusPolicy(), '<p><a data-href="javascript:alert(1)">x</a><a data-href="https://a.cz">y</a></p>'))
        ->toBe('<p><a'.CORE_LINK_REL.'>x</a><a data-href="https://a.cz"'.CORE_LINK_REL.'>y</a></p>');
});

it('drops an attribute the element was not allowed at all', function () {
    expect(sanitizeWith(nexusPolicy(), '<p><a data-secret="1" data-document-id="'.CORE_NEXUS_ULID.'">x</a></p>'))
        ->toBe('<p><a data-document-id="'.CORE_NEXUS_ULID.'"'.CORE_LINK_REL.'>x</a></p>');
});

it('never lets a rule narrow an attribute already open to any value', function () {
    // A mention's span already takes any data-type; a custom node rendered as a
    // span must not take "mention" away from it.
    $policy = HtmlPolicy::richContent()->allowElement('span', ['data-type' => ['nexus-link']]);

    expect($policy->getAttributeRules())->toBe([])
        ->and(sanitizeWith($policy, '<span data-type="mention">x</span>'))->toBe('<span data-type="mention">x</span>');
});

it('keeps a value any one of the declarations accepts', function () {
    $policy = HtmlPolicy::richContent()
        ->allowElement('div', ['data-kind' => ['a']])
        ->allowElement('div', ['data-kind' => ['b']]);

    expect(sanitizeWith($policy, '<div data-kind="a">1</div><div data-kind="b">2</div><div data-kind="c">3</div>'))
        ->toBe('<div data-kind="a">1</div><div data-kind="b">2</div><div>3</div>');
});

it('opens an attribute to any value when it is later allowed without a rule', function () {
    $policy = HtmlPolicy::richContent()
        ->allowElement('div', ['data-kind' => ['a']])
        ->allowElement('div', ['data-kind']);

    expect($policy->getAttributeRules())->toBe([])
        ->and(sanitizeWith($policy, '<div data-kind="z">1</div>'))->toBe('<div data-kind="z">1</div>');
});

it('takes the rules away with the attribute or the element', function () {
    $policy = nexusPolicy();

    expect($policy->withoutAttributes('a', 'data-type', 'data-document-id', 'data-href')->getAttributeRules())->toBe([])
        ->and($policy->withoutElements('a')->getAttributeRules())->toBe([])
        ->and($policy->sanitizeAttributeValue('p', 'style', 'text-align: left'))->toBe('text-align: left');
});

it('keys a policy by its rules, so two different rule sets never share a sanitiser', function () {
    $a = HtmlPolicy::richContent()->allowElement('div', ['data-x' => '/^a$/']);
    $b = HtmlPolicy::richContent()->allowElement('div', ['data-x' => '/^b$/']);

    expect($a->key())->not->toBe($b->key())
        ->and(sanitizeWith($a, '<div data-x="a">1</div>'))->toBe('<div data-x="a">1</div>')
        ->and(sanitizeWith($b, '<div data-x="a">1</div>'))->toBe('<div>1</div>');
});

it('allows several elements in one call', function () {
    $policy = HtmlPolicy::richContent()->allowElements([
        'figure' => ['data-media-id' => '/^\d+$/'],
        'figcaption' => [],
    ]);

    expect(sanitizeWith($policy, '<figure data-media-id="12"><img src="/m/12.png"><figcaption>Foto</figcaption></figure>'))
        ->toBe('<figure data-media-id="12"><img src="/m/12.png" /><figcaption>Foto</figcaption></figure>');
});

it('keeps a bounded number of configured sanitisers', function () {
    $sanitizer = new SymfonyHtmlSanitizer;

    for ($i = 0; $i <= SymfonyHtmlSanitizer::MAX_CACHED + 5; $i++) {
        $policy = HtmlPolicy::richContent()->allowElement('div', ['data-i' => AttributeRule::using(fn () => true)]);
        $sanitizer->sanitize('<div data-i="1">x</div>', $policy);
    }

    $cache = (new ReflectionProperty($sanitizer, 'sanitizers'))->getValue($sanitizer);

    expect($cache)->toHaveCount(SymfonyHtmlSanitizer::MAX_CACHED);
});

// ─── Registered extensions on the display surfaces ────────────────

function registerNexusLink(): void
{
    app(RichContentExtensions::class)->allowNode(
        'nexusLink',
        attributes: ['documentId' => AttributeRule::pattern('/^[0-9A-Z]{26}$/')->required()],
        renderedAs: ['a' => ['data-type' => ['nexus-link'], 'data-document-id' => '/^[0-9A-Z]{26}$/']],
    );
}

it('adds what every registered node and mark renders to the display policy', function () {
    registerNexusLink();
    app(RichContentExtensions::class)->allowMark('comment', ['id' => '/^\d+$/'], renderedAs: ['span' => ['data-comment-id' => '/^\d+$/']]);

    $extensions = app(RichContentExtensions::class);
    $policy = $extensions->htmlPolicy();

    expect($extensions->nodes())->toHaveCount(1)
        ->and($extensions->marks()[0]['type'])->toBe('comment')
        ->and($extensions->marks()[0]['attributes']['id'])->toBeInstanceOf(AttributeRule::class)
        ->and($policy->getAttributeRules()['a'])->toHaveKeys(['data-type', 'data-document-id'])
        ->and($policy->getAttributeRules()['span'])->toHaveKey('data-comment-id')
        ->and($extensions->htmlPolicy())->toBe($policy)
        ->and($extensions->htmlPolicy(HtmlPolicy::richContent()->withoutElements('a'))->allowsElement('a'))->toBeTrue();
});

it('forgets the built policy when another node is registered', function () {
    $extensions = app(RichContentExtensions::class);
    $before = $extensions->htmlPolicy();

    registerNexusLink();

    expect($extensions->htmlPolicy())->not->toBe($before)
        ->and($extensions->htmlPolicy()->getAttributeRules())->toHaveKey('a');
});

it('refuses a bad rule where the node is registered', function () {
    app(RichContentExtensions::class)->allowNode('x', renderedAs: ['div' => ['data-x' => 'not a regex']]);
})->throws(InvalidArgumentException::class);

it('prints a registered node through <x-wire::rich-content> and HtmlEntry, and still nothing that runs', function () {
    registerNexusLink();

    $stored = '<p><a data-type="nexus-link" data-document-id="'.CORE_NEXUS_ULID.'">Smlouva</a>'
        .'<a data-type="nexus-link" data-document-id="x" onclick="alert(1)">Bad</a></p>';
    $expected = '<p><a data-type="nexus-link" data-document-id="'.CORE_NEXUS_ULID.'"'.CORE_LINK_REL.'>Smlouva</a>'
        .'<a data-type="nexus-link"'.CORE_LINK_REL.'>Bad</a></p>';

    expect(Blade::render('<x-wire::rich-content :html="$html" />', ['html' => $stored]))->toContain($expected)
        ->and(HtmlEntry::make('body')->record(['body' => $stored])->getRenderedHtml())->toBe($expected);
});

it('strips a node nobody registered on display, as before', function () {
    $stored = '<p><a data-type="nexus-link" data-document-id="'.CORE_NEXUS_ULID.'">Smlouva</a></p>';

    expect(HtmlEntry::make('body')->record(['body' => $stored])->getRenderedHtml())->toBe('<p><a'.CORE_LINK_REL.'>Smlouva</a></p>');
});

it('refuses a rule given without the attribute it is for', function () {
    HtmlPolicy::richContent()->allowElement('div', [AttributeRule::url()]);
})->throws(InvalidArgumentException::class, 'attribute [0]');
