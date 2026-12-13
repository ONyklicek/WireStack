<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Schema;

/*
 * Every migration this module ships rolls back, and comes back up again — the
 * `migrate:refresh` an application runs in development. `derived_from_id`'s
 * rollback dropped the foreign key and the column but left the index `up()`
 * added beside them, and SQLite refused to rebuild the table around an index
 * on a column that was gone.
 */

/** @return list<object> The module's migrations, in the order they run. */
function mediaMigrations(): array
{
    $files = glob(__DIR__.'/../../database/migrations/*.php') ?: [];
    sort($files);

    return array_map(static fn (string $file): object => include $file, $files);
}

it('rolls every migration back and applies it again', function () {
    $migrations = mediaMigrations();
    $media = (string) config('wire-module-media.table', 'wire_media');

    foreach ($migrations as $migration) {
        $migration->up();
    }

    expect(Schema::hasColumn($media, 'derived_from_id'))->toBeTrue()
        ->and(Schema::hasIndex($media, $media.'_derived_from_id_index'))->toBeTrue();

    foreach (array_reverse($migrations) as $migration) {
        $migration->down();
    }

    expect(Schema::hasTable($media))->toBeFalse();

    foreach ($migrations as $migration) {
        $migration->up();
    }

    expect(Schema::hasColumn($media, 'derived_from_id'))->toBeTrue()
        ->and(Schema::hasColumn($media, 'focal_x'))->toBeTrue();
});

it('takes derived_from_id out with its index and its key, and leaves the table', function () {
    $migrations = mediaMigrations();
    $media = (string) config('wire-module-media.table', 'wire_media');

    foreach ($migrations as $migration) {
        $migration->up();
    }

    $derivedFrom = collect($migrations)->first(
        static fn (object $migration): bool => str_contains((new ReflectionObject($migration))->getFileName(), 'add_derived_from'),
    );

    $derivedFrom->down();

    expect(Schema::hasColumn($media, 'derived_from_id'))->toBeFalse()
        ->and(Schema::hasIndex($media, $media.'_derived_from_id_index'))->toBeFalse()
        ->and(collect(Schema::getForeignKeys($media))->pluck('columns')->flatten()->all())->not->toContain('derived_from_id')
        ->and(Schema::hasColumn($media, 'folder_id'))->toBeTrue();
});
