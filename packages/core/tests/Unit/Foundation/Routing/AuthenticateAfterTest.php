<?php

declare(strict_types=1);

use Illuminate\Auth\GenericUser;
use Illuminate\Auth\Middleware\Authenticate;
use Illuminate\Contracts\Auth\Middleware\AuthenticatesRequests;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Http\Request;
use Illuminate\Routing\RouteCollection;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Support\Facades\Route;
use NyonCode\WireCore\Exceptions\RouteRegistrationException;
use NyonCode\WireCore\Foundation\Routing\AuthenticateAfter;
use NyonCode\WireCore\Foundation\Routing\Contracts\GuardsRoutes;
use NyonCode\WireCore\Foundation\Routing\Contracts\ProvidesRoutes;
use NyonCode\WireCore\Foundation\Routing\RouteGroups;
use NyonCode\WireCore\WireCoreServiceProvider;

/*
 * An application's own sign-in middleware — auto-login, SSO, impersonation —
 * and the `auth` a guarded group carries. Laravel sorts Authenticate ahead of
 * it, so the person it signs in is sent to log in; `authenticate_after` puts
 * it just before the guard instead.
 */

/** Signs everybody in, as an auto-login would. */
final class AaSignIn
{
    public function handle(Request $request, Closure $next): mixed
    {
        auth()->setUser(new GenericUser(['id' => 7]));

        return $next($request);
    }
}

final class AaGuardedRoutes implements GuardsRoutes, ProvidesRoutes
{
    public static function key(): string
    {
        return 'aa-guarded';
    }

    public function defaults(): array
    {
        return [];
    }

    public function requiredMiddleware(): array
    {
        return ['auth'];
    }

    public function fixesNames(): bool
    {
        return false;
    }

    public function register(array $options): array
    {
        return ['index' => Route::get('aa-orders', fn () => 'signed in as '.auth()->id())->name('aa.index')];
    }
}

beforeEach(function () {
    Route::setRoutes(new RouteCollection);
    RouteGroups::instance()->register(AaGuardedRoutes::class);
    Route::middleware(['web', AaSignIn::class])->group(fn () => Route::wire('aa-guarded'));
    Route::getRoutes()->refreshNameLookups();
});

/** @return list<string> */
function aaRuns(): array
{
    return app('router')->gatherRouteMiddleware(Route::getRoutes()->getByName('aa.index'));
}

it('sends the person a sign-in middleware would sign in to log in, without the option', function () {
    // Authenticate is in Laravel's priority list and the sign-in is not, so it
    // is sorted ahead of everything the `web` group lists — the sign-in too.
    $runs = aaRuns();

    expect(array_search(Authenticate::class, $runs, true))->toBeLessThan(array_search(AaSignIn::class, $runs, true));

    $this->getJson('/aa-orders')->assertUnauthorized();
});

it('lets the sign-in run first when the application names it', function () {
    config()->set('wire-core.routes.authenticate_after', [AaSignIn::class]);
    (fn () => $this->bootRouting())->call(app()->getProvider(WireCoreServiceProvider::class));

    $runs = aaRuns();

    expect(array_search(AaSignIn::class, $runs, true))->toBe(array_search(Authenticate::class, $runs, true) - 1)
        // After the session it writes to.
        ->and(array_search(AaSignIn::class, $runs, true))->toBeGreaterThan(array_search(StartSession::class, $runs, true));

    $this->getJson('/aa-orders')->assertOk()->assertSee('signed in as 7');
});

it('takes the alias the router knows the middleware by', function () {
    Route::aliasMiddleware('aa.sign-in', AaSignIn::class);

    app(AuthenticateAfter::class)->apply(app(Kernel::class), ['aa.sign-in']);

    $priority = app('router')->middlewarePriority;

    expect(array_search(AaSignIn::class, $priority, true))->toBe(array_search(AuthenticatesRequests::class, $priority, true) - 1);
});

it('changes nothing the second time', function () {
    app(AuthenticateAfter::class)->apply(app(Kernel::class), [AaSignIn::class]);
    app(AuthenticateAfter::class)->apply(app(Kernel::class), [AaSignIn::class]);

    expect(array_count_values(app('router')->middlewarePriority)[AaSignIn::class])->toBe(1);
});

it('refuses a name that is neither a class nor an alias', function () {
    app(AuthenticateAfter::class)->apply(app(Kernel::class), ['aa-nobody-registered-this']);
})->throws(RouteRegistrationException::class, 'names [aa-nobody-registered-this]');

it('refuses something that is not a name at all', function () {
    app(AuthenticateAfter::class)->apply(app(Kernel::class), [42]);
})->throws(RouteRegistrationException::class, 'names [int]');
