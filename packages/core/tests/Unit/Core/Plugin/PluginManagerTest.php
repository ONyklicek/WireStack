<?php

declare(strict_types=1);

use Illuminate\Container\Container;
use Illuminate\Contracts\Container\BindingResolutionException;
use NyonCode\WireCore\Core\Plugin\Contracts\HasConfiguration;
use NyonCode\WireCore\Core\Plugin\Contracts\HasDependencies;
use NyonCode\WireCore\Core\Plugin\Contracts\IdentifiesHookTarget;
use NyonCode\WireCore\Core\Plugin\Contracts\Plugin;
use NyonCode\WireCore\Core\Plugin\Hooks\TableConfiguringPayload;
use NyonCode\WireCore\Core\Plugin\HookTarget;
use NyonCode\WireCore\Core\Plugin\PluginManager;
use NyonCode\WireCore\Core\Query\Contracts\QueryPipe;
use NyonCode\WireCore\Exceptions\PluginRegistrationException;
use NyonCode\WireCore\Foundation\Enums\Hook;

/** A host that shows a registered entry, the way a resource page does. */
class PmInvoicesPage implements IdentifiesHookTarget
{
    public function hookKey(): ?string
    {
        return 'invoices';
    }
}

class PmTasksPage implements IdentifiesHookTarget
{
    public function hookKey(): ?string
    {
        return 'tasks';
    }
}

// --- Plugin Registration ---

it('registers a plugin', function () {
    $manager = new PluginManager;
    $plugin = createTestPlugin('test-plugin');

    $manager->register($plugin);

    expect($manager->has('test-plugin'))->toBeTrue()
        ->and($manager->get('test-plugin'))->toBe($plugin);
});

it('prevents duplicate plugin registration', function () {
    $manager = new PluginManager;
    $manager->register(createTestPlugin('duplicate'));

    $manager->register(createTestPlugin('duplicate'));
})->throws(RuntimeException::class, "Plugin 'duplicate' is already registered.");

it('refuses a plugin that arrives after the manager booted', function () {
    // The failure this replaces was silent and looked like success: register()
    // accepted the plugin, has() answered true, and the two passes that read the
    // list — boot(), and the provider spreading a domain module's declarations —
    // had both already run. So the assertion that matters is not only that it
    // throws: it is that nothing was kept.
    $manager = new PluginManager;
    $manager->boot();

    expect(fn () => $manager->register(createTestPlugin('late')))
        ->toThrow(PluginRegistrationException::class)
        ->and($manager->has('late'))->toBeFalse()
        ->and($manager->all())->toBe([]);
});

it('names the phase to register in when it refuses a late plugin', function () {
    // The message is the whole remedy — a package author reading it has to learn
    // where the call belongs, not just that this one was wrong.
    $manager = new PluginManager;
    $manager->boot();

    expect(fn () => $manager->register(createTestPlugin('late')))
        ->toThrow(PluginRegistrationException::class, 'register phase');
});

it('still registers a plugin while the manager has not booted', function () {
    // The other half of the guard: it must not make registration conditional on
    // anything but the boot flag, or every ordinary registration would depend on
    // whatever ran first.
    $manager = new PluginManager;
    $manager->register(createTestPlugin('early'));
    $manager->boot();

    expect($manager->has('early'))->toBeTrue();
});

it('returns null for unregistered plugin', function () {
    $manager = new PluginManager;

    expect($manager->has('missing'))->toBeFalse()
        ->and($manager->get('missing'))->toBeNull();
});

it('returns all registered plugins', function () {
    $manager = new PluginManager;
    $manager->register(createTestPlugin('a'));
    $manager->register(createTestPlugin('b'));

    expect($manager->all())->toHaveCount(2)
        ->and(array_keys($manager->all()))->toBe(['a', 'b']);
});

// --- Lifecycle ---

it('calls register on plugin during registration', function () {
    $manager = new PluginManager;
    $registered = false;

    $plugin = createTestPlugin('lifecycle', register: function () use (&$registered) {
        $registered = true;
    });

    $manager->register($plugin);

    expect($registered)->toBeTrue();
});

