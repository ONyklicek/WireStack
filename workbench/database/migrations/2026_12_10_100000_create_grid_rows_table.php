<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The wide editable grid behind /previews/table-performance-grid: twenty
 * editable columns a row, enough rows (500) that what one keystroke costs the
 * browser grows with the page.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('grid_rows', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->string('note')->nullable();

            for ($i = 1; $i <= 8; $i++) {
                $table->string(sprintf('c%02d', $i))->nullable();
            }

            $table->unsignedInteger('qty')->default(0);
            $table->unsignedInteger('amount')->default(0);
            $table->unsignedInteger('cost')->default(0);
            $table->date('issued_at')->nullable();
            $table->string('status');
            $table->string('priority');
            $table->string('category');
            $table->string('region');
            $table->boolean('active')->default(false);
            $table->boolean('verified')->default(false);
            $table->boolean('archived')->default(false);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('grid_rows');
    }
};
