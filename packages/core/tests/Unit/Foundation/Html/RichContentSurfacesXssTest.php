<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Blade;
use NyonCode\WireCore\Infolists\Components\HtmlEntry;

/*
 * The two core surfaces that print stored rich content — the Blade component
 * and the infolist entry — fed what an attacker stores: a column a browser
 * wrote to, or one written before any editor sanitised on save. Neither may
 * print anything that runs.
 */

dataset('stored xss', [
    'img onerror' => ['<p>Hi <img src=x onerror=alert(1)></p>'],
    'javascript link' => ['<p><a href="javascript:alert(1)">click</a></p>'],
    'script element' => ['<p>a</p><script>alert(1)</script>'],
    'iframe srcdoc' => ['<iframe srcdoc="<script>alert(1)</script>"></iframe>'],
    'data: link' => ['<a href="data:text/html;base64,PHNjcmlwdD5hbGVydCgxKTwvc2NyaXB0Pg==">x</a>'],
    'style element' => ['<style>body{display:none}</style><p>x</p>'],
    'svg onload' => ['<svg onload=alert(1)></svg>'],
]);

function expectInertRichContent(string $html): void
{
    expect(strtolower($html))
        ->not->toContain('<script')
        ->not->toContain('onerror')
        ->not->toContain('onload')
        ->not->toContain('javascript:')
        ->not->toContain('data:text')
        ->not->toContain('<iframe')
        ->not->toContain('srcdoc')
        ->not->toContain('<style')
        ->not->toContain('<svg');
}

it('prints nothing executable through <x-wire::rich-content>', function (string $payload) {
    expectInertRichContent(Blade::render('<x-wire::rich-content :html="$html" />', ['html' => $payload]));
})->with('stored xss');

it('prints nothing executable through HtmlEntry', function (string $payload) {
    expectInertRichContent(HtmlEntry::make('body')->record(['body' => $payload])->getRenderedHtml());
})->with('stored xss');