it('calls boot on all plugins', function () {
    $manager = new PluginManager;
    $booted = [];

    $manager->register(createTestPlugin('a', boot: function () use (&$booted) {
        $booted[] = 'a';
    }));
    $manager->register(createTestPlugin('b', boot: function () use (&$booted) {
        $booted[] = 'b';
    }));

    $manager->boot();

    expect($booted)->toBe(['a', 'b']);
});

it('boots only once', function () {
    $manager = new PluginManager;
    $count = 0;

    $manager->register(createTestPlugin('once', boot: function () use (&$count) {
        $count++;
    }));

    $manager->boot();
    $manager->boot();

    expect($count)->toBe(1);
});

// --- Query Pipe Extension ---

it('registers and retrieves query pipes', function () {
    $manager = new PluginManager;
    $pipe = Mockery::mock(QueryPipe::class);

    $manager->addQueryPipe('audit', $pipe);

    expect($manager->getQueryPipes())->toHaveCount(1)
        ->and($manager->getQueryPipes()['audit'])->toBe($pipe);
});

// --- Column/Filter Type Extension ---

it('registers custom column types', function () {
    $manager = new PluginManager;
    $manager->addColumnType('chart', 'App\\Columns\\ChartColumn');

    expect($manager->getColumnTypes())->toBe(['chart' => 'App\\Columns\\ChartColumn']);
});

it('registers custom filter types', function () {
    $manager = new PluginManager;
    $manager->addFilterType('ai', 'App\\Filters\\AiFilter');

    expect($manager->getFilterTypes())->toBe(['ai' => 'App\\Filters\\AiFilter']);
});

// --- Action Type Extension ---

it('registers custom action types', function () {
    $manager = new PluginManager;
    $manager->addActionType('workflow', 'App\\Actions\\WorkflowAction');

    expect($manager->getActionTypes())->toBe(['workflow' => 'App\\Actions\\WorkflowAction']);
});

// --- Hook System ---

it('runs hooks in order', function () {
    $manager = new PluginManager;
    $order = [];

    $manager->hook('table.querying', function (array $payload) use (&$order) {
        $order[] = 'first';

        return $payload;
    });

    $manager->hook('table.querying', function (array $payload) use (&$order) {
        $order[] = 'second';

        return $payload;
    });

    $manager->runHook('table.querying');

    expect($order)->toBe(['first', 'second']);
});

it('runs hooks by ascending priority', function () {
    $manager = new PluginManager;
    $order = [];

    $manager->hook('table.querying', function (array $payload) use (&$order) {
        $order[] = 'audit';

        return $payload;
    }, priority: 100);

    $manager->hook('table.querying', function (array $payload) use (&$order) {
        $order[] = 'scope';

        return $payload;
    }, priority: -100);

    $manager->hook('table.querying', function (array $payload) use (&$order) {
        $order[] = 'default';

        return $payload;
    });

    $manager->runHook('table.querying');

    expect($order)->toBe(['scope', 'default', 'audit']);
});

it('passes and modifies payload through hooks', function () {
    $manager = new PluginManager;

    $manager->hook('table.querying', function (array $payload) {
        $payload['modified'] = true;

        return $payload;
    });

    $result = $manager->runHook('table.querying', ['modified' => false]);

    expect($result['modified'])->toBeTrue();
});

it('returns unmodified payload when hook returns non-array', function () {
    $manager = new PluginManager;

    $manager->hook('table.querying', function (array $payload) {
        // Returns nothing (void)
    });

    $result = $manager->runHook('table.querying', ['key' => 'value']);

    expect($result)->toBe(['key' => 'value']);
});

it('reports hook existence', function () {
    $manager = new PluginManager;

    expect($manager->hasHook('table.querying'))->toBeFalse();

    $manager->hook('table.querying', fn () => null);

    expect($manager->hasHook('table.querying'))->toBeTrue();
});

it('handles hooks with no registered callbacks', function () {
    $manager = new PluginManager;

    $result = $manager->runHook('nonexistent', ['data' => true]);

    expect($result)->toBe(['data' => true]);
});

