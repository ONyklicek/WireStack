<?php

declare(strict_types=1);

namespace NyonCode\WireCore\Foundation\Routing;

use Illuminate\Contracts\Auth\Middleware\AuthenticatesRequests;
use Illuminate\Foundation\Http\Kernel;
use Illuminate\Routing\Router;
use NyonCode\WireCore\Exceptions\RouteRegistrationException;
use NyonCode\WireCore\Foundation\Routing\Contracts\GuardsRoutes;

/**
 * Middleware of the application's own that signs somebody in — an auto-login,
 * an SSO handshake, impersonation — put ahead of the guard a group requires
 * ({@see GuardsRoutes}).
 *
 * Laravel sorts every route's middleware by its priority list, and
 * `Authenticate` is in that list while a sign-in middleware of the
 * application's is not. So `Authenticate` is moved ahead of anything listed
 * before it — `SubstituteBindings`, part of `web` — and with it ahead of the
 * application's sign-in: the person it would have signed in is sent to log in
 * first. Naming that middleware in `wire-core.routes.authenticate_after` puts
 * it in the list just before the guard, after the session it writes to.
 *
 * Once at boot; adding a middleware already in the list changes nothing.
 */
final readonly class AuthenticateAfter
{
    public function __construct(private Router $router) {}

    /** @param  array<int, mixed>  $middleware  Class names or the router's aliases. */
    public function apply(Kernel $kernel, array $middleware): void
    {
        foreach ($middleware as $name) {
            $kernel->addToMiddlewarePriorityBefore(AuthenticatesRequests::class, $this->resolve($name));
        }
    }

    /** @return class-string */
    private function resolve(mixed $name): string
    {
        $aliases = $this->router->getMiddleware();
        $class = is_string($name) ? ($aliases[$name] ?? $name) : null;

        if (! is_string($class) || ! class_exists($class)) {
            throw RouteRegistrationException::unknownSignInMiddleware(is_string($name) ? $name : get_debug_type($name));
        }

        return $class;
    }
}
