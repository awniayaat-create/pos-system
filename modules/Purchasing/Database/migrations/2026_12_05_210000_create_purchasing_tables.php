<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // What we ask a supplier for: draft → sent → received (or cancelled).
        Schema::create('purchase_orders', function (Blueprint $table) {
            $table->id();
            $table->string('number', 20)->unique();
            $table->unsignedBigInteger('supplier_id')->index(); // Inventory
            $table->string('state', 12)->default('draft')->index();
            $table->unsignedBigInteger('location_id')->nullable(); // shelf the goods go to
            $table->date('expected_on')->nullable();
            $table->string('note', 500)->nullable();
            $table->bigInteger('total')->default(0);
            $table->string('receipt_number', 20)->nullable(); // the goods receipt in Inventory
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamp('sent_at')->nullable();
            $table->timestamp('received_at')->nullable();
            $table->timestamps();
        });

        Schema::create('purchase_order_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('purchase_order_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('product_id')->index(); // Catalog
            $table->decimal('quantity', 14, 3);
            $table->decimal('received_quantity', 14, 3)->default(0);
            $table->bigInteger('unit_cost')->default(0);
            $table->timestamps();
        });

        // What we owe: one bill per received order (or typed in by hand), paid in parts.
        Schema::create('supplier_bills', function (Blueprint $table) {
            $table->id();
            $table->string('number', 20)->unique();
            $table->unsignedBigInteger('supplier_id')->index();
            $table->foreignId('purchase_order_id')->nullable()->constrained()->nullOnDelete();
            $table->string('supplier_reference', 64)->nullable(); // their invoice number
            $table->bigInteger('total');
            $table->bigInteger('paid')->default(0);
            $table->date('bill_date');
            $table->date('due_on')->index();
            $table->string('state', 10)->default('open')->index(); // open | paid
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('supplier_payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('supplier_bill_id')->constrained()->cascadeOnDelete();
            $table->bigInteger('amount');
            $table->string('method', 12); // cash | bank | wallet
            $table->string('reference', 64)->nullable();
            $table->date('paid_on');
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('supplier_payments');
        Schema::dropIfExists('supplier_bills');
        Schema::dropIfExists('purchase_order_lines');
        Schema::dropIfExists('purchase_orders');
    }
};
