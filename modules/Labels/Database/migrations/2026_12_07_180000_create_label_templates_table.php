<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Labels\Support\LabelDesign;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('label_templates', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('media', 8)->default('roll'); // roll (label printer) | sheet (A4 stickers)
            $table->decimal('width_mm', 6, 2);
            $table->decimal('height_mm', 6, 2);
            $table->decimal('gap_mm', 5, 2)->default(2);
            $table->unsignedSmallInteger('columns')->default(1);
            $table->unsignedSmallInteger('rows')->default(1);
            $table->decimal('margin_top_mm', 5, 2)->default(0);
            $table->decimal('margin_start_mm', 5, 2)->default(0);
            $table->decimal('spacing_x_mm', 5, 2)->default(0);
            $table->decimal('spacing_y_mm', 5, 2)->default(0);
            $table->string('printer', 40)->nullable(); // a bridge printer name; empty = the browser's print dialog
            $table->boolean('is_default')->default(false);
            $table->json('design');
            $table->timestamps();
        });

        foreach (LabelDesign::presets() as $preset) {
            DB::table('label_templates')->insert(['design' => json_encode($preset['design'])] + $preset + ['created_at' => now(), 'updated_at' => now()]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('label_templates');
    }
};
