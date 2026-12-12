<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Blade;
use NyonCode\WireCore\Foundation\Html\HtmlPolicy;
use NyonCode\WireCore\Infolists\Components\HtmlEntry;

/*
 * The owner-facing switches on the core display surfaces: a policy of their
 * own, and the loudly named way out for content only trusted authors write.
 */

$payload = '<p>Hi <img src="/a.png" onerror="alert(1)"></p>';

it('sanitises HtmlEntry with the rich-content policy by default', function () use ($payload) {
    $entry = HtmlEntry::make('body')->record(['body' => $payload]);

    expect($entry->isHtmlSanitized())->toBeTrue()
        ->and($entry->getHtmlPolicy()->key())->toBe(HtmlPolicy::richContent()->key())
        ->and($entry->getRenderedHtml())->toBe('<p>Hi <img src="/a.png" /></p>');
});

it('takes a policy, or a closure over the default one', function () use ($payload) {
    $withPolicy = HtmlEntry::make('body')->record(['body' => $payload])
        ->sanitizeUsing(HtmlPolicy::richContent()->withoutElements('img'));
    $withClosure = HtmlEntry::make('body')->record(['body' => $payload])
        ->sanitizeUsing(fn (HtmlPolicy $policy): HtmlPolicy => $policy->withoutElements('img'));

    expect($withPolicy->getRenderedHtml())->toBe('<p>Hi </p>')
        ->and($withClosure->getRenderedHtml())->toBe('<p>Hi </p>')
        ->and($withClosure->sanitizeUsing(null)->getRenderedHtml())->toBe('<p>Hi <img src="/a.png" /></p>');
});

it('prints stored markup untouched only when told to, loudly', function () use ($payload) {
    $entry = HtmlEntry::make('body')->record(['body' => $payload])->dangerouslySkipSanitization();

    expect($entry->isHtmlSanitized())->toBeFalse()
        ->and($entry->getRenderedHtml())->toBe($payload)
        ->and($entry->sanitizeHtml($payload))->toBe($payload)
        ->and($entry->dangerouslySkipSanitization(false)->isHtmlSanitized())->toBeTrue();
});

it('sanitises <x-wire::rich-content> unless told otherwise', function () use ($payload) {
    $default = Blade::render('<x-wire::rich-content :html="$html" />', ['html' => $payload]);
    $policy = Blade::render('<x-wire::rich-content :html="$html" :policy="$policy" />', [
        'html' => $payload,
        'policy' => HtmlPolicy::richContent()->withoutElements('img'),
    ]);
    $trusted = Blade::render('<x-wire::rich-content :html="$html" dangerously-skip-sanitization />', ['html' => $payload]);

    expect($default)->toContain('<p>Hi <img src="/a.png" /></p>')->not->toContain('onerror')
        ->and($policy)->toContain('<p>Hi </p>')
        ->and($trusted)->toContain('onerror="alert(1)"');
});
