<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Batches with an expiry date on a shelf. Sales take the one that expires first (FEFO).
        Schema::create('stock_lots', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('product_id');
            $table->foreignId('location_id')->constrained('stock_locations');
            $table->string('code', 40)->nullable();
            $table->date('expires_on')->nullable()->index();
            $table->decimal('quantity', 14, 3)->default(0);
            $table->timestamps();
            $table->index(['product_id', 'location_id']);
        });

        Schema::table('stock_picking_lines', function (Blueprint $table) {
            $table->string('lot_code', 40)->nullable();
            $table->date('expires_on')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('stock_picking_lines', fn (Blueprint $table) => $table->dropColumn(['lot_code', 'expires_on']));
        Schema::dropIfExists('stock_lots');
    }
};
