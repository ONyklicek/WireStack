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
        // applied twice against one database. Each column on its own, so a
        // half-applied run is finished rather than refused.
        $media = (string) config('wire-module-media.table', 'wire_media');

        Schema::table($media, function (Blueprint $table) use ($media) {
            // Where the picture must survive a crop, as fractions of its width
            // and height: `0.5, 0.5` is the centre. Null until somebody sets
            // one, and a crop of a row with none is cut around the centre.
            if (! Schema::hasColumn($media, 'focal_x')) {
                $table->float('focal_x')->nullable();
            }

            if (! Schema::hasColumn($media, 'focal_y')) {
                $table->float('focal_y')->nullable();
            }

            // The AVIF twins of the WebP copies, by the same keys:
            // `{"tile": "thumbnails/x.avif", "640w": "thumbnails/x-640w.avif"}`.
            // Null until `thumbnails.avif` is on and the server can encode it.
            if (! Schema::hasColumn($media, 'avif_variants')) {
                $table->json('avif_variants')->nullable();
            }
        });
    }

    public function down(): void
    {
        Schema::table((string) config('wire-module-media.table', 'wire_media'), function (Blueprint $table) {
            $table->dropColumn(['focal_x', 'focal_y', 'avif_variants']);
        });
    }
};
