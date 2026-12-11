<?php

declare(strict_types=1);

use Illuminate\Auth\GenericUser;
use Illuminate\Auth\Middleware\Authenticate;
use Illuminate\Routing\Route as RouteDefinition;
use Illuminate\Routing\RouteCollection;
use Illuminate\Support\Facades\Route;
use NyonCode\WireCore\Exceptions\RouteRegistrationException;
use NyonCode\WireCore\Foundation\Routing\Contracts\GuardsRoutes;
use NyonCode\WireCore\Foundation\Routing\Contracts\ProvidesRoutes;
use NyonCode\WireCore\Foundation\Routing\RouteGroups;
use NyonCode\WireCore\Foundation\Routing\WireRoutes;

/*
 * Every package's routes are a group, placed from either side (ADR 0041): by
 * `Route::wire('key')` inside any group the application's route file builds,
 * or by an entry of `wire-core.routes.groups` the framework's route file reads.
 * Both go through WireRoutes, so a group means the same whichever placed it.
 */

/** A group of two routes, which records the options it was handed. */
final class WrShopRoutes implements ProvidesRoutes
{
    /** @var array<int, array<string, mixed>> */
    public static array $calls = [];

    public static function key(): string
    {
        return 'shop';
    }

    public function defaults(): array
    {
        return ['middleware' => ['web', 'auth']];
    }

    public function fixesNames(): bool
    {
        return false;
    }

    public function register(array $options): array
    {
        self::$calls[] = $options;
        $zone = isset($options['zone']) ? $options['zone'].'.' : '';

        return [
            'index' => Route::get('products', fn () => 'list')->name($zone.'shop.index'),
            'show' => Route::get('products/{product}', fn () => 'one')->name($zone.'shop.show'),
        ];
    }
}

/** A group whose names are linked to from a mail. */
final class WrMailedRoutes implements ProvidesRoutes
{
    public static function key(): string
    {
        return 'mailed';
    }

    public function defaults(): array
    {
        return [];
    }

    public function fixesNames(): bool
    {
        return true;
    }

    public function register(array $options): array
    {
        return ['confirm' => Route::get('confirm', fn () => 'ok')->name('mailed.confirm')];
    }
}

/** A group that carries its own guard, whoever places it and wherever. */
final class WrGuardedRoutes implements GuardsRoutes, ProvidesRoutes
{
    /** @var list<string> */
    public static array $required = ['auth'];

    public static function key(): string
    {
        return 'guarded';
    }

    public function defaults(): array
    {
        return ['prefix' => 'back-office', 'middleware' => ['web', ...$this->requiredMiddleware()]];
    }

    public function requiredMiddleware(): array
    {
        return self::$required;
    }

    public function fixesNames(): bool
    {
        return false;
    }

    public function register(array $options): array
    {
        return [
            'index' => Route::get('orders', fn () => 'list')->name('guarded.index'),
            'show' => Route::get('orders/{order}', fn () => 'one')->name('guarded.show'),
        ];
    }
}

beforeEach(function () {
    Route::setRoutes(new RouteCollection);
    WrShopRoutes::$calls = [];
    WrGuardedRoutes::$required = ['auth'];
    RouteGroups::instance()->register(WrShopRoutes::class, WrMailedRoutes::class, WrGuardedRoutes::class);
});

function wrConfigured(array $groups, array $defaults = []): void
{
    config()->set('wire-core.routes', ['defaults' => $defaults, 'groups' => $groups]);

    app(WireRoutes::class)->registerConfigured();
    Route::getRoutes()->refreshNameLookups();
}

