<?php

declare(strict_types=1);

use NyonCode\WireCore\Foundation\View\Markup;

/**
 * The indentation of a view compiled once and spliced per row is paid for on every
 * row — in bytes and in whitespace text nodes the morph walks. Squeezing takes out
 * exactly that and nothing a browser draws.
 */
dataset('squeezed markup', [
    'whitespace between tags' => [
        "<div>\n    <span>a</span>\n\n    <span>b</span>\n</div>",
        '<div><span>a</span><span>b</span></div>',
    ],
    'attributes over several lines' => [
        "<input\n       type=\"text\"\n       x-model=\"value\"\n>",
        '<input type="text" x-model="value">',
    ],
    'a value written over several lines' => [
        "<div x-data=\"cell({\n        value: 1,\n        saveOnBlur: true,\n     })\"></div>",
        '<div x-data="cell({ value: 1, saveOnBlur: true, })"></div>',
    ],
    'a self-closing tag' => [
        "<use\n  href=\"#wi-1\"\n/>",
        '<use href="#wi-1"/>',
    ],
    'a value in single quotes' => [
        "<div\n  x-data='{\n  a: \"x\" }'></div>",
        "<div x-data='{ a: \"x\" }'></div>",
    ],
]);

it('takes out the layout of the source', function (string $source, string $squeezed) {
    expect(Markup::squeeze($source))->toBe($squeezed);
})->with('squeezed markup');

dataset('kept markup', [
    'text with something in it' => ['<span>  Kč  </span>'],
    'spaces inside a value' => ['<div class="a  b" title="x   y"></div>'],
    'a value on one line holding a closing bracket' => ['<p x-show="a > b" @click="x = c < d"></p>'],
    'a tag on one line' => ['<td class="px-6"    data-select-cell x-on:click="go()">x</td>'],
]);

it('leaves alone what is drawn or read', function (string $markup) {
    expect(Markup::squeeze($markup))->toBe($markup);
})->with('kept markup');

it('keeps a slot sentinel byte for byte', function () {
    $slot = "\x01\x01__WCVAL__\x01\x01";

    expect(Markup::squeeze("<span\n  data-v=\"{$slot}\"\n></span>"))->toBe("<span data-v=\"{$slot}\"></span>");
});
