<?php

declare(strict_types=1);

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Container\Container;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\HtmlString;
use Illuminate\Validation\ValidationException;
use NyonCode\WireCore\Core\Plugin\PluginManager;
use NyonCode\WireCore\Core\Plugin\Support\ListenerInvoker;
use NyonCode\WireCore\Exceptions\HookListenerException;
use NyonCode\WireCore\Foundation\Contracts\WireException;
use NyonCode\WireCore\Foundation\Enums\Hook;
use NyonCode\WireCore\Foundation\Enums\HookErrorPolicy;
use Symfony\Component\HttpKernel\Exception\HttpException;

final class HePayload
{
    /** @param  list<string>  $steps */
    public function __construct(public array $steps = []) {}
}

final class HeBrokenBadge implements Htmlable
{
    public function toHtml(): string
    {
        throw new RuntimeException('the badge view is broken');
    }
}

/**
 * A view that is only the contract — not the framework's View, which is also
 * Htmlable and so never reaches the render() branch.
 */
final class HeContractView implements View
{
    public function render(): string
    {
        return '<i>contract view</i>';
    }

    public function name(): string
    {
        return 'he';
    }

    public function with($key, $value = null): static
    {
        return $this;
    }

    public function getData(): array
    {
        return [];
    }
}

/** Isolation is off while strict, so every test that wants it says so. */
function heIsolating(): PluginManager
{
    config()->set('wire-core.hooks.strict', false);

    return new PluginManager;
}

// --- The default: propagate ---

it('propagates a listener exception from every dispatcher by default', function () {
    config()->set('wire-core.hooks.strict', false);
    $manager = new PluginManager;
    $boom = fn () => throw new RuntimeException('boom');
    $manager->hook('orders.array', fn (array $payload) => $boom());
    $manager->hook('orders.typed', fn (HePayload $payload) => $boom());
    $manager->hook('orders.render', fn (array $scope) => $boom());

    expect($manager->errorPolicy('orders.array'))->toBe(HookErrorPolicy::Propagate)
        ->and(fn () => $manager->runHook('orders.array'))->toThrow(RuntimeException::class, 'boom')
        ->and(fn () => $manager->runTypedHook('orders.typed', new HePayload))->toThrow(RuntimeException::class, 'boom')
        ->and(fn () => $manager->runRenderHook('orders.render'))->toThrow(RuntimeException::class, 'boom');
});

it('propagates every shipped hook unless something declares otherwise', function () {
    $manager = new PluginManager;

    foreach (Hook::cases() as $hook) {
        expect($manager->errorPolicy($hook))->toBe(HookErrorPolicy::Propagate);
    }
});

// --- Isolate ---

it('steps over a failing array listener and carries on with the payload it had', function () {
    Exceptions::fake();
    $manager = heIsolating();
    $manager->isolate('orders.array');

    $manager->hook('orders.array', fn (array $payload): array => [...$payload, 'first' => true], priority: -10);
    $manager->hook('orders.array', function (array $payload): array {
        $payload['half'] = true; // a change made before the throw does not survive it

        throw new LogicException('listener broke');
    }, owner: 'crm');
    $manager->hook('orders.array', fn (array $payload): array => [...$payload, 'last' => true], priority: 10);

    expect($manager->errorPolicy('orders.array'))->toBe(HookErrorPolicy::Isolate)
        ->and($manager->runHook('orders.array', ['start' => true]))
        ->toBe(['start' => true, 'first' => true, 'last' => true]);

    Exceptions::assertReported(fn (HookListenerException $e): bool => $e->hook === 'orders.array'
        && $e->owner === 'crm'
        && str_starts_with($e->listener, 'Closure@'.__FILE__)
        && $e->getPrevious() instanceof LogicException
        && $e->getPrevious()->getMessage() === 'listener broke');
});

it('steps over a failing typed listener without calling it a contract breach', function () {
    Exceptions::fake();
    Log::spy();
    $manager = heIsolating();
    $manager->isolate(Hook::FormSaving);

    $payload = new HePayload;
    $manager->hook(Hook::FormSaving, fn (HePayload $payload) => throw new RuntimeException('nope'));
    $manager->hook(Hook::FormSaving, function (HePayload $payload): HePayload {
        $payload->steps[] = 'after';

        return $payload;
    }, priority: 10);

    expect($manager->runTypedHook(Hook::FormSaving, $payload))->toBe($payload)
        ->and($payload->steps)->toBe(['after']);

    Exceptions::assertReported(HookListenerException::class);
    Log::shouldNotHaveReceived('warning');
});

it('steps over a render callback that throws, or whose markup throws while rendering', function () {
    Exceptions::fake();
    $manager = heIsolating();
    $manager->isolate('admin.topbar.end');

    $manager->hook('admin.topbar.end', fn (): HtmlString => new HtmlString('<b>one</b>'), priority: -10);
    $manager->hook('admin.topbar.end', fn () => throw new RuntimeException('callback broke'));
    $manager->hook('admin.topbar.end', fn (): Htmlable => new HeBrokenBadge);
    $manager->hook('admin.topbar.end', fn (): View => new HeContractView, priority: 10);

    expect($manager->runRenderHook('admin.topbar.end'))->toBe('<b>one</b><i>contract view</i>');

    Exceptions::assertReportedCount(2);
    Exceptions::assertReported(fn (HookListenerException $e): bool => $e->getPrevious()?->getMessage() === 'the badge view is broken');
});

