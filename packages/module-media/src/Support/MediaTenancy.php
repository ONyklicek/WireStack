<?php

declare(strict_types=1);

namespace NyonCode\WireModuleMedia\Support;

use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Schema;
use NyonCode\WireCore\Core\Tenancy\Concerns\BelongsToTenant;
use NyonCode\WireCore\Core\Tenancy\Tenancy;
use NyonCode\WireCore\Core\Tenancy\TenantScope;
use NyonCode\WireCore\Foundation\Support\AutoSwitch;
use NyonCode\WireModuleMedia\Models\Media;
use NyonCode\WirePanels\Contracts\HasTenants;

/**
 * Whether the library belongs to the current tenant, and what follows from it.
 *
 * The scoping itself is wire-core's: {@see Media} and the folders use
 * {@see BelongsToTenant}, so every query Eloquent builds — the screen, the
 * picker, the field, the de-duplication on upload, a relation, the route's
 * lookup — answers for the current tenant only, and a create is attributed to
 * it. What this owns is the two things core cannot know about a package's
 * tables:
 *
 *  - **whether they are tenant-owned yet.** `wire-module-media.tenancy` is
 *    `auto` (scoped once the tenant column is migrated), `true` or `false` (one
 *    library shared by every tenant). Nothing here is asked while
 *    `wire-core.tenancy` is off, so an application without tenancy reads no
 *    column and asks the schema nothing;
 *  - **the places a key arrives without a query to scope it**: an id written
 *    into a pivot, and the file route, which sits outside any tenant zone.
 *
 * A singleton, so the schema is asked once per process rather than per query.
 */
final class MediaTenancy
{
    public const SWITCH = 'wire-module-media.tenancy';

    private ?bool $migrated = null;

    /** @var array<string, bool> whether each table carries the tenant column */
    private array $columns = [];

    /** Whether the media tables are constrained to the current tenant right now. */
    public function scoped(): bool
    {
        return $this->tenancy()->enabled() && AutoSwitch::on(self::SWITCH, fn (): bool => $this->migrated());
    }

    /**
     * Whether the library is scoped and there is no tenant to scope it to.
     *
     * The state of a library opened outside every tenant zone — the admin zone
     * of an application whose tenants live elsewhere. The scope then answers
     * nothing (the fail-safe) and a new file has no tenant to belong to, so the
     * screens say so instead of drawing an empty library, and an upload is
     * refused instead of failing on the attribution.
     */
    public function missingTenant(): bool
    {
        return $this->scoped() && $this->tenancy()->current() === null;
    }

    /**
     * Whether this model's queries already answer for one tenant: it uses
     * {@see BelongsToTenant}, and tenancy scopes it.
     */
    public function readsThroughScope(Model $model): bool
    {
        return $model::hasGlobalScope(TenantScope::class) && $this->tenancy()->scopes($model);
    }

    /** Whether this model's table carries the tenant column, asked once per table. */
    public function hasTenantColumn(Model $model): bool
    {
        return $this->columns[$model->getTable()] ??= Schema::hasColumn($model->getTable(), $this->tenancy()->column());
    }

    /**
     * The ids of these the current tenant may use, in the order given.
     *
     * A key written into `wire_mediables` is never read through the media
     * scope: attaching another tenant's file would make this record one of
     * that file's uses — listed on the other tenant's screen, and counted
     * against deleting it. Unscoped, the list is returned as it came.
     *
     * @param  array<int, int|string>  $ids
     * @return array<int, int|string>
     */
    public function visible(array $ids): array
    {
        if ($ids === [] || ! $this->scoped()) {
            return $ids;
        }

        $known = Media::query()->whereKey($ids)->pluck((new Media)->getKeyName())
            ->map(static fn (mixed $key): string => (string) $key)
            ->all();

        return array_values(array_filter($ids, static fn (int|string $id): bool => in_array((string) $id, $known, true)));
    }

    /**
     * Serve the file under this key — inside its tenant — or answer null.
     *
     * Inside a tenant, or unscoped, it is an ordinary lookup: the scope is the
     * rule. Outside one — the route at `/wire-media` is not in a tenant zone —
     * the file is found across tenants and served only to somebody
     * {@see HasTenants::canAccessTenant()} admits to the file's own tenant,
     * entered for the length of `$serve` so the policy asked there sees the
     * same tenant the file belongs to. A file with no tenant, a tenant that is
     * gone and a stranger all get the same null — a 404, as a tenant zone
     * answers, so the route does not say which files exist.
     *
     * @template TResult
     *
     * @param  Closure(Media): TResult  $serve
     * @return TResult|null
     */
    public function serve(mixed $key, Closure $serve): mixed
    {
        if (! $this->scoped() || $this->tenancy()->current() !== null) {
            $media = Media::query()->find($key);

            return $media instanceof Media ? $serve($media) : null;
        }

        $media = Media::acrossAllTenants()->find($key);

        if (! $media instanceof Media) {
            return null;
        }

        $tenant = $this->tenantOf($media);
        $user = Auth::user();

        if ($tenant === null || ! $user instanceof HasTenants || ! $user->canAccessTenant($tenant)) {
            return null;
        }

        return $this->tenancy()->runAs($tenant, static fn (): mixed => $serve($media));
    }

    /**
     * Whether this file belongs to the tenant the request is in.
     *
     * Asked before anything leaves the file route's checks behind — a signed
     * address straight to the disk is good for whoever holds it, so it is only
     * issued for a file of the current tenant. No query: the row is at hand and
     * the answer is a comparison. Unscoped, every file belongs.
     */
    public function owns(Media $media): bool
    {
        if (! $this->scoped()) {
            return true;
        }

        $current = $this->tenancy()->current();
        $owner = $media->getAttribute($this->tenancy()->column());

        return $current !== null && $owner !== null && (string) $owner === (string) $current;
    }

    private function tenantOf(Media $media): ?Model
    {
        $model = config('wire-core.tenancy.model');
        $key = $media->getAttribute($this->tenancy()->column());

        if ($key === null || ! is_string($model) || ! is_a($model, Model::class, true)) {
            return null;
        }

        return $model::query()->withoutGlobalScopes()->find($key);
    }

    /** Whether the tenant column is on the media table — the `auto` answer. */
    private function migrated(): bool
    {
        return $this->migrated ??= Schema::hasColumn((new Media)->getTable(), $this->tenancy()->column());
    }

    private function tenancy(): Tenancy
    {
        // Resolved per call: a binding swapped in a test, or another resolver
        // bound by the application, must be the one asked.
        return app(Tenancy::class);
    }
}
