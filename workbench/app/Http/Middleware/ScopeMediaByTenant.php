<?php

declare(strict_types=1);

namespace Workbench\App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * The media library kept per tenant, for verify-media-no-tenant.
 *
 * The workbench shares one library (`wire-module-media.tenancy` false), because
 * its library lives in the admin zone, outside every tenant. This turns the
 * scope back on for one group of routes, which is the state an application
 * reaches when it migrates the tenant column and leaves the library where it
 * was: no tenant is current, so the library, the picker and the media field
 * say so instead of drawing an empty library.
 */
class ScopeMediaByTenant
{
    public function handle(Request $request, Closure $next): Response
    {
        config()->set('wire-module-media.tenancy', true);

        return $next($request);
    }
}
