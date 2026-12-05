<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('stock_locations', function (Blueprint $table) {
            $table->boolean('is_active')->default(true);
        });

        Schema::create('suppliers', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('phone', 40)->nullable();
            $table->string('address')->nullable();
            $table->text('notes')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        // Receipts from suppliers and transfers between locations: drafts until validated.
        Schema::create('stock_pickings', function (Blueprint $table) {
            $table->id();
            $table->string('number', 32)->unique();
            $table->string('type', 16); // receipt | transfer
            $table->string('state', 16)->default('draft'); // draft | done | cancelled
            $table->foreignId('supplier_id')->nullable()->constrained();
            $table->foreignId('from_location_id')->constrained('stock_locations');
            $table->foreignId('to_location_id')->constrained('stock_locations');
            $table->string('reference', 64)->nullable(); // supplier invoice number
            $table->text('note')->nullable();
            $table->foreignId('user_id')->nullable()->constrained();
            $table->foreignId('validated_by')->nullable()->constrained('users');
            $table->timestamp('done_at')->nullable();
            $table->timestamps();
        });

        Schema::create('stock_picking_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('stock_picking_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_id')->constrained();
            $table->decimal('quantity', 14, 3);
            $table->bigInteger('unit_cost')->default(0);
        });

        // Counting a location: expected quantities frozen at the start, counted ones typed in.
        Schema::create('stock_counts', function (Blueprint $table) {
            $table->id();
            $table->string('number', 32)->unique();
            $table->foreignId('location_id')->constrained('stock_locations');
            $table->string('state', 16)->default('draft'); // draft | done | cancelled
            $table->string('note')->nullable();
            $table->foreignId('user_id')->nullable()->constrained();
            $table->foreignId('validated_by')->nullable()->constrained('users');
            $table->timestamp('done_at')->nullable();
            $table->timestamps();
        });

        Schema::create('stock_count_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('stock_count_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_id')->constrained();
            $table->decimal('expected', 14, 3);
            $table->decimal('counted', 14, 3)->nullable();
            $table->unique(['stock_count_id', 'product_id']);
        });

        // Order more when stock drops below this.
        Schema::create('stock_reorder_rules', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->constrained();
            $table->foreignId('location_id')->constrained('stock_locations');
            $table->decimal('min_quantity', 14, 3);
            $table->decimal('max_quantity', 14, 3)->nullable();
            $table->timestamps();
            $table->unique(['product_id', 'location_id']);
        });

        // Which shelf each register sells from (default: the first internal location).
        Schema::create('stock_register_locations', function (Blueprint $table) {
            $table->unsignedBigInteger('pos_config_id')->primary();
            $table->foreignId('location_id')->constrained('stock_locations');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('stock_register_locations');
        Schema::dropIfExists('stock_reorder_rules');
        Schema::dropIfExists('stock_count_lines');
        Schema::dropIfExists('stock_counts');
        Schema::dropIfExists('stock_picking_lines');
        Schema::dropIfExists('stock_pickings');
        Schema::dropIfExists('suppliers');
        Schema::table('stock_locations', fn (Blueprint $table) => $table->dropColumn('is_active'));
    }
};
