<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use NyonCode\WireModuleMedia\Support\MediableKeys;

/*
 * Opt-in: records keyed by a ULID or a UUID may use media.
 *
 * `wire_mediables.mediable_id` was created by `morphs()`, an unsigned big
 * integer, which holds an auto-incrementing key and nothing else — a model
 * using `HasUlids` or `HasUuids` cannot be written into it. This widens the
 * column to a string long enough for a UUID (36), which holds a ULID (26) and
 * an integer key just as well, so the records an application already has keep
 * their links.
 *
 * Not part of the module's own migrations, because changing a column on a
 * table that may hold millions of rows is the application's decision to make:
 * it is published under its own tag and run like any other migration. Both
 * indexes that cover the column — the morph index and the one-file-once unique
 * — are kept; every supported database rebuilds them with the column.
 */
return new class extends Migration
{
    public function up(): void
    {
        // Guarded, so publishing it again and migrating changes nothing.
        if (! Schema::hasTable('wire_mediables') || MediableKeys::holdsStrings(Schema::getColumnType('wire_mediables', 'mediable_id'))) {
            return;
        }

        Schema::table('wire_mediables', function (Blueprint $table) {
            $table->string('mediable_id', 36)->change();
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('wire_mediables') || ! MediableKeys::holdsStrings(Schema::getColumnType('wire_mediables', 'mediable_id'))) {
            return;
        }

        // A ULID or a UUID has nowhere to go in an integer column. Refused
        // rather than truncated, because the rows it would destroy are the
        // links nobody can recreate by hand.
        $strings = DB::table('wire_mediables')
            ->select('mediable_id')
            ->distinct()
            ->cursor()
            ->first(static fn (object $row): bool => ! ctype_digit((string) $row->mediable_id));

        if ($strings !== null) {
            throw new RuntimeException(sprintf(
                'wire_mediables holds a link to a record keyed by "%s", which an integer column cannot hold. Detach the media of every ULID- or UUID-keyed record first.',
                $strings->mediable_id,
            ));
        }

        Schema::table('wire_mediables', function (Blueprint $table) {
            $table->unsignedBigInteger('mediable_id')->change();
        });
    }
};
