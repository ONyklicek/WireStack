<?php

declare(strict_types=1);

namespace NyonCode\WireModuleMedia\Actions;

use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use NyonCode\WireCore\Core\Tenancy\Tenancy;
use NyonCode\WireModuleMedia\Enums\TenantAssignment;
use NyonCode\WireModuleMedia\Models\Media;
use NyonCode\WireModuleMedia\Models\MediaFolder;
use NyonCode\WireModuleMedia\Support\AssignedTenant;
use NyonCode\WireModuleMedia\Support\FolderTenants;
use NyonCode\WireModuleMedia\Support\MediaOwners;

/**
 * Give the files and folders that predate tenancy a tenant.
 *
 * Rows the tenant migration found in the library have none, and a scoped
 * library hides a row without a tenant from every tenant — the fail-safe. This
 * assigns them, files first and folders after, because a folder belongs where
 * its files do ({@see FolderTenants}). For a file:
 *
 *  1. **By usage.** The records it is attached to ({@see MediaOwners}) all
 *     belong to one tenant: that one, whatever `--tenant` says.
 *  2. **Used across tenants**, it is left without one and reported — never
 *     assigned, because either answer hides it from the other tenant's records.
 *  3. Otherwise **the tenant given**, or left and reported when none was.
 *
 * Only rows without a tenant are ever read or written, so a second run finds
 * nothing it has already done. Read in chunks and written in one transaction
 * per chunk, past every scope, without touching `updated_at` — the timestamp
 * is the version in every file URL, and nothing about the bytes changed.
 */
final readonly class AssignTenants
{
    public function __construct(
        private Tenancy $tenancy,
        private MediaOwners $owners,
        private FolderTenants $folders,
    ) {}

    /**
     * @return array<int, AssignedTenant> every row without a tenant, files first
     */
    public function __invoke(int|string|null $tenant, bool $dry = false, int $chunk = 500): array
    {
        $contents = [];

        $files = $this->files($tenant, $dry, $chunk, $contents);

        return [...$files, ...$this->assignFolders($tenant, $dry, $chunk, $contents)];
    }

    /**
     * @param  array<int, array{tenants: array<string, int|string>, undecided: int}>  $contents  filled per folder
     * @return array<int, AssignedTenant>
     */
    private function files(int|string|null $tenant, bool $dry, int $chunk, array &$contents): array
    {
        $column = $this->tenancy->column();
        $decided = [];

        Media::acrossAllTenants()
            ->whereNull($column)
            ->select(['id', 'name', 'folder_id'])
            ->chunkById($chunk, function (Collection $files) use ($tenant, $dry, &$contents, &$decided): void {
                $owners = $this->owners->tenantsOf($files->modelKeys());
                $batch = [];

                foreach ($files as $file) {
                    $theirs = $owners[$file->getKey()] ?? [];

                    [$reason, $to] = match (true) {
                        count($theirs) > 1 => [TenantAssignment::MixedOwners, null],
                        count($theirs) === 1 => [TenantAssignment::ByUsage, reset($theirs)],
                        $tenant !== null => [TenantAssignment::ByOption, $tenant],
                        default => [TenantAssignment::Undecided, null],
                    };

                    $batch[] = new AssignedTenant(
                        AssignedTenant::FILE,
                        $file->getKey(),
                        (string) $file->name,
                        $reason,
                        $to,
                        // Named only where they are the problem.
                        $reason === TenantAssignment::MixedOwners ? array_map('strval', array_keys($theirs)) : [],
                    );

                    if ($file->folder_id !== null) {
                        $folder = (int) $file->folder_id;
                        $contents[$folder] ??= ['tenants' => [], 'undecided' => 0];

                        $to === null
                            ? $contents[$folder]['undecided']++
                            : $contents[$folder]['tenants'][(string) $to] = $to;
                    }
                }

                $this->write(Media::class, $batch, $dry);
                array_push($decided, ...$batch);
            });

        return $decided;
    }

    /**
     * @param  array<int, array{tenants: array<string, int|string>, undecided: int}>  $contents
     * @return array<int, AssignedTenant>
     */
    private function assignFolders(int|string|null $tenant, bool $dry, int $chunk, array $contents): array
    {
        $column = $this->tenancy->column();

        // The files that already have a tenant count for their folder as well.
        Media::acrossAllTenants()
            ->whereNotNull($column)
            ->whereNotNull('folder_id')
            ->toBase()
            ->distinct()
            ->get(['folder_id', $column])
            ->each(function (object $row) use ($column, &$contents): void {
                $contents[$row->folder_id] ??= ['tenants' => [], 'undecided' => 0];
                $contents[$row->folder_id]['tenants'][(string) $row->{$column}] = $row->{$column};
            });

        // The whole tree, because a folder is judged by everything below it —
        // and a tree is small enough to hold, which is why paths are stored.
        $folders = MediaFolder::acrossAllTenants()->toBase()->get(['id', 'parent_id', 'path', $column]);

        $taken = $folders->whereNotNull($column)
            ->mapWithKeys(static fn (object $folder): array => [$folder->{$column}."\0".$folder->path => true])
            ->all();

        $decided = $this->folders->plan(
            $folders->map(static fn (object $folder): array => [
                'id' => (int) $folder->id,
                'parent_id' => $folder->parent_id === null ? null : (int) $folder->parent_id,
                'path' => (string) $folder->path,
                'tenant' => $folder->{$column},
            ])->all(),
            $contents,
            $tenant,
            $taken,
        );

        foreach (array_chunk($decided, $chunk) as $batch) {
            $this->write(MediaFolder::class, $batch, $dry);
        }

        return $decided;
    }

    /**
     * One chunk, in one transaction: each tenant's rows in one update, and only
     * those still without a tenant, so a row assigned meanwhile is left alone.
     *
     * @param  class-string<Media|MediaFolder>  $model
     * @param  array<int, AssignedTenant>  $batch
     */
    private function write(string $model, array $batch, bool $dry): void
    {
        $assigned = array_filter($batch, static fn (AssignedTenant $row): bool => $row->assigned());

        if ($dry || $assigned === []) {
            return;
        }

        $column = $this->tenancy->column();
        $byTenant = [];

        foreach ($assigned as $row) {
            $byTenant[(string) $row->tenant]['tenant'] = $row->tenant;
            $byTenant[(string) $row->tenant]['ids'][] = $row->id;
        }

        DB::transaction(static function () use ($model, $byTenant, $column): void {
            foreach ($byTenant as $group) {
                $model::acrossAllTenants()->whereKey($group['ids'])->whereNull($column)->toBase()->update([$column => $group['tenant']]);
            }
        });
    }
}
