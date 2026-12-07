<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Pay terms of each user who works in the shop.
        Schema::create('staff_profiles', function (Blueprint $table) {
            $table->unsignedBigInteger('user_id')->primary();
            $table->decimal('commission_percent', 5, 2)->default(0); // of their net sales
            $table->bigInteger('monthly_salary')->default(0);
            $table->string('phone', 30)->nullable();
            $table->timestamps();
        });

        // Clock in / out with the PIN at the cashier screen.
        Schema::create('attendance_entries', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id')->index();
            $table->timestamp('clock_in_at')->index();
            $table->timestamp('clock_out_at')->nullable();
            $table->unsignedInteger('minutes')->nullable();
            $table->string('source', 12)->default('pos'); // pos | manager
            $table->string('note', 200)->nullable();
            $table->unsignedBigInteger('edited_by')->nullable();
            $table->timestamps();
        });

        // What each seller earned on each order (negative on refunds), kept when the order is paid.
        Schema::create('staff_commissions', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('order_id')->unique();
            $table->unsignedBigInteger('user_id')->index();
            $table->date('local_date')->index();
            $table->bigInteger('base');   // net sales of the order, before tax
            $table->decimal('percent', 5, 2);
            $table->bigInteger('amount');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('staff_commissions');
        Schema::dropIfExists('attendance_entries');
        Schema::dropIfExists('staff_profiles');
    }
};
