<?php

declare(strict_types=1);

use NyonCode\WireCore\Foundation\Icons\IconManager;
use NyonCode\WireCore\Foundation\Icons\IconSprite;
use NyonCode\WireCore\Foundation\View\Primitives;

/**
 * Canonical owner of record-invariant primitive markup
 * (render-engine-htmlable-first.md §3). Its whole reason to exist is that a caller
 * in a table row loop pays one render for the whole table, not one per row — so the
 * memoisation is the load-bearing behaviour and is pinned here.
 */
it('renders the canonical spinner as a ready-to-echo string', function () {
    $svg = app(Primitives::class)->spinner();

    expect($svg)->toContain('<svg')
        ->toContain('animate-spin')
        ->toContain('h-4 w-4 text-primary-500') // default class
        ->not->toContain('wire:target');        // record-invariant by default
});

it('carries a wire:target on the spinner only when asked', function () {
    $svg = app(Primitives::class)->spinner('w-5 h-5', 'submitAction');

    expect($svg)->toContain('wire:target="submitAction"')
        ->toContain('w-5 h-5');
});

it('memoises each distinct spinner once', function () {
    $primitives = app(Primitives::class);

    $a = $primitives->spinner();
    $b = $primitives->spinner();

    expect($b)->toBe($a);

    $cache = (fn () => $this->cache)->call($primitives);
    expect($cache)->toHaveCount(1);

    // A different parameter set is a distinct entry.
    $primitives->spinner('w-5 h-5', 'submitAction');
    $cache = (fn () => $this->cache)->call($primitives);
    expect($cache)->toHaveCount(2);
});

it('renders the success check by delegating to the icon owner', function () {
    $svg = app(Primitives::class)->successCheck();

    // check-circle icon, in the success role by default — the same markup
    // IconManager produces, so it is themeable and memoised there.
    expect($svg)
        ->toContain('<svg')
        ->toContain('text-emerald-700 dark:text-emerald-400')
        ->toBe(app(IconManager::class)->render('check-circle', 'h-4 w-4', 'text-emerald-700 dark:text-emerald-400'));
});

it('is bound as a singleton so its memo spans the whole request', function () {
    expect(app(Primitives::class))->toBe(app(Primitives::class));
});

it('draws the spinner from the sprite inside a sprite scope', function () {
    config()->set('wire-core.icons.sprite', true);
    $primitives = app(Primitives::class);
    $inline = $primitives->spinner();

    $html = app(IconSprite::class)->scope(fn () => '<span>'.$primitives->spinner().'</span><span>'.$primitives->spinner().'</span>');

    // The root <svg> keeps every attribute the view gave it, the body is a reference,
    // and the scope carries the body once as a symbol.
    expect($html)
        ->toContain('class="animate-spin h-4 w-4 text-primary-500"')
        ->toContain('viewBox="0 0 24 24"')
        ->and(substr_count($html, '<use href="#wi-'))->toBe(2)
        ->and(substr_count($html, '<circle'))->toBe(1)
        ->and(substr_count($html, '<symbol'))->toBe(1)
        // Outside a scope it is the inline spinner it always was.
        ->and($primitives->spinner())->toBe($inline);
});

it('keeps the spinner inline when sprites are off', function () {
    config()->set('wire-core.icons.sprite', false);
    $primitives = app(Primitives::class);

    expect(app(IconSprite::class)->scope(fn () => $primitives->spinner()))->toBe($primitives->spinner());
});