it('places a group inside whatever group the route file builds, and hands its routes back keyed', function () {
    $routes = [];

    Route::middleware(['web', 'can:shop'])->prefix('eshop')->group(function () use (&$routes): void {
        $routes = Route::wire('shop', zone: 'b2b');
        $routes['show']->middleware('throttle:10,1');
    });

    expect(array_keys($routes))->toBe(['index', 'show'])
        ->and($routes['index'])->toBeInstanceOf(RouteDefinition::class)
        ->and($routes['index']->uri())->toBe('eshop/products')
        ->and($routes['index']->getName())->toBe('b2b.shop.index')
        ->and($routes['show']->middleware())->toBe(['web', 'can:shop', 'throttle:10,1'])
        // Named arguments are the group's options.
        ->and(WrShopRoutes::$calls[0])->toBe(['zone' => 'b2b']);
});

it('registers nothing from config until an entry asks', function () {
    wrConfigured([]);

    expect(Route::getRoutes()->count())->toBe(0);
});

it('takes every Laravel group attribute from a config entry', function () {
    wrConfigured(['shop' => [
        'prefix' => 'eshop',
        'domain' => 'shop.example.test',
        'middleware' => ['web', 'auth', 'verified'],
        'without_middleware' => ['verified'],
        'as' => 'front.',
        'where' => ['product' => '[0-9]+'],
        'scope_bindings' => true,
        'can' => 'shop.browse',
    ]]);

    $show = Route::getRoutes()->getByName('front.shop.show');

    expect($show->uri())->toBe('eshop/products/{product}')
        ->and($show->getDomain())->toBe('shop.example.test')
        ->and($show->middleware())->toBe(['web', 'auth', 'verified', 'can:shop.browse'])
        ->and($show->excludedMiddleware())->toBe(['verified'])
        ->and($show->wheres)->toBe(['product' => '[0-9]+'])
        ->and($show->enforcesScopedBindings())->toBeTrue();
});

it('starts an entry from the group s own defaults, under the shared ones, under the entry', function () {
    wrConfigured(['shop' => []]);
    expect(Route::getRoutes()->getByName('shop.index')->middleware())->toBe(['web', 'auth']);

    Route::setRoutes(new RouteCollection);
    wrConfigured(['shop' => []], defaults: ['middleware' => ['web', 'auth', 'verified']]);
    expect(Route::getRoutes()->getByName('shop.index')->middleware())->toBe(['web', 'auth', 'verified']);

    Route::setRoutes(new RouteCollection);
    wrConfigured(['shop' => ['middleware' => ['web']]], defaults: ['middleware' => ['web', 'auth', 'verified']]);
    expect(Route::getRoutes()->getByName('shop.index')->middleware())->toBe(['web']);
});

it('changes single routes by the key the group hands them back under', function () {
    wrConfigured(['shop' => ['routes' => [
        'show' => ['middleware' => ['throttle:10,1'], 'can' => 'shop.view', 'without_middleware' => ['auth'], 'where' => ['product' => '[a-z]+']],
        'nothing-by-this-key' => ['middleware' => ['x']],
    ]]]);

    $show = Route::getRoutes()->getByName('shop.show');

    expect($show->middleware())->toBe(['web', 'auth', 'throttle:10,1', 'can:shop.view'])
        ->and($show->excludedMiddleware())->toBe(['auth'])
        ->and($show->wheres)->toBe(['product' => '[a-z]+'])
        ->and(Route::getRoutes()->getByName('shop.index')->middleware())->toBe(['web', 'auth']);
});

it('reads an entry named otherwise as that group s zone', function () {
    wrConfigured([
        'b2b' => ['uses' => 'shop', 'prefix' => 'b2b'],
        'b2c' => ['uses' => 'shop', 'prefix' => 'b2c', 'zone' => 'retail'],
    ]);

    expect(Route::getRoutes()->getByName('b2b.shop.index')->uri())->toBe('b2b/products')
        ->and(Route::getRoutes()->getByName('retail.shop.index')->uri())->toBe('b2c/products')
        // Only the group's own options reach it — the attributes stay Laravel's.
        ->and(WrShopRoutes::$calls[0])->toBe(['zone' => 'b2b']);
});

