<?php

declare(strict_types=1);

use NyonCode\WireCore\Foundation\Support\StateSeal;

beforeEach(fn () => config()->set('app.key', 'base64:'.base64_encode(str_repeat('k', 32))));

it('verifies an untouched payload and refuses a rewritten one', function () {
    $seal = StateSeal::sign(['name' => 'edit', 'key' => 1], 'scope');

    expect(StateSeal::verify($seal, ['name' => 'edit', 'key' => 1], 'scope'))->toBeTrue()
        ->and(StateSeal::verify($seal, ['name' => 'edit', 'key' => 2], 'scope'))->toBeFalse()
        ->and(StateSeal::verify(null, ['name' => 'edit', 'key' => 1], 'scope'))->toBeFalse();
});

it('binds a seal to its scope', function () {
    $seal = StateSeal::sign(['a' => 1], 'one');

    expect(StateSeal::verify($seal, ['a' => 1], 'two'))->toBeFalse();
});

it('survives the JSON round trip turning a whole float into an int', function () {
    $seal = StateSeal::sign(['ratio' => 2.0, 'nested' => ['n' => 3.0]], 'scope');

    expect(StateSeal::verify($seal, ['ratio' => 2, 'nested' => ['n' => 3]], 'scope'))->toBeTrue()
        ->and(StateSeal::verify($seal, ['ratio' => 2.5, 'nested' => ['n' => 3]], 'scope'))->toBeFalse();
});
