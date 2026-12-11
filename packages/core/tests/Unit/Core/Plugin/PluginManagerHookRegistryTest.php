<?php

declare(strict_types=1);

use NyonCode\WireCore\Core\Plugin\Contracts\Plugin;
use NyonCode\WireCore\Core\Plugin\HookRegistration;
use NyonCode\WireCore\Core\Plugin\PluginManager;
use NyonCode\WireCore\Foundation\Enums\Hook;

// --- Owner ---

it('records an explicit owner on the registration', function () {
    $registration = (new PluginManager)->hook('probe', fn (array $p): array => $p, priority: 5, for: 'invoices', owner: 'billing');

    expect($registration)->toBeInstanceOf(HookRegistration::class)
        ->and($registration->hook)->toBe('probe')
        ->and($registration->owner)->toBe('billing')
        ->and($registration->priority)->toBe(5)
        ->and($registration->for)->toBe('invoices');
});

it('owns a hook by the plugin whose register() or boot() registers it', function () {
    $manager = new PluginManager;

    $manager->register(hrPlugin(
        'crm',
        register: fn (PluginManager $m) => $m->hook('probe', fn (array $p): array => $p),
        boot: fn (PluginManager $m) => $m->hook('probe', fn (array $p): array => $p, owner: 'explicit'),
    ));
    $manager->register(hrPlugin(
        'audit',
        boot: fn (PluginManager $m) => $m->hook('probe', fn (array $p): array => $p),
    ));
    $manager->boot();
    $manager->hook('probe', fn (array $p): array => $p);

    expect(array_column($manager->listeners('probe'), 'owner'))->toBe(['crm', 'explicit', 'audit', null]);
});

it('stops owning hooks for a plugin whose register() threw', function () {
    $manager = new PluginManager;

    expect(fn () => $manager->register(hrPlugin('broken', register: function () {
        throw new RuntimeException('boom');
    })))->toThrow(RuntimeException::class, 'boom');

    expect($manager->hook('probe', fn (array $p): array => $p)->owner)->toBeNull();
});

it('restores the outer owner when one plugin registers another', function () {
    $manager = new PluginManager;

    $manager->register(hrPlugin('outer', register: function (PluginManager $m) {
        $m->register(hrPlugin('inner', register: fn (PluginManager $m) => $m->hook('probe', fn (array $p): array => $p)));
        $m->hook('probe', fn (array $p): array => $p);
    }));

    expect(array_column($manager->listeners('probe'), 'owner'))->toBe(['inner', 'outer']);
});

// --- Listing ---

it('lists the listeners of a hook in the order a dispatch runs them', function () {
    $manager = new PluginManager;
    $line = __LINE__ + 1;
    $manager->hook(Hook::FormSaving, fn (array $p): array => $p, priority: 100, owner: 'audit');
    $manager->hook('form.saving', [new PmListenerProbe, 'handle'], priority: -100, for: 'invoices');
    $manager->beginRequestScope();
    $manager->hook('form.saving', fn (array $p): array => $p);

    expect($manager->listeners('form.saving'))->toBe([
        ['priority' => -100, 'for' => 'invoices', 'owner' => null, 'requestScoped' => false, 'expectsArray' => false, 'description' => 'PmListenerProbe::handle'],
        ['priority' => 0, 'for' => null, 'owner' => null, 'requestScoped' => true, 'expectsArray' => true, 'description' => 'Closure@'.__FILE__.':'.($line + 3)],
        ['priority' => 100, 'for' => null, 'owner' => 'audit', 'requestScoped' => false, 'expectsArray' => true, 'description' => 'Closure@'.__FILE__.':'.$line],
    ]);
});

it('lists nothing for a hook nobody listens to', function () {
    expect((new PluginManager)->listeners(Hook::TableQueried))->toBe([]);
});

it('names every hook something listens to, sorted', function () {
    $manager = new PluginManager;
    $manager->hook('table.querying', fn (array $p): array => $p);
    $manager->hook(Hook::FormSaving, fn (array $p): array => $p);
    $manager->hook('form.saving', fn (array $p): array => $p);

    expect($manager->hookNames())->toBe(['form.saving', 'table.querying']);
});