it('runs typed hooks with object payloads', function () {
    $manager = new PluginManager;
    $payload = (object) ['steps' => []];

    $manager->hook('typed.example', function (object $payload): object {
        $payload->steps[] = 'audit';

        return $payload;
    }, priority: 100);

    $manager->hook('typed.example', function (object $payload): object {
        $payload->steps[] = 'scope';

        return $payload;
    }, priority: -100);

    $result = $manager->runTypedHook('typed.example', $payload);

    expect($result)->toBe($payload)
        ->and($result->steps)->toBe(['scope', 'audit']);
});

it('allows typed hooks to replace the payload object', function () {
    $manager = new PluginManager;
    $payload = (object) ['value' => 'original'];
    $replacement = (object) ['value' => 'replacement'];

    $manager->hook('typed.example', fn (object $payload): object => $replacement);

    expect($manager->runTypedHook('typed.example', $payload))->toBe($replacement);
});

it('keeps typed payload unchanged when callback returns a non-object', function () {
    // Outside strict mode; strict mode throws instead — see PluginManagerHookContractTest.
    config()->set('wire-core.hooks.strict', false);
    $manager = new PluginManager;
    $payload = (object) ['value' => 'original'];

    $manager->hook('typed.example', fn (object $payload): string => 'ignored');

    expect($manager->runTypedHook('typed.example', $payload))->toBe($payload);
});

it('routes an untyped callback to exactly one dispatcher', function () {
    // Every runtime lifecycle point dispatches BOTH ways — TableQueryService,
    // SaveHandler and InteractsWithActions each call runHook() and then
    // runTypedHook() for the same hook name. That is correct only because a
    // callback belongs to one of them: `array` goes left, anything else goes
    // right. An UNTYPED callback matched neither test, so it belonged to both
    // and ran twice per lifecycle point — doubling whatever it books.
    $manager = new PluginManager;
    $runs = [];

    $manager->hook('form.saving', function ($payload) use (&$runs) {
        $runs[] = get_debug_type($payload);
    });

    $manager->runHook('form.saving', ['data' => []]);
    $manager->runTypedHook('form.saving', (object) ['data' => []]);

    expect($runs)->toBe(['array']);
});

it('routes a callback that takes no payload to exactly one dispatcher', function () {
    // Same rule with nothing to type-hint. `fn () => $count++` is the shape an
    // audit or counter hook takes when it does not need the payload, and it is
    // the one where running twice is silent.
    $manager = new PluginManager;
    $count = 0;

    $manager->hook('form.saved', function () use (&$count) {
        $count++;
    });

    $manager->runHook('form.saved');
    $manager->runTypedHook('form.saved', (object) []);

    expect($count)->toBe(1);
});

it('sends an unhinted callback the array payload, not the DTO', function () {
    // Which side the ambiguous case falls to is the BC decision, not a detail:
    // a callback written without a hint was written when the array payload was
    // the only one, so handing it a DTO would break exactly the plugins 2.x
    // promises to keep — and `$payload['data']` on a DTO is a fatal, not a
    // warning.
    $manager = new PluginManager;
    $received = null;

    $manager->hook('form.saving', function ($payload) use (&$received) {
        $received = $payload;

        return $payload;
    });

    $manager->runTypedHook('form.saving', (object) ['data' => ['from' => 'dto']]);
    expect($received)->toBeNull();

    $manager->runHook('form.saving', ['data' => ['from' => 'array']]);
    expect($received)->toBe(['data' => ['from' => 'array']]);
});

it('still splits typed callbacks between the two dispatchers', function () {
    // The half that already worked, kept honest by the fix: an `array` callback
    // belongs to runHook, anything else to runTypedHook, and neither crosses.
    $manager = new PluginManager;
    $seen = [];

    $manager->hook('form.saving', function (array $payload) use (&$seen) {
        $seen[] = 'array';

        return $payload;
    });

    $manager->hook('form.saving', function (object $payload) use (&$seen) {
        $seen[] = 'object';

        return $payload;
    });

    $manager->runHook('form.saving', ['data' => []]);
    expect($seen)->toBe(['array']);

    $manager->runTypedHook('form.saving', (object) ['data' => []]);
    expect($seen)->toBe(['array', 'object']);
});

