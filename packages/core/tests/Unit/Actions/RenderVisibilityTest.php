<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Model;
use NyonCode\WireCore\Actions\Support\RenderVisibility;

it('remembers nothing outside a scope', function () {
    $owner = new stdClass;
    $calls = 0;
    $ask = function () use (&$calls) {
        $calls++;

        return true;
    };

    RenderVisibility::remember($owner, 'hidden', null, $ask);
    RenderVisibility::remember($owner, 'hidden', null, $ask);

    expect($calls)->toBe(2);
});

it('answers once per owner, question and record inside a scope, and forgets at its end', function () {
    $owner = new stdClass;
    $one = new class extends Model {};
    $two = new class extends Model {};
    $calls = 0;
    $ask = function () use (&$calls) {
        $calls++;

        return $calls % 2 === 1;
    };

    $answers = RenderVisibility::scope(fn () => [
        RenderVisibility::remember($owner, 'hidden', $one, $ask),
        RenderVisibility::remember($owner, 'hidden', $one, $ask),
        RenderVisibility::remember($owner, 'hidden', $two, $ask),
        RenderVisibility::remember($owner, 'execute', $one, $ask),
        // A context that is neither a record nor null is never remembered.
        RenderVisibility::remember($owner, 'hidden', 'key-1', $ask),
        RenderVisibility::remember($owner, 'hidden', 'key-1', $ask),
    ]);

    expect($answers)->toBe([true, true, false, true, false, true])
        ->and($calls)->toBe(5);

    RenderVisibility::remember($owner, 'hidden', $one, $ask);
    expect($calls)->toBe(6);
});

it('gives a nested scope its own answers and restores the outer ones', function () {
    $owner = new stdClass;
    $calls = 0;
    $ask = function () use (&$calls) {
        $calls++;

        return true;
    };

    RenderVisibility::scope(function () use ($owner, $ask) {
        RenderVisibility::remember($owner, 'hidden', null, $ask);
        RenderVisibility::scope(fn () => RenderVisibility::remember($owner, 'hidden', null, $ask));
        RenderVisibility::remember($owner, 'hidden', null, $ask);
    });

    expect($calls)->toBe(2);
});
