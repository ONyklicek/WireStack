<?php

declare(strict_types=1);

namespace NyonCode\WireModuleMedia\Console\Concerns;

use Closure;
use Illuminate\Console\Command;
use NyonCode\WireCore\Core\Tenancy\Console\Concerns\ResolvesTenants;
use NyonCode\WireCore\Core\Tenancy\Tenancy;
use NyonCode\WireModuleMedia\Support\MediaTenancy;

/**
 * A media command that, under tenancy, does its work once in every tenant.
 *
 * A console command runs in no tenant, and a scoped library seen from no
 * tenant is empty — the fail-safe, and the reason a command that simply
 * queried would quietly do nothing. So it enters each tenant in turn, or the
 * ones `--tenant` names (by key or route key), the same way `wire:tenants:*`
 * picks them. Unscoped, or already inside a tenant, the work runs once.
 *
 * @mixin Command
 */
trait RunsInEachTenant
{
    use ResolvesTenants;

    /**
     * @param  Closure(): int  $work
     */
    protected function inEachTenant(Closure $work): int
    {
        $tenancy = app(Tenancy::class);

        if (! app(MediaTenancy::class)->scoped() || $tenancy->current() !== null) {
            return $work();
        }

        $status = Command::SUCCESS;
        $named = array_values(array_filter((array) $this->option('tenant'), 'is_string'));

        foreach ($this->tenants($named) as $tenant) {
            $this->comment((string) $tenant->getRouteKey());

            $status = max($status, (int) $tenancy->runAs($tenant, static fn (): int => $work()));
        }

        return $status;
    }
}
