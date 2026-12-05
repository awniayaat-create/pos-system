<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('warehouses', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('code', 8)->unique();
            $table->timestamps();
        });

        Schema::create('stock_locations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('warehouse_id')->nullable()->constrained();
            $table->string('name');
            // internal: real shelves that hold stock. The others are virtual ends of a move.
            $table->string('type', 16); // internal | supplier | customer | adjustment | scrap
            $table->timestamps();
        });

        // The ledger: every change of stock is a move. Never updated, never deleted.
        Schema::create('stock_moves', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->constrained();
            $table->foreignId('from_location_id')->constrained('stock_locations');
            $table->foreignId('to_location_id')->constrained('stock_locations');
            $table->decimal('quantity', 14, 3); // always positive
            $table->bigInteger('unit_cost')->default(0);
            $table->string('reference_type', 32)->nullable(); // pos_order, adjustment, ...
            $table->unsignedBigInteger('reference_id')->nullable();
            $table->string('reference', 64)->nullable();       // human readable (order number)
            $table->string('reason', 255)->nullable();
            $table->foreignId('user_id')->nullable()->constrained();
            $table->timestamp('done_at');
            $table->timestamps();
            $table->index(['product_id', 'done_at']);
            $table->index(['reference_type', 'reference_id']);
        });

        // Quantity on hand per product and internal location: a cache of the ledger,
        // updated in the same transaction as each move.
        Schema::create('stock_quants', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->constrained();
            $table->foreignId('location_id')->constrained('stock_locations');
            $table->decimal('quantity', 14, 3)->default(0);
            $table->timestamps();
            $table->unique(['product_id', 'location_id']);
        });

        $now = now();
        $wh = DB::table('warehouses')->insertGetId(['name' => 'المخزن الرئيسي', 'code' => 'WH', 'created_at' => $now, 'updated_at' => $now]);
        DB::table('stock_locations')->insert([
            ['warehouse_id' => $wh, 'name' => 'WH/Stock', 'type' => 'internal', 'created_at' => $now, 'updated_at' => $now],
            ['warehouse_id' => null, 'name' => 'Suppliers', 'type' => 'supplier', 'created_at' => $now, 'updated_at' => $now],
            ['warehouse_id' => null, 'name' => 'Customers', 'type' => 'customer', 'created_at' => $now, 'updated_at' => $now],
            ['warehouse_id' => null, 'name' => 'Inventory adjustment', 'type' => 'adjustment', 'created_at' => $now, 'updated_at' => $now],
            ['warehouse_id' => null, 'name' => 'Scrap', 'type' => 'scrap', 'created_at' => $now, 'updated_at' => $now],
        ]);
    }

    public function down(): void
    {
        Schema::dropIfExists('stock_quants');
        Schema::dropIfExists('stock_moves');
        Schema::dropIfExists('stock_locations');
        Schema::dropIfExists('warehouses');
    }
};
