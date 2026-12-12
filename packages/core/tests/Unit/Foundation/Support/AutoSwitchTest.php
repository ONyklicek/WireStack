<?php

declare(strict_types=1);

use NyonCode\WireCore\Foundation\Support\AutoSwitch;

/*
 * The `true` / `false` / `'auto'` switches, read the way the environment writes
 * them. `env()` turns only the words `true` and `false` into booleans, so a `1`
 * used to arrive as the string "1", was not `'auto'`, and meant off.
 */

it('reads a switch as a boolean, auto, or nothing it understands', function (mixed $value, bool|string|null $read) {
    config()->set('wire-test.switch', $value);

    expect(AutoSwitch::read('wire-test.switch'))->toBe($read);
})->with([
    'true' => [true, true],
    'false' => [false, false],
    'env 1' => ['1', true],
    'env 0' => ['0', false],
    'env on' => ['on', true],
    'env off' => ['off', false],
    'int 1' => [1, true],
    'int 0' => [0, false],
    'auto' => ['auto', 'auto'],
    'AUTO, spaced' => [' AUTO ', 'auto'],
    'nonsense' => ['sometimes', null],
    'a list' => [['x'], null],
]);

it('defaults a switch that is not set at all to auto', function () {
    expect(AutoSwitch::read('wire-test.never-set'))->toBe('auto');
});

it('asks detection only for auto, and turns anything unreadable off', function () {
    $asked = 0;
    $detect = function () use (&$asked): bool {
        $asked++;

        return true;
    };

    config()->set('wire-test.switch', 'auto');
    expect(AutoSwitch::on('wire-test.switch', $detect))->toBeTrue();

    config()->set('wire-test.switch', '1');
    expect(AutoSwitch::on('wire-test.switch', $detect))->toBeTrue();

    config()->set('wire-test.switch', 'sometimes');
    expect(AutoSwitch::on('wire-test.switch', $detect))->toBeFalse()
        ->and($asked)->toBe(1);
});
