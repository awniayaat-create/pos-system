<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('customers', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('phone', 40)->nullable()->index();
            $table->string('email')->nullable();
            $table->string('address')->nullable();
            $table->string('tax_id', 60)->nullable();
            $table->boolean('allow_credit')->default(false);
            $table->bigInteger('credit_limit')->default(0); // minor units; 0 = no limit when credit is allowed
            $table->bigInteger('balance')->default(0);      // cache of the ledger: what the customer owes
            $table->text('notes')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->softDeletes();
        });

        // Every change of what a customer owes. Rows are never edited; balance is the running sum.
        Schema::create('customer_ledger', function (Blueprint $table) {
            $table->id();
            $table->foreignId('customer_id')->constrained()->cascadeOnDelete();
            $table->string('type', 20); // sale, refund, payment, adjustment, opening
            $table->bigInteger('amount');        // + the customer owes more, − less
            $table->bigInteger('balance_after');
            $table->unsignedBigInteger('pos_order_id')->nullable()->index();
            $table->string('reference')->nullable();
            $table->unsignedBigInteger('pos_session_id')->nullable();
            $table->unsignedBigInteger('payment_method_id')->nullable();
            $table->uuid('client_uuid')->nullable()->unique();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('note')->nullable();
            $table->timestamp('created_at')->useCurrent();
            $table->index(['customer_id', 'id']);
        });

        // Selling "on account" needs a credit payment method.
        if (! DB::table('payment_methods')->where('type', 'credit')->exists()) {
            DB::table('payment_methods')->insert(['name' => 'آجل', 'type' => 'credit', 'is_active' => true, 'sort' => 50, 'created_at' => now(), 'updated_at' => now()]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('customer_ledger');
        Schema::dropIfExists('customers');
    }
};