it('isolates the hooks wire-core.hooks.isolate lists, by name or by case', function () {
    config()->set('wire-core.hooks.isolate', ['admin.sidebar.end', Hook::NavigationBuilding, 42]);
    $manager = new PluginManager;

    expect($manager->errorPolicy('admin.sidebar.end'))->toBe(HookErrorPolicy::Isolate)
        ->and($manager->errorPolicy('navigation.building'))->toBe(HookErrorPolicy::Isolate)
        ->and($manager->errorPolicy('admin.topbar.end'))->toBe(HookErrorPolicy::Propagate);
});

it('rethrows the original exception, unreported, while strict', function () {
    Exceptions::fake();
    config()->set('wire-core.hooks.strict', true);
    $manager = new PluginManager;
    $manager->isolate('orders.array');
    $manager->hook('orders.array', fn (array $payload) => throw new LogicException('see me'));

    expect(fn () => $manager->runHook('orders.array'))->toThrow(LogicException::class, 'see me');

    Exceptions::assertNothingReported();
});

it('lets through an exception a listener throws to answer, under every policy', function (Throwable $answer) {
    Exceptions::fake();
    $manager = heIsolating();
    $manager->isolate('orders.array');
    $manager->hook('orders.array', fn (array $payload) => throw $answer);

    expect(fn () => $manager->runHook('orders.array'))->toThrow($answer::class);

    Exceptions::assertNothingReported();
})->with([
    'a refused validation' => fn () => ValidationException::withMessages(['total' => 'Too high.']),
    'a denied ability' => fn () => new AuthorizationException,
    'a missing sign-in' => fn () => new AuthenticationException,
    'an abort()' => fn () => new HttpException(403),
    'a response' => fn () => new HttpResponseException(new Response('stop')),
]);

it('rethrows rather than swallow where there is no handler to report to', function () {
    $manager = heIsolating();
    $manager->isolate('orders.array');
    $manager->hook('orders.array', fn (array $payload) => throw new LogicException('unreported'));
    $booted = Container::getInstance();

    try {
        Container::setInstance(new Container);

        expect(fn () => $manager->runHook('orders.array'))->toThrow(LogicException::class, 'unreported');
    } finally {
        Container::setInstance($booted);
    }
});

it('describes an isolated failure with the hook, the listener and the owner', function () {
    $original = new LogicException('it broke');
    $owned = HookListenerException::isolated('form.saving', 'App\Audit::stamp', 'audit', $original);
    $unowned = HookListenerException::isolated('form.saving', 'App\Audit::stamp', null, $original);

    expect($owned)->toBeInstanceOf(WireException::class)
        ->and($owned)->toBeInstanceOf(RuntimeException::class)
        ->and($owned->getPrevious())->toBe($original)
        ->and($owned->getMessage())->toContain("Listener App\\Audit::stamp (owner 'audit') of hook 'form.saving' threw LogicException: it broke")
        ->and($owned->context())->toBe(['hook' => 'form.saving', 'listener' => 'App\Audit::stamp', 'owner' => 'audit'])
        ->and($unowned->getMessage())->toStartWith("Listener App\\Audit::stamp of hook 'form.saving' threw");
});

// --- Slow listeners ---

it('logs a listener slower than the threshold, naming it', function () {
    config()->set('wire-core.hooks.slow_listener_ms', 0);
    Log::spy();
    $manager = new PluginManager;
    $manager->hook('orders.array', function (array $payload): array {
        usleep(2000);

        return $payload;
    }, owner: 'crm');

    $manager->runHook('orders.array');

    Log::shouldHaveReceived('warning')->once()->withArgs(
        fn (string $message, array $context): bool => str_contains($message, 'Slow hook listener Closure@'.__FILE__)
            && str_contains($message, "of hook 'orders.array' took")
            && $context['hook'] === 'orders.array'
            && $context['owner'] === 'crm'
            && $context['ms'] >= 1.0
            && $context['threshold_ms'] === 0.0,
    );
});

it('measures every dispatcher, an isolated failure included', function () {
    config()->set(['wire-core.hooks.slow_listener_ms' => '0', 'wire-core.hooks.strict' => false]);
    Exceptions::fake();
    Log::spy();
    $manager = new PluginManager;
    $manager->isolate('orders.typed');
    $manager->hook('orders.typed', fn (HePayload $payload) => throw new RuntimeException('slow and broken'));
    $manager->hook('orders.render', fn (): string => 'text');

    $manager->runTypedHook('orders.typed', new HePayload);
    $manager->runRenderHook('orders.render');

    Log::shouldHaveReceived('warning')->twice();
});

it('logs nothing under the threshold, or with measuring off', function (mixed $threshold) {
    config()->set('wire-core.hooks.slow_listener_ms', $threshold);
    Log::spy();
    $manager = new PluginManager;
    $manager->hook('orders.array', fn (array $payload): array => $payload);

    $manager->runHook('orders.array');

    Log::shouldNotHaveReceived('warning');
})->with([
    'off' => [null],
    'not a number' => ['soon'],
    'a generous threshold' => [60_000],
]);

it('measures nothing and logs nowhere outside a booted application', function () {
    $booted = Container::getInstance();

    try {
        Container::setInstance(new Container);

        $quiet = ListenerInvoker::fromConfig();
        $eager = new ListenerInvoker(0.0);

        expect($quiet->call('orders.array', fn (array $payload): array => $payload, null, ['a' => 1]))->toBe(['a' => 1])
            ->and($eager->call('orders.array', fn (array $payload): array => $payload, null, ['b' => 2]))->toBe(['b' => 2])
            ->and($eager->policyFor('orders.array'))->toBe(HookErrorPolicy::Propagate);
    } finally {
        Container::setInstance($booted);
    }
});
