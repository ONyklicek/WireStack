<?php

declare(strict_types=1);

use Illuminate\Routing\RouteCollection;
use Illuminate\Support\Facades\Route;
use NyonCode\WireCore\Foundation\Setup\Contracts\SetupConsole;
use NyonCode\WireCore\Foundation\Setup\RoutesFile;
use NyonCode\WireCore\Foundation\Setup\SetupOutcome;
use NyonCode\WireCore\Foundation\Setup\SetupRegistry;
use NyonCode\WireCore\Foundation\Setup\SetupState;
use NyonCode\WireModuleMedia\Install\RouteMediaFiles;
use NyonCode\WireModuleMedia\Routing\MediaRoutes;

/*
 * The file route is routed by the application — `Route::wire('media')` in
 * routes/web.php, or a `media` entry of `wire-core.routes.groups` — never by
 * the provider. An installation that has done neither keeps the route it
 * always had, through the framework's own route file, at the same address and
 * under the same names.
 */

/** @param  array<int, string>  $said */
function mrConsole(array &$said = []): SetupConsole
{
    return new class($said) implements SetupConsole
    {
        /** @param  array<int, string>  $said */
        public function __construct(private array &$said) {}

        public function ask(string $question, ?string $default = null): string
        {
            return (string) $default;
        }

        public function secret(string $question): string
        {
            return '';
        }

        public function confirm(string $question, bool $default = true): bool
        {
            return $default;
        }

        public function choose(string $question, array $options, ?string $default = null): string
        {
            return (string) $default;
        }

        public function select(string $question, array $options, array $default = []): array
        {
            return $default;
        }

        public function note(string $message): void
        {
            $this->said[] = $message;
        }

        public function warn(string $message): void
        {
            $this->said[] = $message;
        }

        public function isInteractive(): bool
        {
            return false;
        }
    };
}

function mrRoutesFile(?string $contents): RoutesFile
{
    $path = sys_get_temp_dir().'/wire-media-routes-'.getmypid().'-'.uniqid().'.php';

    if ($contents !== null) {
        file_put_contents($path, $contents);
        register_shutdown_function(static fn () => @unlink($path));
    }

    return new RoutesFile($path);
}

it('keeps the route an installation always had, through the framework s route file', function () {
    $show = Route::getRoutes()->getByName(MediaRoutes::SHOW);

    expect(config('wire-core.routes.groups.media'))->toBe([MediaRoutes::AUTOMATIC => true])
        ->and(route(MediaRoutes::SHOW, ['media' => 5]))->toBe(url('wire-media/5'))
        ->and(route(MediaRoutes::DOWNLOAD, ['media' => 5]))->toBe(url('wire-media/5/download'))
        ->and($show->gatherMiddleware())->toContain('web')->toContain('auth');
});

it('routes the same two, keyed, inside the group the installer writes', function () {
    $routes = [];

    Route::middleware(['web', 'auth'])->prefix('wire-media')->group(function () use (&$routes): void {
        $routes = Route::wire('media');
    });

    expect(array_keys($routes))->toBe(['show', 'download'])
        ->and($routes['show']->uri())->toBe('wire-media/{media}')
        ->and($routes['download']->getName())->toBe(MediaRoutes::DOWNLOAD);
});

it('routes nothing when the application switched the route off', function () {
    config()->set('wire-module-media.route.enabled', false);

    expect((new MediaRoutes)->register([]))->toBe([]);
});

it('starts a config entry from the module s prefix and middleware', function () {
    config()->set('wire-module-media.route.prefix', 'files');
    config()->set('wire-module-media.route.middleware', ['web']);

    expect((new MediaRoutes)->defaults())->toBe(['prefix' => 'files', 'middleware' => ['web']]);
});

