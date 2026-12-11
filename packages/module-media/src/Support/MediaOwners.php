<?php

declare(strict_types=1);

namespace NyonCode\WireModuleMedia\Support;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Facades\DB;
use NyonCode\WireCore\Core\Tenancy\Tenancy;

/**
 * Whose records a file is attached to — the tenants of its owners.
 *
 * The owners are the rows of `wire_mediables`, the table {@see MediaUsage}
 * reads: every record a `MediaField` saved a file onto, and every body of
 * written content a picture was inserted into. Each owner's tenant is its own
 * tenant column, read the way the rest of tenancy reads it — through the
 * model's `BelongsToTenant` scope or straight off its column — and read past
 * every scope, because the question is asked from the console, in no tenant.
 *
 * **An owner that belongs to no tenant has no say.** A model without the
 * tenant column is shared by every tenant, a record whose column is empty is
 * itself hidden from all of them, and a link to a record that is gone, or to a
 * class that no longer exists, owns nothing. None of them can tell a file
 * which tenant it is in, so none of them is counted against one either.
 */
final class MediaOwners
{
    public function __construct(
        private readonly Tenancy $tenancy,
        private readonly MediaTenancy $media,
    ) {}

    /**
     * The tenants each of these files' owners belong to, keyed by media id.
     *
     * A file with no owner that belongs to a tenant is absent. Each set is keyed
     * by the tenant key as a string, so `7` and `'7'` are one tenant, and holds
     * the key as the owner's column has it, ready to be written.
     *
     * @param  array<int, int|string>  $ids  one chunk of the library
     * @return array<int|string, array<string, int|string>>
     */
    public function tenantsOf(array $ids): array
    {
        $links = DB::table('wire_mediables')
            ->whereIn('media_id', $ids)
            ->get(['media_id', 'mediable_type', 'mediable_id']);

        $tenants = [];

        foreach ($links->groupBy('mediable_type') as $type => $rows) {
            $owners = $this->tenantsByRecord((string) $type, $rows->pluck('mediable_id')->unique()->values()->all());

            foreach ($rows as $row) {
                $tenant = $owners[(string) $row->mediable_id] ?? null;

                if ($tenant !== null) {
                    $tenants[$row->media_id][(string) $tenant] = $tenant;
                }
            }
        }

        return $tenants;
    }

    /**
     * The tenant of each record of one morph type, keyed by the record's key.
     *
     * @param  array<int, mixed>  $keys
     * @return array<string, int|string>
     */
    private function tenantsByRecord(string $type, array $keys): array
    {
        $class = Relation::getMorphedModel($type) ?? $type;

        if (! class_exists($class) || ! is_subclass_of($class, Model::class)) {
            return [];
        }

        $model = new $class;

        if (! $this->media->readsThroughScope($model) && ! $this->media->hasTenantColumn($model)) {
            return [];
        }

        $column = $this->tenancy->column();

        /** @var array<string, int|string> $tenants */
        $tenants = $class::query()
            ->withoutGlobalScopes()
            ->whereIn($model->getQualifiedKeyName(), $keys)
            ->whereNotNull($model->qualifyColumn($column))
            ->pluck($column, $model->getKeyName())
            ->mapWithKeys(static fn (mixed $tenant, mixed $key): array => [(string) $key => $tenant])
            ->all();

        return $tenants;
    }
}
