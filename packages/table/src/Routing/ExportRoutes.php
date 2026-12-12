<?php

declare(strict_types=1);

namespace NyonCode\WireTable\Routing;

use Illuminate\Routing\Route;
use Illuminate\Support\Facades\Route as RouteFacade;
use NyonCode\WireCore\Foundation\Routing\Contracts\ProvidesRoutes;
use NyonCode\WireCore\Foundation\Setup\RoutesFile;
use NyonCode\WireTable\Http\Controllers\ExportDownloadController;

/**
 * The `exports` group: the route a browser downloads a table export from.
 *
 * A Livewire method can hand the browser a file only inside its JSON answer,
 * base64-encoded, beside whatever the component renders — 35–52 MB for one
 * export of a large table, decoded on the main thread. With this route placed,
 * `exportTable()` answers with a redirect to a one-use link instead, and the
 * file streams from here, written as it is read.
 *
 * Placed by the application like every group — `Route::wire('exports')` in
 * routes/web.php, or an `exports` entry of `wire-core.routes.groups` — and,
 * while `wire-table.export.route.automatic` is on, through the framework's own
 * route file for an application that places it nowhere. Without the route the
 * download travels inside the Livewire answer, as it always did.
 */
final class ExportRoutes implements ProvidesRoutes
{
    public const DOWNLOAD = 'wire-table.export.download';

    /** The entry {@see placeByDefault()} writes, so it can be told from one the application wrote. */
    public const AUTOMATIC = 'automatic';

    public static function key(): string
    {
        return 'exports';
    }

    public function defaults(): array
    {
        return [
            'prefix' => (string) config('wire-table.export.route.prefix', 'wire-exports'),
            'middleware' => (array) config('wire-table.export.route.middleware', ['web']),
        ];
    }

    public function fixesNames(): bool
    {
        return true;
    }

    /** @return array<string, Route> */
    public function register(array $options): array
    {
        return [
            'download' => RouteFacade::get('{token}', ExportDownloadController::class)->name(self::DOWNLOAD),
        ];
    }

    /**
     * Place the group through `wire-core.routes.groups` for an application that
     * has not placed it itself — unless `wire-table.export.route.automatic` is
     * off, or the application names the group anywhere (`false` included).
     */
    public static function placeByDefault(RoutesFile $routes): void
    {
        $groups = (array) config('wire-core.routes.groups', []);

        if (! config('wire-table.export.route.automatic', true)
            || array_key_exists(self::key(), $groups)
            || $routes->wires(self::key())) {
            return;
        }

        config()->set('wire-core.routes.groups.'.self::key(), [self::AUTOMATIC => true]);
    }
}