it('guards a file with the module s own middleware, wherever the group is placed', function () {
    config()->set('wire-module-media.route.middleware', ['web', 'auth', 'verified']);
    Route::setRoutes(new RouteCollection);

    $routes = Route::wire('media');

    expect((new MediaRoutes)->requiredMiddleware())->toBe(['auth', 'verified'])
        ->and($routes['show']->middleware())->toBe(['auth', 'verified'])
        ->and($routes['download']->middleware())->toBe(['auth', 'verified']);
});

it('serves files to anyone with the link when the module s middleware says so', function () {
    config()->set('wire-module-media.route.middleware', ['web']);
    Route::setRoutes(new RouteCollection);

    expect((new MediaRoutes)->requiredMiddleware())->toBe([])
        ->and(Route::wire('media')['show']->middleware())->toBe([]);
});

it('places the group itself only for an application that placed it nowhere', function () {
    config()->set('wire-core.routes.groups', []);
    MediaRoutes::placeByDefault(mrRoutesFile("<?php\n"));
    expect(config('wire-core.routes.groups'))->toBe(['media' => [MediaRoutes::AUTOMATIC => true]]);

    // Placed in the route file.
    config()->set('wire-core.routes.groups', []);
    MediaRoutes::placeByDefault(mrRoutesFile("<?php\nRoute::wire('media');\n"));
    expect(config('wire-core.routes.groups'))->toBe([]);

    // Named in config — switched off included.
    config()->set('wire-core.routes.groups', ['media' => false]);
    MediaRoutes::placeByDefault(mrRoutesFile("<?php\n"));
    expect(config('wire-core.routes.groups'))->toBe(['media' => false]);

    // Or the application said not to.
    config()->set('wire-core.routes.groups', []);
    config()->set('wire-module-media.route.automatic', false);
    MediaRoutes::placeByDefault(mrRoutesFile("<?php\n"));
    expect(config('wire-core.routes.groups'))->toBe([]);
});

it('is an installer step of this module', function () {
    expect(SetupRegistry::instance()->all())->toContain(RouteMediaFiles::class);

    $step = new RouteMediaFiles;

    expect($step->label())->toBe('Media routes')
        ->and($step->package())->toBe('nyoncode/wire-module-media')
        ->and($step->sort())->toBe(215);
});

it('writes the call once, under the address the route already has', function () {
    $file = mrRoutesFile("<?php\n");
    $step = new RouteMediaFiles($file);

    // The entry the module placed on its own is the stand-in this replaces.
    expect($step->state())->toBe(SetupState::Pending)
        ->and($step->summary())->toBe("add Route::wire('media') to routes/web.php, under /wire-media")
        ->and($step->apply(mrConsole()))->toBe(SetupOutcome::Applied)
        ->and($file->wires('media'))->toBeTrue()
        ->and(file_get_contents((new ReflectionProperty(RoutesFile::class, 'path'))->getValue($file)))
        ->toContain("Route::middleware(['web', 'auth'])->prefix('wire-media')")
        ->and($step->state())->toBe(SetupState::Done)
        ->and($step->summary())->toContain('already placed');
});

it('has nowhere to write without a route file, and says what to add instead', function () {
    $step = new RouteMediaFiles(mrRoutesFile(null));
    $said = [];

    expect($step->state())->toBe(SetupState::Blocked)
        ->and($step->summary())->toBe('no routes/web.php to add it to')
        ->and($step->apply(mrConsole($said)))->toBe(SetupOutcome::Failed)
        ->and(implode("\n", $said))->toContain("Route::wire('media');");
});

it('is done when config places the group, or the route is switched off', function () {
    config()->set('wire-core.routes.groups', ['files' => ['uses' => 'media']]);

    expect((new RouteMediaFiles(mrRoutesFile("<?php\n")))->state())->toBe(SetupState::Done);

    config()->set('wire-core.routes.groups', []);
    config()->set('wire-module-media.route.enabled', false);

    $step = new RouteMediaFiles(mrRoutesFile("<?php\n"));

    expect($step->state())->toBe(SetupState::Done)
        ->and($step->summary())->toContain('switched off');
});