it('skips an entry that is false or switched off', function () {
    wrConfigured(['shop' => false, 'b2b' => ['uses' => 'shop', 'enabled' => false]]);

    expect(Route::getRoutes()->count())->toBe(0);
});

it('answers which entries place a group, with their defaults', function () {
    config()->set('wire-core.routes.groups', [
        'b2b' => ['uses' => 'shop', 'prefix' => 'b2b'],
        'shop' => ['prefix' => 'eshop'],
        'off' => ['uses' => 'shop', 'enabled' => false],
        'mailed' => [],
        'unknown' => ['uses' => 'nobody-registered-this'],
        'broken' => 'not an array',
    ]);

    expect(app(WireRoutes::class)->configured('shop'))->toBe([
        'b2b' => ['middleware' => ['web', 'auth'], 'uses' => 'shop', 'prefix' => 'b2b'],
        'shop' => ['middleware' => ['web', 'auth'], 'prefix' => 'eshop'],
    ])->and(app(WireRoutes::class)->configured('nobody-registered-this'))->toBe([]);
});

it('refuses the same route placed twice at two addresses', function () {
    wrConfigured(['shop' => ['prefix' => 'eshop']]);

    expect(fn () => Route::wire('shop'))->toThrow(RouteRegistrationException::class, 'registered twice');
});

it('lets the same route be placed over itself, which changes nothing', function () {
    Route::prefix('eshop')->group(fn () => Route::wire('shop'));
    Route::prefix('eshop')->group(fn () => Route::wire('shop'));

    expect(Route::getRoutes()->count())->toBe(2);
});

it('refuses a named group around a group whose names are linked to', function () {
    Route::name('app.')->group(fn () => Route::wire('mailed'));
})->throws(RouteRegistrationException::class, "Route::wire('mailed')");

it('names the groups it knows when asked for one it does not', function () {
    Route::wire('nope');
})->throws(RouteRegistrationException::class, 'No route group is registered as [nope]');

it('keeps one group per key, the last registration winning', function () {
    $groups = new RouteGroups;
    $groups->register(WrShopRoutes::class)->register(WrShopRoutes::class);

    expect($groups->all())->toBe(['shop' => WrShopRoutes::class])
        ->and($groups->has('shop'))->toBeTrue()
        ->and($groups->get('shop'))->toBeInstanceOf(WrShopRoutes::class);
});

/*
 * A group's guard is the group's (GuardsRoutes): `Route::wire()` puts what the
 * group requires on every route it registers, on both paths and inside any
 * group, and only a `without_middleware` naming it takes it off.
 */

/** @return list<string> What the router actually runs for the route by this name. */
function wrRuns(string $name): array
{
    Route::getRoutes()->refreshNameLookups();

    return app('router')->gatherRouteMiddleware(Route::getRoutes()->getByName($name));
}

it('guards a group placed outside any group of the application s', function () {
    $routes = Route::wire('guarded');
    Route::getRoutes()->refreshNameLookups();

    expect($routes['index']->middleware())->toBe(['auth'])
        ->and($routes['show']->middleware())->toBe(['auth']);

    $this->getJson('/orders')->assertUnauthorized();
    $this->actingAs(new GenericUser(['id' => 1]))->getJson('/orders')->assertOk();
});

it('leaves a group that requires nothing as the application placed it', function () {
    Route::wire('shop');

    expect(Route::getRoutes()->getRoutes()[0]->middleware())->toBe([]);
});

it('runs auth once inside a group that already signs in', function () {
    Route::middleware(['web', 'auth'])->group(fn () => Route::wire('guarded'));

    expect(Route::getRoutes()->getRoutes()[0]->middleware())->toBe(['web', 'auth'])
        ->and(array_count_values(wrRuns('guarded.index'))[Authenticate::class])->toBe(1);
});

