<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // A schedule over part of what a customer owes (the debt itself is on the customer's ledger).
        Schema::create('installment_plans', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('customer_id')->index();
            $table->string('title');                 // what was bought: "iPhone 15, invoice C01-0042"
            $table->bigInteger('total');
            $table->unsignedSmallInteger('count');
            $table->string('frequency', 10);         // monthly | weekly
            $table->date('starts_on');
            $table->string('status', 10)->default('active'); // active | done | cancelled
            $table->string('note')->nullable();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('installment_dues', function (Blueprint $table) {
            $table->id();
            $table->foreignId('installment_plan_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('seq');
            $table->date('due_on');
            $table->bigInteger('amount');
            $table->bigInteger('paid')->default(0);
            $table->timestamp('paid_at')->nullable(); // when it was paid in full
            $table->index(['due_on', 'paid_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('installment_dues');
        Schema::dropIfExists('installment_plans');
    }
};
