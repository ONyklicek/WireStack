<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Blade;
use NyonCode\WireCore\Foundation\View\ExtraAttributes;
use NyonCode\WireForms\Components\TextInput;

it('renders each attribute as a leading-spaced pair', function () {
    $html = ExtraAttributes::for(TextInput::make('a')->extraAttributes([
        'data-probe' => 'yes',
        'aria-label' => 'Serial number',
    ]))->toHtml();

    expect($html)->toBe(' data-probe="yes" aria-label="Serial number"');
});

it('renders nothing at all when there are none', function () {
    // Not an empty attribute, not a stray space in the tag — nothing.
    expect(ExtraAttributes::for(TextInput::make('a'))->toHtml())->toBe('');
});

it('escapes the value so it cannot end the attribute', function () {
    $html = ExtraAttributes::for(TextInput::make('a')->extraAttributes([
        'title' => '"><script>alert(1)</script>',
    ]))->toHtml();

    expect($html)->not->toContain('<script>')
        ->and($html)->toContain('&quot;&gt;');
});

it('drops a name that is not a plain attribute', function () {
    // Values are escaped, so the only way out of the tag would be through the
    // name — which nothing here generates, but an application might pass one.
    $html = ExtraAttributes::for(TextInput::make('a')->extraAttributes([
        'onclick=x foo' => 'y',
        '><script' => 'y',
        'data-kept' => 'yes',
    ]))->toHtml();

    expect($html)->toBe(' data-kept="yes"');
});

it('keeps the names the framework and its ecosystem actually use', function () {
    $html = ExtraAttributes::for(TextInput::make('a')->extraAttributes([
        'data-testid' => 'a',
        'aria-describedby' => 'b',
        'wire:key' => 'c',
        'x-on:click' => 'd',
        ':class' => 'e',
    ]))->toHtml();

    expect($html)->toContain('data-testid="a"')
        ->and($html)->toContain('aria-describedby="b"')
        ->and($html)->toContain('wire:key="c"')
        ->and($html)->toContain('x-on:click="d"')
        ->and($html)->toContain(':class="e"');
});

it('takes an object with no such getter without complaining', function () {
    // The schema Callout is a layout element and renders the same partial as the
    // forms Alert, which is a component. One of the two has no attributes.
    expect(ExtraAttributes::for(new stdClass)->toHtml())->toBe('')
        ->and(ExtraAttributes::for(null)->toHtml())->toBe('');
});

it('merges the tag’s own classes and the author’s into one class, the tag’s first', function () {
    $html = ExtraAttributes::for(TextInput::make('a')->extraAttributes([
        'class' => 'mine',
        'data-probe' => 'yes',
    ]))->withClass(['base', 'on' => true, 'off' => false, ''])->toHtml();

    expect($html)->toBe(' class="base on mine" data-probe="yes"')
        ->and(substr_count($html, 'class='))->toBe(1);
});

it('takes the author’s class in @class form too', function () {
    $html = ExtraAttributes::fromArray(['class' => ['a', 'b' => true, 'c' => false]])->toHtml();

    expect($html)->toBe(' class="a b"');
});

it('writes no class at all when neither side has one', function () {
    expect(ExtraAttributes::fromArray(['id' => 'x'])->withClass('')->toHtml())->toBe(' id="x"');
});

it('hands the author’s class to a caller that merges it itself', function () {
    $attributes = ExtraAttributes::fromArray(['class' => 'mine', 'id' => 'x']);

    expect($attributes->classes())->toBe('mine')
        ->and($attributes->withoutClass()->toHtml())->toBe(' id="x"')
        ->and(ExtraAttributes::fromArray(['id' => 'x'])->classes())->toBe('');
});

it('writes true bare and leaves false and null out', function () {
    $html = ExtraAttributes::fromArray([
        'download' => true,
        'hidden' => false,
        'title' => null,
        'data-n' => 0,
    ])->toHtml();

    expect($html)->toBe(' download data-n="0"');
});

it('writes an array value as JSON, escaped', function () {
    expect(ExtraAttributes::fromArray(['data-ids' => [1, 2]])->toHtml())
        ->toBe(' data-ids="[1,2]"');
});

it('keeps Alpine’s @ shorthand', function () {
    expect(ExtraAttributes::fromArray(['@click' => 'go()', 'x-on:keydown.enter' => 'go()'])->toHtml())
        ->toBe(' @click="go()" x-on:keydown.enter="go()"');
});

it('reads the input attributes through forInput() and render() through the directive', function () {
    $field = TextInput::make('a')
        ->extraInputAttributes(['class' => 'in'])
        ->extraAttributes(['class' => 'out']);

    expect(ExtraAttributes::forInput($field)->withClass('own')->toHtml())->toBe(' class="own in"')
        ->and(ExtraAttributes::render($field, ['wrap']))->toBe(' class="wrap out"')
        ->and(ExtraAttributes::forInput(new stdClass)->toHtml())->toBe('');
});

it('compiles @wireExtraAttributes with and without the tag’s own classes', function () {
    $field = TextInput::make('a')->extraAttributes(['class' => 'out', 'data-x' => 'y']);

    expect(Blade::render('<div @wireExtraAttributes($field, [\'wrap\'])></div>', ['field' => $field]))
        // Each attribute brings its own leading space, so the tag reads `<div  class`.
        ->toBe('<div  class="wrap out" data-x="y"></div>')
        ->and(Blade::render('<div @wireExtraAttributes($field)></div>', ['field' => $field]))
        ->toBe('<div  class="out" data-x="y"></div>');
});
