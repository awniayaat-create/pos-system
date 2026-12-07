<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // A combo is a product ("Shawarma meal") with groups to pick from: one item per group.
        Schema::create('combo_groups', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('product_id')->index(); // the combo product, which sets the price
            $table->string('name', 80);                        // "Sandwich", "Side", "Drink"
            $table->unsignedSmallInteger('sort')->default(0);
            $table->timestamps();
        });

        Schema::create('combo_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('combo_group_id')->constrained('combo_groups')->cascadeOnDelete();
            $table->unsignedBigInteger('product_id');
            $table->bigInteger('extra_price')->default(0); // a bigger drink costs more
            $table->unsignedSmallInteger('sort')->default(0);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('combo_items');
        Schema::dropIfExists('combo_groups');
    }
};
