<?php

declare(strict_types=1);

use NyonCode\WireCore\Foundation\Contracts\SanitizesHtml;
use NyonCode\WireCore\Foundation\Html\HtmlPolicy;
use NyonCode\WireCore\Foundation\Html\SymfonyHtmlSanitizer;

/*
 * The default sanitiser against the vectors the OWASP XSS filter-evasion cheat
 * sheet catalogues, plus the ones that matter in a Tailwind admin (a class or a
 * style that lays a sheet over the page).
 *
 * The check is structural, not a substring search: the output is parsed back
 * and every element, attribute and URL in it is held against the policy. A
 * payload's words may survive as text — `alert(1)` inside a dropped tag's
 * sibling is harmless — but nothing that runs may.
 */

function sanitizeRich(string $html, ?HtmlPolicy $policy = null): string
{
    return app(SanitizesHtml::class)->sanitize($html, $policy ?? HtmlPolicy::richContent());
}

function expectStructurallyInert(string $html, HtmlPolicy $policy): void
{
    expect($html)->toBeString();

    if (trim($html) === '') {
        expect($html)->toBe('');

        return;
    }

    $dom = new DOMDocument;
    $previous = libxml_use_internal_errors(true);
    $dom->loadHTML('<?xml encoding="utf-8" ?><div id="root">'.$html.'</div>', LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD);
    libxml_clear_errors();
    libxml_use_internal_errors($previous);

    $allowed = $policy->getElements();

    foreach ((new DOMXPath($dom))->query('//div[@id="root"]//*') ?: [] as $element) {
        assert($element instanceof DOMElement);
        $tag = strtolower($element->tagName);

        expect(array_key_exists($tag, $allowed))->toBeTrue("<{$tag}> is not in the policy");

        foreach ($element->attributes ?? [] as $attribute) {
            $name = strtolower($attribute->name);
            $value = $attribute->value;

            expect(str_starts_with($name, 'on'))->toBeFalse("event handler {$name} survived")
                ->and(in_array($name, [...$allowed[$tag], 'rel'], true))->toBeTrue("{$name} on <{$tag}> is not in the policy");

            if (in_array($name, ['href', 'src'], true)) {
                expect(preg_match('/^\s*(javascript|vbscript|data|file|blob)\s*:/i', $value))->toBe(0, "{$name}={$value}");
            }

            if ($name === 'style') {
                foreach (array_filter(explode(';', $value)) as $declaration) {
                    [$property, $propertyValue] = array_map(trim(...), explode(':', $declaration, 2));
                    expect($policy->allowsStyle($property, $propertyValue))->toBeTrue("style {$declaration}");
                }
            }

            if ($name === 'class') {
                foreach (preg_split('/\s+/', trim($value)) ?: [] as $class) {
                    expect($policy->allowsClass($class))->toBeTrue("class {$class}");
                }
            }
        }
    }
}

