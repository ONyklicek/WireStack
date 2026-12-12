<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The editable grid behind the row-scoped saves preview: a text, a number, a
 * select, a toggle and a checkbox per row, so every editable cell type has a
 * column of its own to write through.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('grid_lines', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->unsignedInteger('amount')->default(0);
            $table->string('status');
            $table->boolean('approved')->default(false);
            $table->boolean('paid')->default(false);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('grid_lines');
    }
};
