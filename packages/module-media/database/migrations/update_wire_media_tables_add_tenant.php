<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Database\Schema\ColumnDefinition;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // The column every tenant-owned model is constrained on, so the media
        // tables answer to the same name as the application's own.
        $column = (string) config('wire-core.tenancy.column', 'tenant_id');
        $media = (string) config('wire-module-media.table', 'wire_media');
        $folders = (string) config('wire-module-media.folders_table', 'wire_media_folders');

        foreach ([$media, $folders] as $table) {
            // Guarded like the other column migrations: this may be applied
            // twice against one database.
            if (Schema::hasColumn($table, $column)) {
                continue;
            }

            Schema::table($table, function (Blueprint $blueprint) use ($column) {
                // Nullable, because every row already in the library was written
                // before there was a tenant to write. An application without
                // tenancy never fills it and never reads it; one with tenancy
                // assigns those rows once (docs/modules/media.md § Tenancy).
                $this->tenantColumn($blueprint, $column)->nullable();

                $blueprint->index($column);
            });
        }

        // Two companies may each have a folder called "Invoices". The path was
        // unique across the whole library, which made the second one a database
        // error — and told its creator that somebody, somewhere, already had it.
        if (Schema::hasIndex($folders, $folders.'_path_unique')) {
            Schema::table($folders, function (Blueprint $blueprint) use ($column) {
                $blueprint->dropUnique(['path']);
                $blueprint->unique([$column, 'path']);
            });
        }
    }

    public function down(): void
    {
        $column = (string) config('wire-core.tenancy.column', 'tenant_id');
        $media = (string) config('wire-module-media.table', 'wire_media');
        $folders = (string) config('wire-module-media.folders_table', 'wire_media_folders');

        if (Schema::hasIndex($folders, $folders.'_'.$column.'_path_unique')) {
            Schema::table($folders, function (Blueprint $blueprint) use ($column) {
                $blueprint->dropUnique([$column, 'path']);
                $blueprint->unique('path');
            });
        }

        foreach ([$media, $folders] as $table) {
            if (Schema::hasColumn($table, $column)) {
                Schema::table($table, function (Blueprint $blueprint) use ($column) {
                    $blueprint->dropIndex([$column]);
                    $blueprint->dropColumn($column);
                });
            }
        }
    }

    /**
     * The tenant model's own key type: an integer key is a big integer here,
     * anything else — a UUID, a ULID, a slug a resolver answers with, or no
     * tenant model named at all — a string, which holds either.
     */
    private function tenantColumn(Blueprint $blueprint, string $column): ColumnDefinition
    {
        $model = config('wire-core.tenancy.model');

        if (is_string($model) && is_a($model, Model::class, true)) {
            if ((new $model)->getKeyType() === 'int') {
                return $blueprint->unsignedBigInteger($column);
            }
        }

        return $blueprint->string($column);
    }
};