it('warns about a mis-hinted callback without needing a booted app', function () {
    // The warning exists to tell a developer they hinted the wrong dispatcher —
    // the exact mistake the routing rules above are about. Its guard reads
    // `function_exists('config')`, which is true whenever the framework is
    // autoloaded, booted or not; outside a booted app the next line then
    // resolves `config` out of an empty container and throws. So the diagnostic
    // for a hint mistake crashed instead of reporting it, in precisely the
    // standalone context the manager is meant to survive.
    $manager = new PluginManager;
    $manager->hook('form.saving', fn (object $payload) => $payload);

    $booted = Container::getInstance();

    try {
        Container::setInstance(new Container);

        expect(fn () => $manager->runHook('form.saving', ['data' => []]))
            ->not->toThrow(BindingResolutionException::class);
    } finally {
        Container::setInstance($booted);
    }
});

// --- Scoped Hooks ---

it('runs a scoped callback only where the target says it belongs', function () {
    // The reason scoping exists: without it, a callback written for one
    // installed module runs for every table in the application, and the author
    // writes the same guard by hand once per module.
    $manager = new PluginManager;
    $ran = [];

    $manager->hook('table.configuring', function (array $payload) use (&$ran): array {
        $ran[] = 'invoices';

        return $payload;
    }, for: 'invoices');

    $manager->hook('table.configuring', function (array $payload) use (&$ran): array {
        $ran[] = 'everywhere';

        return $payload;
    });

    $manager->runHook('table.configuring', [], HookTarget::for('table', new PmInvoicesPage));
    $manager->runHook('table.configuring', [], HookTarget::for('table', new PmTasksPage));

    expect($ran)->toBe(['invoices', 'everywhere', 'everywhere']);
});

it('skips a scoped callback when the dispatch carries no target', function () {
    // The safe direction. Running a callback written for one module against a
    // component it has never seen is a mutation nobody would go looking for.
    $manager = new PluginManager;
    $ran = false;

    $manager->hook('table.configuring', function (array $payload) use (&$ran): array {
        $ran = true;

        return $payload;
    }, for: 'invoices');

    $manager->runHook('table.configuring', []);

    expect($ran)->toBeFalse();
});

it('scopes a typed callback from the payload itself', function () {
    // A typed payload carries its own origin, so the dispatch site passes
    // nothing extra.
    $manager = new PluginManager;
    $seen = [];

    $manager->hook('table.configuring', function (TableConfiguringPayload $payload) use (&$seen) {
        $seen[] = $payload->target?->key;

        return $payload;
    }, for: 'invoices');

    $manager->runTypedHook('table.configuring', new TableConfiguringPayload(
        table: new stdClass,
        columns: [],
        filters: [],
        target: HookTarget::for('table', new PmInvoicesPage),
    ));

    $manager->runTypedHook('table.configuring', new TableConfiguringPayload(
        table: new stdClass,
        columns: [],
        filters: [],
        target: HookTarget::for('table', new PmTasksPage),
    ));

    expect($seen)->toBe(['invoices']);
});

it('leaves an unscoped callback alone when a payload has no target at all', function () {
    // Every 2.x plugin is this callback, and every payload built before the
    // target existed is this payload.
    $manager = new PluginManager;
    $ran = false;

    $manager->hook('form.saving', function (object $payload) use (&$ran) {
        $ran = true;

        return $payload;
    });

    $manager->runTypedHook('form.saving', new stdClass);

    expect($ran)->toBeTrue();
});

it('accepts a Hook case anywhere a hook name is taken', function () {
    $manager = new PluginManager;

    $manager->hook(Hook::TableConfiguring, fn (array $payload): array => ['ran' => true]);

    expect($manager->hasHook(Hook::TableConfiguring))->toBeTrue()
        ->and($manager->hasHook('table.configuring'))->toBeTrue()
        ->and($manager->runHook(Hook::TableConfiguring, []))->toBe(['ran' => true])
        ->and($manager->runHook('table.configuring', []))->toBe(['ran' => true]);
});

