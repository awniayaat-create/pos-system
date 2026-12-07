<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Products sold one unit at a time with a serial or IMEI (phones, electronics), and their warranty.
        Schema::create('serial_products', function (Blueprint $table) {
            $table->unsignedBigInteger('product_id')->primary();
            $table->unsignedSmallInteger('warranty_months')->default(0);
            $table->timestamps();
        });

        // Every unit: received into stock, sold (with its order and warranty), or returned.
        Schema::create('serial_numbers', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('product_id')->index();
            $table->string('serial', 64);
            $table->string('status', 12)->default('in_stock'); // in_stock | sold | returned
            $table->unsignedBigInteger('order_id')->nullable()->index();
            $table->string('order_number', 40)->nullable();
            $table->unsignedBigInteger('customer_id')->nullable()->index();
            $table->timestamp('sold_at')->nullable();
            $table->date('warranty_until')->nullable();
            $table->string('note', 200)->nullable();
            $table->timestamps();
            $table->unique(['product_id', 'serial']);
            $table->index('serial');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('serial_numbers');
        Schema::dropIfExists('serial_products');
    }
};