// --- Removing ---

it('removes one listener through its registration, once', function () {
    $manager = new PluginManager;
    $keep = $manager->hook('probe', fn (array $p): array => [...$p, 'keep' => true]);
    $drop = $manager->hook('probe', fn (array $p): array => [...$p, 'drop' => true]);

    expect($drop->remove())->toBeTrue()
        ->and($drop->remove())->toBeFalse()
        ->and($manager->runHook('probe', []))->toBe(['keep' => true]);

    expect($keep->remove())->toBeTrue()
        ->and($manager->hasHook('probe'))->toBeFalse()
        ->and($manager->hookNames())->toBe([]);
});

it('removes only the registration it was given when one callable is registered twice', function () {
    $manager = new PluginManager;
    $count = 0;
    $callback = function (array $p) use (&$count): array {
        $count++;

        return $p;
    };

    $manager->hook('probe', $callback);
    $manager->hook('probe', $callback)->remove();
    $manager->runHook('probe', []);

    expect($count)->toBe(1);
});

it('forgets every hook of an owner, across hook names', function () {
    $manager = new PluginManager;
    $manager->register(hrPlugin('crm', register: function (PluginManager $m) {
        $m->hook('form.saving', fn (array $p): array => $p);
        $m->hook('table.querying', fn (array $p): array => $p);
    }));
    $manager->hook('form.saving', fn (array $p): array => $p, owner: 'audit');
    $manager->beginRequestScope();
    $manager->hook('form.saving', fn (array $p): array => $p, owner: 'crm');

    expect($manager->forgetHooksOf('crm'))->toBe(3)
        ->and($manager->forgetHooksOf('crm'))->toBe(0)
        ->and($manager->hookNames())->toBe(['form.saving'])
        ->and(array_column($manager->listeners('form.saving'), 'owner'))->toBe(['audit']);
});

it('removes a request-scoped hook before the request ends, and finds nothing after the flush', function () {
    $manager = new PluginManager;
    $manager->beginRequestScope();
    $early = $manager->hook('probe', fn (array $p): array => $p);
    $late = $manager->hook('probe', fn (array $p): array => $p);

    expect($early->remove())->toBeTrue();

    $manager->flushRequestHooks();

    expect($late->remove())->toBeFalse()
        ->and($manager->hasHook('probe'))->toBeFalse();
});

it('keeps a boot hook removed for the rest of a long-lived worker', function () {
    $manager = new PluginManager;
    $registration = $manager->hook('probe', fn (array $p): array => [...$p, 'ran' => true]);
    $manager->beginRequestScope();

    $registration->remove();
    $manager->flushRequestHooks();

    expect($manager->runHook('probe', []))->toBe([]);
});

it('lets a dispatch already running finish with the list it started with', function () {
    $manager = new PluginManager;
    $order = [];
    $second = null;

    $manager->hook('probe', function (array $p) use (&$order, &$second): array {
        $order[] = 'first';
        $second->remove();

        return $p;
    });
    $second = $manager->hook('probe', function (array $p) use (&$order): array {
        $order[] = 'second';

        return $p;
    });

    $manager->runHook('probe', []);
    $manager->runHook('probe', []);

    expect($order)->toBe(['first', 'second', 'first']);
});

final class PmListenerProbe
{
    public function handle(object $payload): object
    {
        return $payload;
    }
}

function hrPlugin(string $id, ?Closure $register = null, ?Closure $boot = null): Plugin
{
    return new class($id, $register, $boot) implements Plugin
    {
        public function __construct(
            private readonly string $id,
            private readonly ?Closure $registerFn,
            private readonly ?Closure $bootFn,
        ) {}

        public function getId(): string
        {
            return $this->id;
        }

        public function register(PluginManager $manager): void
        {
            if ($this->registerFn !== null) {
                ($this->registerFn)($manager);
            }
        }

        public function boot(PluginManager $manager): void
        {
            if ($this->bootFn !== null) {
                ($this->bootFn)($manager);
            }
        }
    };
}
