<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // A price list: retail, wholesale (جملة), delivery apps… Rules pick a price per product.
        Schema::create('pricelists', function (Blueprint $table) {
            $table->id();
            $table->string('name', 80);
            $table->boolean('is_default')->default(false); // used when the customer and order type name none
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('pricelist_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('pricelist_id')->constrained('pricelists')->cascadeOnDelete();
            // One product (or its variants), a category, or everything when both are empty.
            $table->unsignedBigInteger('product_id')->nullable()->index();
            $table->unsignedBigInteger('category_id')->nullable();
            $table->decimal('min_quantity', 12, 3)->default(0);
            $table->string('type', 10); // fixed | percent
            $table->bigInteger('fixed_price')->default(0);
            $table->decimal('percent', 6, 2)->default(0); // off the catalog price; negative adds to it
            $table->timestamps();
        });

        Schema::create('pricelist_customer', function (Blueprint $table) {
            $table->unsignedBigInteger('customer_id')->primary();
            $table->foreignId('pricelist_id')->constrained('pricelists')->cascadeOnDelete();
        });

        // Dine-in, takeaway, delivery: each may have its own price list and a service charge.
        Schema::create('order_types', function (Blueprint $table) {
            $table->id();
            $table->string('name', 60);
            $table->string('icon', 40)->nullable();
            $table->decimal('service_percent', 5, 2)->default(0);
            $table->foreignId('pricelist_id')->nullable()->constrained('pricelists')->nullOnDelete();
            $table->unsignedSmallInteger('sort')->default(0);
            $table->boolean('is_default')->default(false);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('order_types');
        Schema::dropIfExists('pricelist_customer');
        Schema::dropIfExists('pricelist_items');
        Schema::dropIfExists('pricelists');
    }
};
