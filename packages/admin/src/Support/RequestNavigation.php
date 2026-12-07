<?php

declare(strict_types=1);

namespace NyonCode\WireAdmin\Support;

use Illuminate\Support\Facades\Auth;
use NyonCode\WireCore\Core\Resources\Navigation\NavigationGroup;
use NyonCode\WireCore\Core\Resources\Workspace;

/**
 * The menu, built once a request for every part of the shell that draws it.
 *
 * The column, the bar under the header and the pinned section each asked the
 * workspace for the whole menu — every resource's navigation, every visibility
 * closure, every badge — so a page paid for it three times and more. Bound as
 * a scoped instance, so it lives for one request (or one Livewire round trip)
 * and no longer, and keyed by everything the answer depends on: the zone, the
 * linked-only choice and the person asking.
 */
final class RequestNavigation
{
    /** @var array<string, array<string, NavigationGroup>> */
    private array $built = [];

    /** @return array<string, NavigationGroup> */
    public function groups(?string $zone, bool $linkedOnly): array
    {
        $key = ($zone ?? '').'|'.($linkedOnly ? '1' : '0').'|'.(string) Auth::id();

        return $this->built[$key] ??= app(Workspace::class)->navigation($zone, $linkedOnly);
    }
}
