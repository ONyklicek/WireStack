<?php

declare(strict_types=1);

namespace NyonCode\WireCore\Foundation\Routing;

use Illuminate\Auth\Middleware\Authenticate;
use Illuminate\Routing\MiddlewareNameResolver;
use Illuminate\Routing\Route;
use Illuminate\Routing\Router;
use NyonCode\WireCore\Foundation\Routing\Contracts\GuardsRoutes;

/**
 * What a route still lacks of the middleware its group requires
 * ({@see GuardsRoutes}), and so what {@see WireRoutes} has to put on it.
 *
 * One rule answers both questions it asks — is this already on the route, and
 * has the application dropped it on purpose. A middleware **matches** another
 * when both are the same string, or when the router resolves them — through its
 * aliases and its groups — to the same class (or a subclass) with the same
 * parameters. So an application's own middleware group containing `auth`
 * counts, and `can:orders` does not stand in for `can:invoices`.
 *
 * Authentication is the one place the parameter does not count: it names the
 * guard, and a route the application already signs in under `auth:admin` must
 * not be asked to sign in under the default guard as well — `auth` beside
 * `auth:admin` would lock out exactly the people the application let in.
 */
final readonly class RequiredMiddleware
{
    public function __construct(private Router $router) {}

    /**
     * The required middleware neither on the route already nor excluded from
     * it — by its own `withoutMiddleware()`, or by any group around it.
     *
     * @param  list<string>  $required
     * @return list<string>
     */
    public function missingFrom(Route $route, array $required): array
    {
        $present = $this->strings($route->middleware());
        $excluded = $this->strings($route->excludedMiddleware());

        return array_values(array_filter(
            $required,
            fn (string $middleware): bool => ! $this->matchesAny($middleware, $present) && ! $this->matchesAny($middleware, $excluded),
        ));
    }

    /** @param  list<string>  $candidates */
    private function matchesAny(string $required, array $candidates): bool
    {
        if (in_array($required, $candidates, true)) {
            return true;
        }

        $wanted = $this->resolve($required);

        foreach ($candidates as $candidate) {
            foreach ($this->resolve($candidate) as [$class, $parameters]) {
                foreach ($wanted as [$wantedClass, $wantedParameters]) {
                    if (is_a($class, $wantedClass, true)
                        && ($parameters === $wantedParameters || is_a($wantedClass, Authenticate::class, true))) {
                        return true;
                    }
                }
            }
        }

        return false;
    }

    /**
     * The classes the router runs for a middleware, each with its parameters —
     * those that exist; an alias nothing registered resolves to nothing.
     *
     * @return list<array{class-string, string}>
     */
    private function resolve(string $middleware): array
    {
        $resolved = [];

        foreach ((array) MiddlewareNameResolver::resolve($middleware, $this->router->getMiddleware(), $this->router->getMiddlewareGroups()) as $entry) {
            if (! is_string($entry)) {
                continue;
            }

            [$class, $parameters] = array_pad(explode(':', $entry, 2), 2, '');

            if (class_exists($class)) {
                $resolved[] = [$class, $parameters];
            }
        }

        return $resolved;
    }

    /**
     * @param  array<int|string, mixed>  $middleware
     * @return list<string>
     */
    private function strings(array $middleware): array
    {
        return array_values(array_filter($middleware, is_string(...)));
    }
}
