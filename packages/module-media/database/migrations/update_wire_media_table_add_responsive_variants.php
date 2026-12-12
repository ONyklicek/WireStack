<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Guarded for the same reason as the migrations beside it: this may be
        // applied twice against one database.
        $media = (string) config('wire-module-media.table', 'wire_media');

        if (Schema::hasColumn($media, 'responsive_variants')) {
            return;
        }

        Schema::table($media, function (Blueprint $table) {
            // The copies a width srcset offers, by width: `{"640": "thumbnails/x-640w.webp"}`.
            //
            // A column of its own rather than more names in `thumb_variants`,
            // whose order is what the `1x`/`2x` srcset reads "the next size up"
            // from. Null until `thumbnails.responsive` lists a width, so a
            // library that never configures one never writes it.
            $table->json('responsive_variants')->nullable()->after('thumb_variants');
        });
    }

    public function down(): void
    {
        Schema::table((string) config('wire-module-media.table', 'wire_media'), function (Blueprint $table) {
            $table->dropColumn('responsive_variants');
        });
    }
};
