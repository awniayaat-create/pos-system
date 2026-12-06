<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Tax by rate for the tax report. Filled from paid orders; `php artisan reports:rebuild` fills the past. */
    public function up(): void
    {
        Schema::create('report_sales_taxes', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('order_id');
            $table->date('local_date');
            $table->unsignedBigInteger('config_id');
            $table->unsignedBigInteger('tax_id')->nullable(); // null = sold without tax
            $table->string('tax_name');
            $table->bigInteger('base');
            $table->bigInteger('amount');
            $table->boolean('is_refund')->default(false);
            $table->index(['local_date', 'tax_id']);
            $table->index('order_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('report_sales_taxes');
    }
};