dataset('owasp xss vectors', [
    'script' => ['<script>alert(1)</script>'],
    'script, uppercase' => ['<SCRIPT SRC=https://xss.example/xss.js></SCRIPT>'],
    'script, malformed nesting' => ['<<SCRIPT>alert("XSS");//<</SCRIPT>'],
    'img onerror' => ['<img src=x onerror=alert(1)>'],
    'img onerror, no quotes, slash' => ['<img/src=x/onerror=alert(1)>'],
    'img javascript src' => ['<IMG SRC="javascript:alert(\'XSS\');">'],
    'img javascript src, backticks' => ['<IMG SRC=`javascript:alert("XSS")`>'],
    'img broken quotes' => ['<IMG """><SCRIPT>alert("XSS")</SCRIPT>">'],
    'img srcset javascript' => ['<img src="/a.png" srcset="javascript:alert(1)">'],
    'img data svg' => ['<img src="data:image/svg+xml;base64,PHN2ZyBvbmxvYWQ9YWxlcnQoMSk+">'],
    'a javascript' => ['<a href="javascript:alert(1)">x</a>'],
    'a javascript, mixed case' => ['<a href="JaVaScRiPt:alert(1)">x</a>'],
    'a javascript, leading space' => ['<a href="  javascript:alert(1)">x</a>'],
    'a javascript, tab entity' => ['<a href="java&#x09;script:alert(1)">x</a>'],
    'a javascript, newline entity' => ['<a href="java&#10;script:alert(1)">x</a>'],
    'a javascript, decimal entities' => ['<a href="&#106;&#97;&#118;&#97;&#115;&#99;&#114;&#105;&#112;&#116;&#58;alert(1)">x</a>'],
    'a vbscript' => ['<a href="vbscript:msgbox(1)">x</a>'],
    'a data html' => ['<a href="data:text/html;base64,PHNjcmlwdD5hbGVydCgxKTwvc2NyaXB0Pg==">x</a>'],
    'a onclick' => ['<a href="#" onclick="alert(1)">x</a>'],
    'p onmouseover' => ['<p onmouseover="alert(1)">x</p>'],
    'iframe javascript' => ['<iframe src="javascript:alert(1)"></iframe>'],
    'iframe srcdoc' => ['<iframe srcdoc="&lt;script&gt;alert(1)&lt;/script&gt;"></iframe>'],
    'svg onload' => ['<svg onload=alert(1)>'],
    'svg script' => ['<svg><script>alert(1)</script></svg>'],
    'math mxss' => ['<math><mtext><table><mglyph><style><img src=x onerror=alert(1)>'],
    'noscript mxss' => ['<noscript><p title="</noscript><img src=x onerror=alert(1)>">'],
    'template' => ['<template><script>alert(1)</script></template>'],
    'body onload' => ['<body onload=alert(1)>'],
    'style element' => ['<style>@import "https://xss.example/x.css";</style><p>x</p>'],
    'style url' => ['<p style="background:url(javascript:alert(1))">x</p>'],
    'style expression' => ['<p style="width: expression(alert(1))">x</p>'],
    'style overlay' => ['<p style="position:fixed;inset:0;z-index:9999">x</p>'],
    'class overlay' => ['<span class="fixed inset-0 z-50 opacity-0">x</span>'],
    'object' => ['<object data="javascript:alert(1)"></object>'],
    'embed' => ['<embed src="javascript:alert(1)">'],
    'form' => ['<form action="javascript:alert(1)"><button>x</button></form>'],
    'input autofocus' => ['<input onfocus=alert(1) autofocus>'],
    'details ontoggle' => ['<details open ontoggle=alert(1)>'],
    'video source onerror' => ['<video><source onerror=alert(1)></video>'],
    'base' => ['<base href="javascript:alert(1)//">'],
    'meta refresh' => ['<meta http-equiv="refresh" content="0;url=javascript:alert(1)">'],
    'link stylesheet' => ['<link rel=stylesheet href="javascript:alert(1)">'],
    'table background' => ['<table background="javascript:alert(1)"><tr><td>x</td></tr></table>'],
    'mention with handler' => ['<span data-type="mention" data-id="1" onclick="alert(1)">@x</span>'],
    'code language injection' => ['<pre><code class="language-js fixed inset-0">x</code></pre>'],
]);

it('leaves nothing executable from an OWASP vector', function (string $payload) {
    $policy = HtmlPolicy::richContent();

    expectStructurallyInert(sanitizeRich($payload, $policy), $policy);
})->with('owasp xss vectors');

it('removes scripts and embedded documents together with their content', function () {
    expect(sanitizeRich('<p>a</p><script>alert(1)</script><style>p{}</style><iframe>doc</iframe>'))
        ->toBe('<p>a</p>');
});

it('unwraps an element it does not know, keeping the words', function () {
    expect(sanitizeRich('<div><section>Kept <font color="red">text</font></section></div>'))
        ->toBe('Kept text');
});

