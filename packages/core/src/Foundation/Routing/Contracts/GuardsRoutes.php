<?php

declare(strict_types=1);

namespace NyonCode\WireCore\Foundation\Routing\Contracts;

use NyonCode\WireCore\Foundation\Routing\WireRoutes;

/**
 * A route group whose routes must never be served without the middleware it
 * names — the `auth` in front of a panel's create, edit and delete screens.
 *
 * Beside {@see ProvidesRoutes} rather than part of it, so a group written
 * before it existed keeps compiling and keeps behaving as it did. A group that
 * implements it carries the protection itself: {@see WireRoutes::wire()} puts
 * every middleware named here on every route the group registers, on both
 * paths — `Route::wire('key')` in a route file and an entry of
 * `wire-core.routes.groups` — whatever group the application placed it in.
 *
 * A middleware already on the route is not added twice, and one of the same
 * name with another parameter counts as already there: `auth:admin` around the
 * call satisfies `auth`, so a route is never asked to sign in under two guards.
 *
 * Dropping it is a decision written where it can be seen: `without_middleware`
 * naming it — on the call (`Route::wire('media', without_middleware: ['auth'])`),
 * on the config entry, on Laravel's own `Route::withoutMiddleware()` group
 * around the call, or for one route under `routes`.
 */
interface GuardsRoutes
{
    /**
     * What every route of the group must run behind — the authentication, not
     * the `web` stack it needs: the route file a group is placed from brings
     * that, and a group placed without it fails closed (no session, no user).
     *
     * @return list<string>
     */
    public function requiredMiddleware(): array;
}
