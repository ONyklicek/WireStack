<?php

declare(strict_types=1);

namespace NyonCode\WireModuleMedia\Install;

use NyonCode\WireCore\Foundation\Routing\WireRoutes;
use NyonCode\WireCore\Foundation\Setup\Contracts\SetupConsole;
use NyonCode\WireCore\Foundation\Setup\Contracts\SetupStep;
use NyonCode\WireCore\Foundation\Setup\RoutesFile;
use NyonCode\WireCore\Foundation\Setup\SetupOutcome;
use NyonCode\WireCore\Foundation\Setup\SetupState;
use NyonCode\WireModuleMedia\Routing\MediaRoutes;

/**
 * The `media` route group in routes/web.php — the route a file on a private
 * disk is shown and downloaded through.
 *
 * Written into the application's own route file, once, and never where the
 * file or `wire-core.routes.groups` already places the group. The entry the
 * module places on its own for an application that never did
 * ({@see MediaRoutes::placeByDefault()}) does not count: it is the stand-in
 * this step replaces. Under the prefix and middleware `wire-module-media.route`
 * names today, so the URLs stay what they were.
 */
final readonly class RouteMediaFiles implements SetupStep
{
    private RoutesFile $routes;

    public function __construct(?RoutesFile $routes = null)
    {
        $this->routes = $routes ?? RoutesFile::forApplication();
    }

    public function label(): string
    {
        return 'Media routes';
    }

    public function state(): SetupState
    {
        if (! $this->enabled() || $this->placed()) {
            return SetupState::Done;
        }

        return $this->routes->exists() ? SetupState::Pending : SetupState::Blocked;
    }

    public function summary(): string
    {
        return match (true) {
            ! $this->enabled() => 'the media route is switched off (WIRE_MEDIA_ROUTE)',
            $this->placed() => 'the media route group is already placed',
            ! $this->routes->exists() => 'no routes/web.php to add it to',
            default => "add Route::wire('media') to routes/web.php, under /".$this->prefix(),
        };
    }

    public function apply(SetupConsole $console): SetupOutcome
    {
        $middleware = implode(', ', array_map(
            static fn (mixed $entry): string => var_export((string) $entry, true),
            (array) config('wire-module-media.route.middleware', ['web', 'auth']),
        ));
        $prefix = var_export($this->prefix(), true);

        $group = <<<PHP


        // Added by php artisan wire:install. Shows and downloads a media file the
        // disk will not serve itself — see docs/modules/media.md.
        Route::middleware([{$middleware}])->prefix({$prefix})->group(function () {
            Route::wire('media');
        });

        PHP;

        if (! $this->routes->append($group)) {
            $console->warn('Could not write routes/web.php — add this yourself:'.$group);

            return SetupOutcome::Failed;
        }

        return SetupOutcome::Applied;
    }

    private function enabled(): bool
    {
        return (bool) config('wire-module-media.route.enabled', true);
    }

    private function prefix(): string
    {
        return (string) config('wire-module-media.route.prefix', 'wire-media');
    }

    private function placed(): bool
    {
        $configured = array_filter(
            app(WireRoutes::class)->configured(MediaRoutes::key()),
            static fn (array $entry): bool => ! ($entry[MediaRoutes::AUTOMATIC] ?? false),
        );

        return $this->routes->wires(MediaRoutes::key()) || $configured !== [];
    }

    public function package(): string
    {
        return 'nyoncode/wire-module-media';
    }

    public function sort(): int
    {
        // Beside the other modules' route groups.
        return 215;
    }
}
