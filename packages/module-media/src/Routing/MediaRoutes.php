<?php

declare(strict_types=1);

namespace NyonCode\WireModuleMedia\Routing;

use Illuminate\Routing\Route;
use Illuminate\Support\Facades\Route as RouteFacade;
use NyonCode\WireCore\Foundation\Routing\Contracts\GuardsRoutes;
use NyonCode\WireCore\Foundation\Routing\Contracts\ProvidesRoutes;
use NyonCode\WireCore\Foundation\Setup\RoutesFile;
use NyonCode\WireModuleMedia\Http\Controllers\MediaController;

/**
 * The `media` group: the route that streams a file the disk will not hand out
 * itself, and the same file as a download.
 *
 * Placed by the application like every group: `Route::wire('media')` inside a
 * group of its own in routes/web.php — which the installer writes — or a
 * `media` entry of `wire-core.routes.groups`, which starts from
 * `wire-module-media.route.prefix` and `.middleware`. The routes come back
 * keyed, `show` and `download`; the names are fixed, because every file's URL
 * is built from them.
 *
 * `wire-module-media.route.enabled` off means there is no such route wherever
 * the group is placed — the library then has no URL for a file on a private
 * disk, exactly as before.
 */
final class MediaRoutes implements GuardsRoutes, ProvidesRoutes
{
    public const SHOW = 'wire-media.show';

    public const DOWNLOAD = 'wire-media.download';

    /** The entry {@see placeByDefault()} writes, so it can be told from one the application wrote. */
    public const AUTOMATIC = 'automatic';

    public static function key(): string
    {
        return 'media';
    }

    public function defaults(): array
    {
        return [
            'prefix' => (string) config('wire-module-media.route.prefix', 'wire-media'),
            'middleware' => $this->middleware(),
        ];
    }

    /**
     * What `wire-module-media.route.middleware` guards a file with, without the
     * `web` stack — so `Route::wire('media')` streams a private file to nobody
     * the module would not, wherever it is placed. Setting the key to `['web']`
     * is how an application serves its files to anyone with the link.
     */
    public function requiredMiddleware(): array
    {
        return array_values(array_diff($this->middleware(), ['web']));
    }

    /** @return list<string> */
    private function middleware(): array
    {
        return array_values(array_filter((array) config('wire-module-media.route.middleware', ['web', 'auth']), is_string(...)));
    }

    public function fixesNames(): bool
    {
        return true;
    }

    /** @return array<string, Route> */
    public function register(array $options): array
    {
        if (! config('wire-module-media.route.enabled', true)) {
            return [];
        }

        return [
            'show' => RouteFacade::get('{media}', [MediaController::class, 'show'])->name(self::SHOW),
            'download' => RouteFacade::get('{media}/download', [MediaController::class, 'download'])->name(self::DOWNLOAD),
        ];
    }

    /**
     * Place the group through `wire-core.routes.groups` for an application that
     * has not placed it itself.
     *
     * Every installation before this group existed had the route without
     * asking for it, and loses every private file's URL the day it stops being
     * there. So while `wire-module-media.route.automatic` is on, an application
     * whose route file does not place `media` and whose config does not name it
     * gets the entry the module would have registered — through the framework's
     * one route file, at the same address, under the same names. Placing the
     * group anywhere, or naming it in `wire-core.routes.groups` (`false`
     * included), turns this off.
     */
    public static function placeByDefault(RoutesFile $routes): void
    {
        $groups = (array) config('wire-core.routes.groups', []);

        if (! config('wire-module-media.route.automatic', true)
            || array_key_exists(self::key(), $groups)
            || $routes->wires(self::key())) {
            return;
        }

        config()->set('wire-core.routes.groups.'.self::key(), [self::AUTOMATIC => true]);
    }
}
