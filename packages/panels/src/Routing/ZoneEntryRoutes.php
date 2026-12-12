<?php

declare(strict_types=1);

namespace NyonCode\WirePanels\Routing;

use NyonCode\WireCore\Foundation\Routing\Contracts\GuardsRoutes;
use NyonCode\WireCore\Foundation\Routing\Contracts\ProvidesRoutes;

/**
 * The `zones` group: the address above the zones, `wire.zones`, which sends a
 * person into the zone they belong in (ADR 0027). Option `uri`, `/` by default.
 */
final class ZoneEntryRoutes implements GuardsRoutes, ProvidesRoutes
{
    public static function key(): string
    {
        return 'zones';
    }

    public function defaults(): array
    {
        return ['middleware' => ['web', ...$this->requiredMiddleware()]];
    }

    public function requiredMiddleware(): array
    {
        // It picks a zone for the person signed in; there is no answer for nobody — so `Route::wire()` puts `auth` on it wherever it is placed.
        return ['auth'];
    }

    public function fixesNames(): bool
    {
        // `fortify.home` and a zone switcher's "all zones" link point at it.
        return true;
    }

    public function register(array $options): array
    {
        return ['entry' => ResourceRoutes::zoneEntry((string) ($options['uri'] ?? '/'))];
    }
}
