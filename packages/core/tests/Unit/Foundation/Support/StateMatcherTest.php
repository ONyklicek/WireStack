<?php

declare(strict_types=1);

use NyonCode\WireCore\Foundation\Support\StateMatcher;

test('matches performs strict equality for scalar expectations', function () {
    expect(StateMatcher::matches('business', 'business'))->toBeTrue()
        ->and(StateMatcher::matches('business', 'individual'))->toBeFalse()
        ->and(StateMatcher::matches('1', 1))->toBeFalse();
});

test('matches performs an in-array check for array expectations', function () {
    expect(StateMatcher::matches('nonprofit', ['business', 'nonprofit']))->toBeTrue()
        ->and(StateMatcher::matches('individual', ['business', 'nonprofit']))->toBeFalse();
});

enum StateMatcherTestStatus: string
{
    case Active = 'active';
    case Archived = 'archived';
}

enum StateMatcherTestLevel: int
{
    case Low = 1;
    case High = 5;
}

enum StateMatcherTestPlain
{
    case One;
}

test('a state condition matches the string a select sends back for an integer expectation', function () {
    $condition = StateMatcher::condition('category', 5, whenMissing: false);

    expect($condition(fn () => 5))->toBeTrue()
        ->and($condition(fn () => '5'))->toBeTrue()
        ->and($condition(fn () => '6'))->toBeFalse()
        ->and($condition(fn () => '05'))->toBeFalse()
        ->and($condition(fn () => ''))->toBeFalse()
        ->and($condition(fn () => null))->toBeFalse();
});

test('a state condition matches a numeric string expectation against an integer state', function () {
    $condition = StateMatcher::condition('category', '5', whenMissing: false);

    expect($condition(fn () => 5))->toBeTrue()
        ->and($condition(fn () => '5'))->toBeTrue();
});

test('a state condition matches an enum expectation against its value or the case', function () {
    $condition = StateMatcher::condition('status', StateMatcherTestStatus::Active, whenMissing: false);
    $level = StateMatcher::condition('level', [StateMatcherTestLevel::High], whenMissing: false);
    $plain = StateMatcher::condition('plain', StateMatcherTestPlain::One, whenMissing: false);

    expect($condition(fn () => 'active'))->toBeTrue()
        ->and($condition(fn () => StateMatcherTestStatus::Active))->toBeTrue()
        ->and($condition(fn () => 'archived'))->toBeFalse()
        ->and($level(fn () => '5'))->toBeTrue()
        ->and($level(fn () => 5))->toBeTrue()
        ->and($level(fn () => 1))->toBeFalse()
        ->and($plain(fn () => 'One'))->toBeTrue()
        ->and($plain(fn () => StateMatcherTestPlain::One))->toBeTrue();
});

test('matchesState keeps booleans and floats strict but representation-aware', function () {
    expect(StateMatcher::matchesState(true, true))->toBeTrue()
        ->and(StateMatcher::matchesState(1, true))->toBeFalse()
        ->and(StateMatcher::matchesState('1.5', 1.5))->toBeTrue()
        ->and(StateMatcher::matchesState(0, false))->toBeFalse()
        ->and(StateMatcher::matches('1', 1))->toBeFalse();
});
