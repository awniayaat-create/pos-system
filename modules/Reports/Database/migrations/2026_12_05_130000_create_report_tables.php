<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The Reports module's own read model, fed by OrderPaid. Dates and hours are in the
 * shop's local time (config pos.timezone) so "today" means the shop's day.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('report_orders', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('order_id')->unique();
            $table->date('local_date');
            $table->unsignedTinyInteger('local_hour');
            $table->unsignedTinyInteger('weekday'); // 0 = Sunday
            $table->unsignedBigInteger('config_id');
            $table->unsignedBigInteger('session_id');
            $table->unsignedBigInteger('user_id');
            $table->unsignedBigInteger('customer_id')->nullable();
            $table->boolean('is_refund')->default(false);
            $table->bigInteger('net');      // after discounts, before tax
            $table->bigInteger('tax');
            $table->bigInteger('discount');
            $table->bigInteger('total');    // what the customer paid
            $table->bigInteger('cost');
            $table->timestamp('ordered_at');
            $table->index(['local_date', 'config_id']);
        });

        Schema::create('report_sales_lines', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('order_id');
            $table->unsignedBigInteger('line_id')->unique();
            $table->date('local_date');
            $table->unsignedBigInteger('config_id');
            $table->unsignedBigInteger('user_id');
            $table->unsignedBigInteger('product_id');
            $table->string('product_name');
            $table->unsignedBigInteger('category_id')->nullable();
            $table->decimal('quantity', 14, 3);
            $table->bigInteger('gross');
            $table->bigInteger('discount');
            $table->bigInteger('net');
            $table->bigInteger('tax');
            $table->bigInteger('total');
            $table->bigInteger('cost');
            $table->boolean('is_refund')->default(false);
            $table->index(['local_date', 'product_id']);
            $table->index(['local_date', 'category_id']);
            $table->index('order_id');
        });

        Schema::create('report_sales_payments', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('order_id');
            $table->date('local_date');
            $table->unsignedBigInteger('config_id');
            $table->unsignedBigInteger('user_id');
            $table->unsignedBigInteger('method_id');
            $table->bigInteger('amount');
            $table->index(['local_date', 'method_id']);
            $table->index('order_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('report_sales_payments');
        Schema::dropIfExists('report_sales_lines');
        Schema::dropIfExists('report_orders');
    }
};
