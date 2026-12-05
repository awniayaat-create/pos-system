<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pos_orders', function (Blueprint $table) {
            $table->id();
            $table->uuid('client_uuid')->unique(); // made by the cashier screen: sending twice records once
            $table->foreignId('pos_session_id')->constrained();
            $table->foreignId('pos_config_id')->constrained();
            $table->string('number', 32)->index();
            $table->foreignId('user_id')->constrained(); // the cashier
            $table->unsignedBigInteger('customer_id')->nullable()->index(); // Customers module
            $table->string('state', 16)->default('paid'); // paid | invoiced
            $table->boolean('is_refund')->default(false);
            $table->foreignId('refunded_order_id')->nullable()->constrained('pos_orders');
            $table->decimal('order_discount_percent', 6, 3)->default(0);
            $table->bigInteger('subtotal');
            $table->bigInteger('tax_total');
            $table->bigInteger('discount_total');
            $table->bigInteger('rounding')->default(0);
            $table->bigInteger('total');
            $table->bigInteger('paid_total');
            $table->bigInteger('change')->default(0);
            $table->string('note', 500)->nullable();
            $table->json('flags')->nullable();     // price_mismatch, total_mismatch, ... for the manager
            $table->json('approvals')->nullable(); // who approved what
            $table->timestamp('ordered_at');       // the device's clock
            $table->timestamp('synced_at');        // the server's clock
            $table->timestamps();
            $table->index(['pos_session_id', 'is_refund']);
            $table->index('ordered_at');
        });

        Schema::create('pos_order_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('pos_order_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_id')->constrained();
            $table->string('name'); // as sold
            $table->decimal('quantity', 14, 3);
            $table->string('uom', 16)->default('unit');
            $table->bigInteger('unit_price');
            $table->boolean('price_overridden')->default(false);
            $table->decimal('discount_percent', 6, 3)->default(0);
            $table->bigInteger('gross');
            $table->bigInteger('discount');
            $table->bigInteger('subtotal');
            $table->bigInteger('tax');
            $table->bigInteger('total');
            $table->bigInteger('unit_cost')->default(0); // cost when sold, for profit reports
            $table->json('taxes')->nullable();
            $table->string('note', 255)->nullable();
            $table->foreignId('refunded_line_id')->nullable()->constrained('pos_order_lines');
            $table->timestamps();
            $table->index('product_id');
        });

        Schema::create('pos_payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('pos_order_id')->constrained()->cascadeOnDelete();
            $table->foreignId('pos_session_id')->constrained();
            $table->foreignId('payment_method_id')->constrained();
            $table->bigInteger('amount');   // kept (cash: net of change)
            $table->bigInteger('tendered'); // handed over by the customer
            $table->string('reference', 120)->nullable();
            $table->timestamp('paid_at');
            $table->timestamps();
            $table->index(['pos_session_id', 'payment_method_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pos_payments');
        Schema::dropIfExists('pos_order_lines');
        Schema::dropIfExists('pos_orders');
    }
};
