<?php

declare(strict_types=1);

use NyonCode\WireCore\Core\Plugin\PluginManager;

it('keeps hooks registered before the request scope began and drops the ones after', function () {
    $manager = new PluginManager;

    $manager->hook('probe.boot', fn (array $p): array => $p);
    $manager->beginRequestScope();
    $manager->hook('probe.request', fn (array $p): array => $p);
    $manager->hook('probe.boot', fn (array $p): array => [...$p, 'request' => true]);

    $manager->flushRequestHooks();

    expect($manager->hasHook('probe.boot'))->toBeTrue()
        ->and($manager->hasHook('probe.request'))->toBeFalse()
        ->and($manager->runHook('probe.boot', ['a' => 1]))->toBe(['a' => 1]);
});

it('flushes nothing when no request scope began', function () {
    $manager = new PluginManager;
    $manager->hook('probe.boot', fn (array $p): array => $p);

    $manager->flushRequestHooks();

    expect($manager->hasHook('probe.boot'))->toBeTrue();
});
