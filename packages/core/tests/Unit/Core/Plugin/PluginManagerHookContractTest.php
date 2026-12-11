<?php

declare(strict_types=1);

use Illuminate\Container\Container;
use Illuminate\Support\Facades\Log;
use NyonCode\WireCore\Core\Plugin\PluginManager;
use NyonCode\WireCore\Core\Plugin\Support\CallableName;
use NyonCode\WireCore\Core\Plugin\Support\HookContractGuard;
use NyonCode\WireCore\Exceptions\HookContractException;
use NyonCode\WireCore\Foundation\Contracts\WireException;

final class HcPayload
{
    /** @param  list<string>  $steps */
    public function __construct(public array $steps = []) {}
}

final class HcListener
{
    public function narrow(HcPayload $payload): string
    {
        return 'not a payload';
    }

    public static function stamp(HcPayload $payload): HcPayload
    {
        return $payload;
    }
}

final class HcInvokable
{
    public function __invoke(HcPayload $payload): int
    {
        return 42;
    }
}

function hcStrlen(string $value): int
{
    return strlen($value);
}

// --- A listener that returns the wrong thing ---

it('throws a contract exception naming the listener in strict mode', function () {
    config()->set('wire-core.hooks.strict', true);
    $manager = new PluginManager;
    $line = __LINE__ + 1;
    $manager->hook('orders.exporting', fn (HcPayload $payload): array => []);

    try {
        $manager->runTypedHook('orders.exporting', new HcPayload);
        $this->fail('A wrong return type must throw in strict mode.');
    } catch (HookContractException $e) {
        expect($e)->toBeInstanceOf(WireException::class)
            ->and($e)->toBeInstanceOf(UnexpectedValueException::class)
            ->and($e->hook)->toBe('orders.exporting')
            ->and($e->listener)->toBe('Closure@'.__FILE__.':'.$line)
            ->and($e->expected)->toBe(HcPayload::class)
            ->and($e->actual)->toBe('array')
            ->and($e->getMessage())->toContain("hook 'orders.exporting' returned array")
            ->and($e->getMessage())->toContain(HcPayload::class);
    }
});

it('names a method listener by its class and method', function () {
    config()->set('wire-core.hooks.strict', true);
    $manager = new PluginManager;
    $manager->hook('orders.exporting', [new HcListener, 'narrow']);

    expect(fn () => $manager->runTypedHook('orders.exporting', new HcPayload))
        ->toThrow(HookContractException::class, 'Listener HcListener::narrow of hook');
});

it('logs a warning and keeps the payload when not strict', function () {
    config()->set('wire-core.hooks.strict', false);
    Log::spy();

    $manager = new PluginManager;
    $payload = new HcPayload;
    $manager->hook('orders.exporting', fn (HcPayload $payload): string => 'oops');
    $manager->hook('orders.exporting', function (HcPayload $payload): HcPayload {
        $payload->steps[] = 'after';

        return $payload;
    }, priority: 10);

    expect($manager->runTypedHook('orders.exporting', $payload))->toBe($payload)
        ->and($payload->steps)->toBe(['after']);

    Log::shouldHaveReceived('warning')->once()->withArgs(
        fn (string $message, array $context): bool => str_contains($message, "hook 'orders.exporting' returned string")
            && $context['hook'] === 'orders.exporting'
            && str_starts_with($context['listener'], 'Closure@'.__FILE__)
            && $context['expected'] === HcPayload::class
            && $context['returned'] === 'string',
    );
});

it('accepts a listener that returns nothing, as the contract allows', function () {
    config()->set('wire-core.hooks.strict', true);
    Log::spy();

    $manager = new PluginManager;
    $payload = new HcPayload;
    $manager->hook('orders.exporting', function (HcPayload $payload): void {
        $payload->steps[] = 'void';
    });
    $manager->hook('orders.exporting', fn (HcPayload $payload) => null);

    expect($manager->runTypedHook('orders.exporting', $payload))->toBe($payload)
        ->and($payload->steps)->toBe(['void']);

    Log::shouldNotHaveReceived('warning');
});

it('follows app.debug when the strict switch is left null', function () {
    config()->set('wire-core.hooks.strict', null);
    $guard = new HookContractGuard;

    config()->set('app.debug', true);
    expect($guard->strict())->toBeTrue();

    config()->set('app.debug', false);
    expect($guard->strict())->toBeFalse();
});

it('lets the strict switch override app.debug either way', function () {
    $guard = new HookContractGuard;

    config()->set(['app.debug' => true, 'wire-core.hooks.strict' => false]);
    expect($guard->strict())->toBeFalse();

    config()->set(['app.debug' => false, 'wire-core.hooks.strict' => true]);
    expect($guard->strict())->toBeTrue();
});

it('neither throws nor fails outside a booted application', function () {
    $manager = new PluginManager;
    $payload = new HcPayload;
    $manager->hook('orders.exporting', fn (HcPayload $payload): string => 'oops');

    $booted = Container::getInstance();

    try {
        Container::setInstance(new Container);

        expect($manager->runTypedHook('orders.exporting', $payload))->toBe($payload);
    } finally {
        Container::setInstance($booted);
    }
});

// --- How a listener is named ---

it('names every kind of callable', function (callable $callable, string $expected) {
    expect(CallableName::of($callable))->toBe($expected);
})->with([
    'function name' => ['hcStrlen', 'hcStrlen'],
    'static method string' => ['HcListener::stamp', 'HcListener::stamp'],
    'class and method' => [[HcListener::class, 'stamp'], 'HcListener::stamp'],
    'object and method' => [[new HcListener, 'narrow'], 'HcListener::narrow'],
    'invokable object' => [new HcInvokable, 'HcInvokable::__invoke'],
    'first-class method' => [(new HcListener)->narrow(...), 'HcListener::narrow'],
    'first-class function' => [hcStrlen(...), 'hcStrlen'],
]);

it('names an anonymous closure by where it was written', function () {
    $line = __LINE__ + 1;
    $closure = fn () => null;

    expect(CallableName::of($closure))->toBe('Closure@'.__FILE__.':'.$line);
});

it('names a mis-hinted callback the same way in the debug line', function () {
    config()->set('app.debug', true);
    Log::spy();

    $manager = new PluginManager;
    $manager->hook('form.saving', [new HcListener, 'narrow']);
    $manager->runHook('form.saving', ['data' => []]);

    Log::shouldHaveReceived('debug')->once()->withArgs(
        fn (string $message): bool => str_contains($message, "Hook 'form.saving' callback HcListener::narrow skipped in runHook()")
            && str_contains($message, 'Use runTypedHook()'),
    );
});