it('resolves an enum and its string to one list, not two', function () {
    // Registering with the case and dispatching with the string has to reach the
    // same callbacks, or the enum would be a second namespace instead of a name.
    $manager = new PluginManager;
    $calls = 0;

    $manager->hook(Hook::FormConfiguring, function (object $payload) use (&$calls) {
        $calls++;

        return $payload;
    });

    $manager->runTypedHook('form.configuring', new stdClass);
    $manager->runTypedHook(Hook::FormConfiguring, new stdClass);

    expect($calls)->toBe(2);
});

// --- Dependencies ---

it('prevents registering a plugin when a dependency is missing', function () {
    $manager = new PluginManager;

    $manager->register(createDependentPlugin('needs-core', ['core']));
})->throws(RuntimeException::class, "Plugin 'needs-core' requires 'core' which is not registered.");

it('registers a plugin when dependencies are already registered', function () {
    $manager = new PluginManager;

    $manager->register(createTestPlugin('core'));
    $manager->register(createDependentPlugin('needs-core', ['core']));

    expect($manager->has('needs-core'))->toBeTrue();
});

// --- Configuration ---

it('merges plugin default config with user config', function () {
    config()->set('wire-core.plugins.config.export', [
        'format' => 'xlsx',
    ]);

    $manager = new PluginManager;
    $manager->register(createConfigurablePlugin('export', [
        'format' => 'csv',
        'chunk_size' => 500,
    ]));

    expect($manager->getPluginConfig('export'))->toBe([
        'format' => 'xlsx',
        'chunk_size' => 500,
    ]);
});

it('returns empty config for plugins without configuration', function () {
    $manager = new PluginManager;
    $manager->register(createTestPlugin('plain'));

    expect($manager->getPluginConfig('plain'))->toBe([]);
});

// --- Helpers ---

function createTestPlugin(
    string $id,
    ?Closure $register = null,
    ?Closure $boot = null,
): Plugin {
    return new class($id, $register, $boot) implements Plugin
    {
        public function __construct(
            private readonly string $id,
            private readonly ?Closure $registerFn = null,
            private readonly ?Closure $bootFn = null,
        ) {}

        public function getId(): string
        {
            return $this->id;
        }

        public function register(PluginManager $manager): void
        {
            if ($this->registerFn) {
                ($this->registerFn)($manager);
            }
        }

        public function boot(PluginManager $manager): void
        {
            if ($this->bootFn) {
                ($this->bootFn)($manager);
            }
        }
    };
}

/**
 * @param  array<int, string>  $dependencies
 */
function createDependentPlugin(string $id, array $dependencies): Plugin
{
    return new class($id, $dependencies) implements HasDependencies, Plugin
    {
        /**
         * @param  array<int, string>  $dependencies
         */
        public function __construct(
            private readonly string $id,
            private readonly array $dependencies,
        ) {}

        public function getId(): string
        {
            return $this->id;
        }

        /**
         * @return array<int, string>
         */
        public function dependencies(): array
        {
            return $this->dependencies;
        }

        public function register(PluginManager $manager): void
        {
            //
        }

        public function boot(PluginManager $manager): void
        {
            //
        }
    };
}

/**
 * @param  array<string, mixed>  $defaults
 */
function createConfigurablePlugin(string $id, array $defaults): Plugin
{
    return new class($id, $defaults) implements HasConfiguration, Plugin
    {
        /**
         * @param  array<string, mixed>  $defaults
         */
        public function __construct(
            private readonly string $id,
            private readonly array $defaults,
        ) {}

        public function getId(): string
        {
            return $this->id;
        }

        /**
         * @return array<string, mixed>
         */
        public function defaultConfig(): array
        {
            return $this->defaults;
        }

        public function register(PluginManager $manager): void
        {
            //
        }

        public function boot(PluginManager $manager): void
        {
            //
        }
    };
}
