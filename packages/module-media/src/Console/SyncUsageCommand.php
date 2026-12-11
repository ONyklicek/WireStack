<?php

declare(strict_types=1);

namespace NyonCode\WireModuleMedia\Console;

use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Schema;
use NyonCode\WireCore\Core\Tenancy\Tenancy;
use NyonCode\WireCore\Core\Tenancy\TenantScope;
use NyonCode\WireModuleMedia\Concerns\SyncsMediaUsage;
use NyonCode\WireModuleMedia\Console\Concerns\RunsInEachTenant;
use NyonCode\WireModuleMedia\Support\ContentMedia;
use NyonCode\WireModuleMedia\Support\MediaTenancy;
use NyonCode\WireModuleMedia\Support\MediaUsage;

/**
 * `php artisan wire-module-media:usage --model="App\Models\Post"` — work out
 * where files are used in content written before the library kept the id.
 *
 * The editor now writes `data-media-id` on every picture it inserts, so
 * everything written from here on records itself on save. What already sits in
 * the database is a bare `<img src>`, and this is the one pass that reads it:
 * the stored paths of the library matched against the URLs in the content.
 *
 * **Best effort, and deliberately so.** A URL that matches nothing in the
 * library finds nothing, which is the honest answer rather than a wrong one —
 * and every screen that shows a count says it is a floor for exactly this
 * reason. See ADR 0034.
 */
class SyncUsageCommand extends Command
{
    use RunsInEachTenant;

    protected $signature = 'wire-module-media:usage
        {--model= : The model class to scan, e.g. "App\\Models\\Post"}
        {--dry-run : Report what would be linked without writing anything}
        {--tenant=* : Under tenancy, only these tenants (key or route key); every one by default}';

    protected $description = 'Find where media files are used in content written before the id was kept';

    public function handle(): int
    {
        $class = (string) $this->option('model');

        if (! class_exists($class) || ! is_subclass_of($class, Model::class)) {
            $this->error('Pass a model class with --model, e.g. --model="App\\Models\\Post".');

            return self::FAILURE;
        }

        $instance = new $class;

        // Named rather than inferred: the trait is what says which attributes
        // hold written content, and without it there is nothing to scan.
        if (! in_array(SyncsMediaUsage::class, class_uses_recursive($class), true)) {
            $this->error(class_basename($class).' does not use SyncsMediaUsage, so it has not said which attributes hold content.');

            return self::FAILURE;
        }

        $attributes = $instance->mediaContentAttributes();

        if ($attributes === []) {
            $this->error(class_basename($class).' uses SyncsMediaUsage but its $mediaContent is empty.');

            return self::FAILURE;
        }

        $dry = (bool) $this->option('dry-run');

        // Inside each tenant in turn: the library a body is matched against is
        // that tenant's, and so are the records being scanned.
        // Each record is matched against its own tenant's library, and synced in
        // that tenant's pass only. A model the tenant scope already constrains
        // is read as it is; any other must carry the tenant column, and is
        // filtered on it. Without either there is no telling whose a record is,
        // and matching it against every tenant's library in turn would link it
        // to files of companies it does not belong to — so that is refused.
        $byColumn = $this->filtersByTenantColumn($instance);

        if ($byColumn === null) {
            $this->error(sprintf(
                '%s is not tenant-scoped and has no %s column, so its records cannot be matched to a tenant. Use BelongsToTenant on it, or add the column.',
                class_basename($class),
                app(Tenancy::class)->column(),
            ));

            return self::FAILURE;
        }

        return $this->inEachTenant(fn (): int => $this->scan($class, $attributes, $dry, $byColumn));
    }

    /**
     * @param  class-string<Model>  $class
     * @param  array<int, string>  $attributes
     */
    private function scan(string $class, array $attributes, bool $dry, bool $byColumn): int
    {
        $lookup = ContentMedia::lookup();

        if ($lookup === []) {
            $this->info('The library is empty, so there is nothing to match against.');

            return self::SUCCESS;
        }

        $scanned = 0;
        $linked = 0;
        $records = 0;

        // Chunked, because the table being scanned is the application's own and
        // may be the largest one it has.
        $query = $class::query();

        if ($byColumn) {
            $tenancy = app(Tenancy::class);
            $query->where((new $class)->qualifyColumn($tenancy->column()), $tenancy->current());
        }

        $query->chunkById(200, function ($rows) use ($attributes, $lookup, $dry, &$scanned, &$linked, &$records): void {
            foreach ($rows as $record) {
                $scanned++;
                $ids = [];

                foreach ($attributes as $attribute) {
                    $value = $record->getAttribute($attribute);
                    $html = is_string($value) ? $value : null;

                    // Both, because a body may be half old and half new: an
                    // article edited once since the upgrade carries ids on the
                    // pictures added then and bare URLs on the rest.
                    $ids = [...$ids, ...ContentMedia::idsIn($html), ...ContentMedia::idsByUrl($html, $lookup)];
                }

                $ids = array_values(array_unique($ids));

                if ($ids === []) {
                    continue;
                }

                $records++;
                $linked += count($ids);

                if (! $dry) {
                    $record->syncMedia($ids, MediaUsage::CONTENT);
                }
            }
        });

        $this->info(sprintf(
            '%s %d link(s) across %d of %d %s record(s).',
            $dry ? 'Would write' : 'Wrote',
            $linked,
            $records,
            $scanned,
            class_basename($class),
        ));

        // Said out loud: the difference is not a bug to chase, it is the rows
        // whose pictures were never in this library.
        if ($scanned > $records) {
            $this->line(sprintf('%d record(s) pointed at nothing the library holds.', $scanned - $records));
        }

        return self::SUCCESS;
    }

    /**
     * How a scan reads the host model under tenancy: false — as it is, because
     * it is unscoped or already tenant-scoped; true — filtered on its tenant
     * column; null — it cannot be told whose a record is.
     */
    private function filtersByTenantColumn(Model $instance): ?bool
    {
        $tenancy = app(Tenancy::class);

        if (! app(MediaTenancy::class)->scoped()
            || ($instance::hasGlobalScope(TenantScope::class) && $tenancy->scopes($instance))) {
            return false;
        }

        return Schema::hasColumn($instance->getTable(), $tenancy->column()) ? true : null;
    }
}
