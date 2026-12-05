<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // What a dish (or a sauce, a dough) is made of.
        Schema::create('recipes', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('product_id')->unique(); // Catalog
            $table->decimal('yield', 14, 3)->default(1);       // the lines make this many units
            $table->string('note', 500)->nullable();
            $table->timestamps();
        });

        Schema::create('recipe_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('recipe_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('component_id')->index(); // Catalog product, in its own unit (kg, l, unit)
            $table->decimal('quantity', 14, 4);
            $table->decimal('waste_percent', 5, 2)->default(0);  // trimmings, peel: bought but not served
            $table->timestamps();
        });

        // Central kitchen batches and thrown away stock, for the food cost report.
        Schema::create('kitchen_batches', function (Blueprint $table) {
            $table->id();
            $table->string('kind', 12);                          // production | waste
            $table->unsignedBigInteger('product_id')->index();
            $table->decimal('quantity', 14, 3);
            $table->bigInteger('cost');                          // whole batch, or the value thrown away
            $table->unsignedBigInteger('location_id')->nullable();
            $table->string('reason', 190)->nullable();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamps();
            $table->index(['kind', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('kitchen_batches');
        Schema::dropIfExists('recipe_lines');
        Schema::dropIfExists('recipes');
    }
};
