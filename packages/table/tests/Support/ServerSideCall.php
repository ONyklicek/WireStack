<?php

declare(strict_types=1);

namespace NyonCode\WireTable\Tests\Support;

use Closure;
use Livewire\Component;
use Livewire\Features\SupportTesting\Testable;

use function Livewire\on;

/**
 * Run a PHP-only (#[ServerOnly]) method inside a real Livewire round trip.
 *
 * A browser cannot reach such a method, and a test that means "the halt modal
 * executes through this" still needs the request around it: the state it
 * leaves has to be dehydrated for the next ->call() to see it. This sends a
 * sentinel call that the guard does not know and answers it here, in PHP —
 * exactly the position of the server code that calls the method for real.
 */
final class ServerSideCall
{
    /** Adds `->callServerSide($method, ...$arguments)` — or a closure given the component — to Livewire::test(). */
    public static function register(): void
    {
        if (Testable::hasMacro('callServerSide')) {
            return;
        }

        Testable::macro('callServerSide', function (string|Closure $method, mixed ...$arguments): Testable {
            /** @var Testable<Component> $this */
            return ServerSideCall::on($this, $method, ...$arguments);
        });
    }

    /**
     * @param  Testable<Component>  $testable
     * @return Testable<Component>
     */
    public static function on(Testable $testable, string|Closure $method, mixed ...$arguments): Testable
    {
        $off = on('call', function (Component $component, string $called, array $params, mixed $context, callable $returnEarly) use ($method, $arguments): void {
            if ($called === '__serverSideCall') {
                $returnEarly($method instanceof Closure ? $method($component) : $component->{$method}(...$arguments));
            }
        });

        try {
            return $testable->call('__serverSideCall');
        } finally {
            $off();
        }
    }
}
