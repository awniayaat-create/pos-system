<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('product_categories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('parent_id')->nullable()->constrained('product_categories')->nullOnDelete();
            $table->string('name');
            $table->string('name_alt')->nullable(); // the name in the other language
            $table->string('color', 7)->nullable();
            $table->unsignedInteger('sort')->default(0);
            $table->boolean('pos_visible')->default(true);
            $table->timestamps();
        });

        Schema::create('taxes', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('type', 16)->default('percent'); // percent | fixed
            // percent: the rate ("15", "7.5"); fixed: minor units per unit sold.
            $table->decimal('amount', 12, 4);
            $table->boolean('price_include')->default(false);
            $table->unsignedInteger('sequence')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('products', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('name_alt')->nullable();
            $table->string('sku', 64)->nullable()->unique();
            $table->foreignId('category_id')->nullable()->constrained('product_categories')->nullOnDelete();
            $table->string('type', 16)->default('stockable'); // stockable | consumable | service
            $table->string('uom', 16)->default('unit');       // unit | kg | g | l | m
            $table->bigInteger('price')->default(0);           // minor units, as shown to the customer
            $table->bigInteger('cost')->default(0);            // minor units, average cost
            $table->string('image_path')->nullable();
            $table->string('color', 7)->nullable();
            $table->boolean('is_active')->default(true);
            $table->boolean('pos_visible')->default(true);
            $table->boolean('weighable')->default(false);      // sold by weight from a scale
            $table->unsignedInteger('sort')->default(0);
            $table->timestamps();
            $table->softDeletes();
            $table->index(['is_active', 'pos_visible']);
        });

        Schema::create('product_barcodes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->string('barcode', 64)->unique();
            // A carton barcode sells 24 units at once.
            $table->decimal('quantity', 12, 3)->default(1);
            $table->timestamps();
        });

        Schema::create('product_tax', function (Blueprint $table) {
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->foreignId('tax_id')->constrained()->cascadeOnDelete();
            $table->primary(['product_id', 'tax_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('product_tax');
        Schema::dropIfExists('product_barcodes');
        Schema::dropIfExists('products');
        Schema::dropIfExists('taxes');
        Schema::dropIfExists('product_categories');
    }
};