it('signs in under the guard the group around it names, and no other', function () {
    // `auth` beside `auth:admin` would ask for a sign-in under two guards at
    // once, and lock out exactly the people the application let in.
    Route::middleware(['web', 'auth:admin'])->group(fn () => Route::wire('guarded'));

    expect(Route::getRoutes()->getRoutes()[0]->middleware())->toBe(['web', 'auth:admin'])
        ->and(wrRuns('guarded.index'))->not->toContain(Authenticate::class);
});

it('counts auth inside a middleware group of the application s own', function () {
    Route::middlewareGroup('wr-back-office', ['auth']);

    Route::middleware('wr-back-office')->group(fn () => Route::wire('guarded'));

    expect(Route::getRoutes()->getRoutes()[0]->middleware())->toBe(['wr-back-office']);
});

it('does not let one ability stand in for another', function () {
    WrGuardedRoutes::$required = ['auth', 'can:orders.manage'];

    Route::middleware(['auth', 'can:orders.view'])->group(fn () => Route::wire('guarded'));

    expect(Route::getRoutes()->getRoutes()[0]->middleware())->toBe(['auth', 'can:orders.view', 'can:orders.manage']);
});

it('adds what nothing resolves, rather than guessing it is there', function () {
    WrGuardedRoutes::$required = ['wr-not-an-alias'];

    Route::middleware(['wr-also-not-an-alias'])->group(fn () => Route::wire('guarded'));

    expect(Route::getRoutes()->getRoutes()[0]->middleware())->toBe(['wr-also-not-an-alias', 'wr-not-an-alias']);
});

it('drops the guard when the call names it', function () {
    $routes = Route::wire('guarded', without_middleware: ['auth']);
    Route::getRoutes()->refreshNameLookups();

    expect($routes['index']->middleware())->toBe([])
        ->and($routes['index']->excludedMiddleware())->toBe(['auth']);

    $this->getJson('/orders')->assertOk();
});

it('drops the guard when the group around the call names it', function () {
    Route::withoutMiddleware('auth')->group(fn () => Route::wire('guarded'));

    expect(wrRuns('guarded.index'))->not->toContain(Authenticate::class);
});

it('drops the guard of one route alone', function () {
    Route::wire('guarded', routes: ['index' => ['without_middleware' => ['auth']]]);

    expect(wrRuns('guarded.index'))->not->toContain(Authenticate::class)
        ->and(wrRuns('guarded.show'))->toContain(Authenticate::class);
});

it('drops a guard under another guard by its name', function () {
    WrGuardedRoutes::$required = ['auth:admin'];

    Route::wire('guarded', without_middleware: ['auth']);

    expect(Route::getRoutes()->getRoutes()[0]->middleware())->toBe([]);
});

it('keeps the config path as it was for an entry that names nothing', function () {
    wrConfigured(['guarded' => []]);

    expect(Route::getRoutes()->getByName('guarded.index')->uri())->toBe('back-office/orders')
        ->and(Route::getRoutes()->getByName('guarded.index')->middleware())->toBe(['web', 'auth']);
});

it('guards a config entry that names its middleware without the guard', function () {
    wrConfigured(['guarded' => ['middleware' => ['web']]]);

    expect(Route::getRoutes()->getByName('guarded.index')->middleware())->toBe(['web', 'auth']);
});

it('drops the guard from a config entry the same way', function () {
    wrConfigured(['guarded' => ['middleware' => ['web'], 'without_middleware' => ['auth']]]);

    expect(Route::getRoutes()->getByName('guarded.index')->middleware())->toBe(['web'])
        ->and(wrRuns('guarded.index'))->not->toContain(Authenticate::class);
});

it('keeps the guard on a Livewire round trip from the page', function () {
    // Livewire re-runs a page's persistent middleware on its updates, read off
    // the route the page was opened on — Authenticate is one of them.
    Route::wire('guarded');

    expect(wrRuns('guarded.index'))->toContain(Authenticate::class)
        ->and(Livewire\Livewire::getPersistentMiddleware())->toContain(Authenticate::class);
});
