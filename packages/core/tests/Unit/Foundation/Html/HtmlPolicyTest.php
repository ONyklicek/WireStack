<?php

declare(strict_types=1);

use NyonCode\WireCore\Foundation\Html\HtmlPolicy;

/*
 * The policy is a value: every change returns a copy, and what it allows can be
 * asked of it directly — which is how the TipTap JSON walk checks a URL without
 * going through HTML at all.
 */

it('returns a changed copy and leaves the original alone', function () {
    $original = HtmlPolicy::richContent();
    $narrow = $original->withoutElements('img');

    expect($original->allowsElement('img'))->toBeTrue()
        ->and($narrow->allowsElement('img'))->toBeFalse()
        ->and($narrow->key())->not->toBe($original->key());
});

it('adds an element, merging attributes into one it already allows', function () {
    $policy = HtmlPolicy::richContent()
        ->allowElement('IFRAME', ['SRC'])
        ->allowElement('p', ['data-x', 'style']);

    expect($policy->getElements()['iframe'])->toBe(['src'])
        ->and($policy->getElements()['p'])->toBe(['style', 'data-x']);
});

it('takes attributes off one element, and ignores an element it does not allow', function () {
    $policy = HtmlPolicy::richContent()->withoutAttributes('a', 'target', 'title');

    expect($policy->getElements()['a'])->toBe(['href', 'rel', 'class'])
        ->and($policy->withoutAttributes('iframe', 'src'))->toBe($policy);
});

it('checks inline styles declaration by declaration', function () {
    $policy = HtmlPolicy::richContent()->allowStyles(['Color' => '/^#[0-9a-f]{6}$/i'])->withoutStyles('width');

    expect($policy->allowsStyle('text-align', 'center'))->toBeTrue()
        ->and($policy->allowsStyle(' TEXT-ALIGN ', ' center '))->toBeTrue()
        ->and($policy->allowsStyle('text-align', 'center; position: fixed'))->toBeFalse()
        ->and($policy->allowsStyle('color', '#AABBCC'))->toBeTrue()
        ->and($policy->allowsStyle('width', '10px'))->toBeFalse()
        ->and($policy->allowsStyle('position', 'fixed'))->toBeFalse()
        ->and(array_keys($policy->getStyles()))->toBe(['text-align', 'min-width', 'color']);
});

it('checks class tokens exactly or by prefix', function () {
    $policy = HtmlPolicy::richContent()->allowClasses('prose', 'badge-*');

    expect($policy->allowsClass('wire-mention'))->toBeTrue()
        ->and($policy->allowsClass('language-php'))->toBeTrue()
        ->and($policy->allowsClass('language-'))->toBeTrue()
        ->and($policy->allowsClass('language-a"b'))->toBeFalse()
        ->and($policy->allowsClass('prose'))->toBeTrue()
        ->and($policy->allowsClass('badge-red'))->toBeTrue()
        ->and($policy->allowsClass('fixed'))->toBeFalse()
        ->and($policy->filterClasses('fixed  underline inset-0 prose'))->toBe('underline prose')
        ->and($policy->filterClasses('fixed inset-0'))->toBeNull()
        ->and($policy->getClasses())->toContain('prose', 'badge-*');
});

it('keeps a link url only with an allowed scheme, read the way a browser reads it', function (string $url, ?string $expected) {
    expect(HtmlPolicy::richContent()->sanitizeLinkUrl($url))->toBe($expected);
})->with([
    'https' => ['https://example.cz/a?b=1', 'https://example.cz/a?b=1'],
    'mailto' => ['mailto:a@b.cz', 'mailto:a@b.cz'],
    'tel' => ['tel:+420123', 'tel:+420123'],
    'relative path' => ['/clanky/12', '/clanky/12'],
    'fragment' => ['#top', '#top'],
    'protocol relative' => ['//cdn.example/x', '//cdn.example/x'],
    'javascript' => ['javascript:alert(1)', null],
    'javascript, upper case' => ['JAVASCRIPT:alert(1)', null],
    'javascript, leading control chars' => ["\x01\x20javascript:alert(1)", null],
    'javascript, split by a tab' => ["java\tscript:alert(1)", null],
    'javascript, split by a newline' => ["java\nscript:alert(1)", null],
    'vbscript' => ['vbscript:x', null],
    'data' => ['data:text/html,x', null],
    'blank' => ['   ', null],
]);

it('keeps a media url only with a media scheme', function () {
    $policy = HtmlPolicy::richContent();

    expect($policy->sanitizeMediaUrl('https://cdn.example/a.png'))->toBe('https://cdn.example/a.png')
        ->and($policy->sanitizeMediaUrl('/storage/a.png'))->toBe('/storage/a.png')
        ->and($policy->sanitizeMediaUrl('mailto:a@b.cz'))->toBeNull()
        ->and($policy->sanitizeMediaUrl('data:image/png;base64,xx'))->toBeNull()
        ->and($policy->mediaSchemes(['https', 'DATA'])->sanitizeMediaUrl('data:image/png;base64,xx'))->toBe('data:image/png;base64,xx')
        ->and($policy->mediaSchemes(['https', 'DATA'])->getMediaSchemes())->toBe(['https', 'data']);
});

it('can refuse relative urls, and protocol-relative ones without http', function () {
    $policy = HtmlPolicy::richContent()->allowRelativeUrls(false);

    expect($policy->allowsRelativeUrls())->toBeFalse()
        ->and($policy->sanitizeLinkUrl('/clanky/1'))->toBeNull()
        ->and($policy->sanitizeLinkUrl('https://a.cz'))->toBe('https://a.cz')
        ->and(HtmlPolicy::richContent()->linkSchemes(['mailto'])->sanitizeLinkUrl('//evil.example'))->toBeNull()
        ->and(HtmlPolicy::richContent()->linkSchemes(['MAILTO'])->getLinkSchemes())->toBe(['mailto']);
});