it('keeps what the editors write, unchanged', function (string $html) {
    expect(sanitizeRich($html))->toBe($html);
})->with([
    'formatting' => ['<p>Bold <strong>a</strong> <em>b</em> <u>c</u> <s>d</s> <code>e</code></p>'],
    'headings' => ['<h1>One</h1><h2 style="text-align: center">Two</h2><h3>Three</h3>'],
    'lists' => ['<ul><li><p>a</p></li></ul><ol start="3"><li><p>b</p></li></ol>'],
    'quote and code' => ['<blockquote><p>q</p></blockquote><pre><code class="language-php">echo 1;</code></pre>'],
    'mention' => ['<p><span data-type="mention" class="wire-mention" data-id="5" data-mention-type="article" data-mention-trigger="#">#Ceník</span></p>'],
    'table' => ['<table style="min-width: 75px"><colgroup><col style="min-width: 25px" /></colgroup><tbody><tr><th colspan="1" rowspan="1"><p>h</p></th></tr></tbody></table>'],
    'characters symfony would encode' => ["<p>it's me@example.cz, 1+1=2 `x`</p>"],
]);

it('writes the editor link rel onto every link', function () {
    expect(sanitizeRich('<a href="https://example.cz" target="_blank" rel="opener" class="text-primary-600 underline cursor-pointer">x</a>'))
        ->toBe('<a href="https://example.cz" target="_blank" class="text-primary-600 underline cursor-pointer" rel="'.HtmlPolicy::LINK_REL.'">x</a>');
});

it('keeps the safe schemes and relative urls', function () {
    expect(sanitizeRich('<a href="mailto:a@b.cz">m</a><a href="tel:+420123">t</a><a href="/clanky/1">r</a><img src="/storage/a.png">'))
        ->toContain('href="mailto:a@b.cz"')
        ->toContain('href="tel:+420123"')
        ->toContain('href="/clanky/1"')
        ->toContain('src="/storage/a.png"');
});

it('does not truncate a long document', function () {
    $html = '<p>'.str_repeat('Dlouhý text. ', 5000).'</p>';

    expect(strlen($html))->toBeGreaterThan(20_000)
        ->and(sanitizeRich($html))->toBe($html);
});

it('is idempotent', function (string $payload) {
    $once = sanitizeRich($payload);

    expect(sanitizeRich($once))->toBe($once);
})->with('owasp xss vectors');

it('returns an empty string for blank input', function () {
    expect(sanitizeRich(''))->toBe('')
        ->and(sanitizeRich("  \n"))->toBe('');
});

it('lets a policy allow an element the default always drops', function () {
    $policy = HtmlPolicy::richContent()->allowElement('iframe', ['src']);

    expect(sanitizeRich('<iframe src="https://www.youtube.com/embed/x" onload="alert(1)"></iframe>', $policy))
        ->toBe('<iframe src="https://www.youtube.com/embed/x"></iframe>');
});

it('builds one sanitiser per policy and reuses it', function () {
    $sanitizer = new SymfonyHtmlSanitizer;
    $narrow = HtmlPolicy::richContent()->withoutElements('img');

    expect($sanitizer->sanitize('<p><img src="/a.png">x</p>', HtmlPolicy::richContent()))->toBe('<p><img src="/a.png" />x</p>')
        ->and($sanitizer->sanitize('<p><img src="/a.png">x</p>', $narrow))->toBe('<p>x</p>')
        ->and($sanitizer->sanitize('<p><img src="/a.png">x</p>', HtmlPolicy::richContent()))->toBe('<p><img src="/a.png" />x</p>');
});

it('is the bound implementation of the contract, and an application may rebind it', function () {
    expect(app(SanitizesHtml::class))->toBeInstanceOf(SymfonyHtmlSanitizer::class);

    app()->singleton(SanitizesHtml::class, fn () => new class implements SanitizesHtml
    {
        public function sanitize(string $html, HtmlPolicy $policy): string
        {
            return 'custom';
        }
    });

    expect(sanitizeRich('<p>x</p>'))->toBe('custom');
});
