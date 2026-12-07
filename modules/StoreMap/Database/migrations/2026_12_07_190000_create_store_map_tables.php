<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The shop's layout: areas (sales floor, back store), the fixtures in them
 * (shelves, fridges, tables, pallets, checkouts) on a grid, and slots: which
 * product sits on which level and position of a fixture.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('store_areas', function (Blueprint $table) {
            $table->id();
            $table->string('name', 80);
            $table->unsignedSmallInteger('cols')->default(30);
            $table->unsignedSmallInteger('rows')->default(20);
            $table->unsignedInteger('sort')->default(0);
            $table->timestamps();
        });

        Schema::create('store_fixtures', function (Blueprint $table) {
            $table->id();
            $table->foreignId('area_id')->constrained('store_areas')->cascadeOnDelete();
            $table->string('code', 20); // what staff call it: A3, Fridge 2
            $table->string('kind', 12)->default('shelf'); // shelf | wall | fridge | freezer | table | pallet | checkout | entrance
            $table->unsignedSmallInteger('x')->default(0);
            $table->unsignedSmallInteger('y')->default(0);
            $table->unsignedSmallInteger('w')->default(4);
            $table->unsignedSmallInteger('h')->default(1);
            $table->unsignedSmallInteger('rotation')->default(0); // 0 | 90 | 180 | 270: the side products face
            $table->unsignedTinyInteger('levels')->default(4);
            $table->unsignedTinyInteger('bays')->default(0); // positions per level; 0 = two per grid cell
            $table->timestamps();
        });

        Schema::create('store_slots', function (Blueprint $table) {
            $table->id();
            $table->foreignId('fixture_id')->constrained('store_fixtures')->cascadeOnDelete();
            $table->unsignedBigInteger('product_id')->index();
            $table->unsignedTinyInteger('level'); // 1 = bottom
            $table->unsignedTinyInteger('position'); // 1 = inline start of the fixture's front
            $table->decimal('min_quantity', 12, 3)->nullable(); // below this the shelf needs filling
            $table->timestamps();
            $table->unique(['fixture_id', 'level', 'position']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('store_slots');
        Schema::dropIfExists('store_fixtures');
        Schema::dropIfExists('store_areas');
    }
};
