<?php

declare(strict_types=1);

namespace NyonCode\WireModuleMedia\Console;

use Illuminate\Console\Command;
use NyonCode\WireCore\Core\Tenancy\Console\Concerns\ResolvesTenants;
use NyonCode\WireCore\Core\Tenancy\Tenancy;
use NyonCode\WireModuleMedia\Actions\AssignTenants;
use NyonCode\WireModuleMedia\Enums\TenantAssignment;
use NyonCode\WireModuleMedia\Support\AssignedTenant;
use NyonCode\WireModuleMedia\Support\MediaTenancy;

/**
 * `php artisan wire-module-media:assign-tenant` — give the files and folders
 * that were in the library before the tenant migration a tenant.
 *
 * Until then a scoped library hides them from every tenant. A file goes to the
 * tenant of the records it is attached to, the rest to `--tenant`, and a file
 * used by several tenants' records to nobody: it is listed with what to do
 * about it, because the command will not pick a company for it. The decisions
 * are {@see AssignTenants}'s; this prints them.
 */
class AssignTenantCommand extends Command
{
    use ResolvesTenants;

    protected $signature = 'wire-module-media:assign-tenant
        {--tenant= : The tenant (key or route key) for the rows nothing else decides}
        {--dry-run : Print what would be assigned, and write nothing}';

    protected $description = 'Give the media files and folders that have no tenant one';

    public function handle(AssignTenants $assign, Tenancy $tenancy, MediaTenancy $media): int
    {
        if (! $media->scoped()) {
            $this->error($tenancy->enabled()
                ? 'The media library is not tenant-scoped: WIRE_MEDIA_TENANCY is false, or the tenant column is not migrated yet. There is nothing to assign.'
                : 'Tenancy is off (wire-core.tenancy.enabled), so the media library has no tenants to assign.');

            return self::FAILURE;
        }

        $named = $this->option('tenant');
        $tenant = null;

        if (is_string($named) && $named !== '') {
            $found = $this->tenants([$named]);

            if ($found->count() !== 1) {
                $this->error(sprintf('No single tenant has the key or route key [%s].', $named));

                return self::FAILURE;
            }

            $tenant = $found->first()?->getKey();
        }

        $dry = (bool) $this->option('dry-run');
        $rows = $assign($tenant, $dry);

        if ($rows === []) {
            $this->info('Every file and folder already has a tenant. Nothing to do.');

            return self::SUCCESS;
        }

        // The whole plan on a dry run; afterwards, only what is still left.
        $shown = $dry ? $rows : array_filter($rows, static fn (AssignedTenant $row): bool => ! $row->assigned());

        if ($shown !== []) {
            $this->table(['Kind', 'ID', 'Name', 'Tenant', 'Why'], array_map(static fn (AssignedTenant $row): array => [
                $row->kind,
                $row->id,
                $row->label,
                $row->assigned() ? (string) $row->tenant : '—',
                $row->reason->explain().($row->owners === [] ? '' : ' ('.implode(', ', $row->owners).')'),
            ], $shown));
        }

        $this->summarise($rows, $dry);

        return self::SUCCESS;
    }

    /**
     * @param  array<int, AssignedTenant>  $rows
     */
    private function summarise(array $rows, bool $dry): void
    {
        $count = static fn (string $kind, bool $assigned): int => count(array_filter(
            $rows,
            static fn (AssignedTenant $row): bool => $row->kind === $kind && $row->assigned() === $assigned,
        ));

        $this->info(sprintf(
            '%s %d file(s) and %d folder(s); %d file(s) and %d folder(s) left without a tenant.',
            $dry ? 'Would assign' : 'Assigned',
            $count(AssignedTenant::FILE, true),
            $count(AssignedTenant::FOLDER, true),
            $count(AssignedTenant::FILE, false),
            $count(AssignedTenant::FOLDER, false),
        ));

        $mixed = array_filter($rows, static fn (AssignedTenant $row): bool => $row->reason === TenantAssignment::MixedOwners);

        // Said, not decided: whichever tenant got the file, the other's
        // records would point at a file they can no longer see.
        if ($mixed !== []) {
            $this->warn(sprintf(
                '%d file(s) are used by records of several tenants and were not assigned. Give each tenant its own copy — upload the file again inside each tenant and point that tenant\'s records at it — or decide yourself: Media::acrossAllTenants()->whereKey($id)->update([\'%s\' => $tenantKey]).',
                count($mixed),
                app(Tenancy::class)->column(),
            ));
        }

        if (array_filter($rows, static fn (AssignedTenant $row): bool => $row->reason === TenantAssignment::Undecided) !== []) {
            $this->line('Rows nothing decides take a tenant from --tenant: run the command again with a tenant key or route key.');
        }
    }
}
