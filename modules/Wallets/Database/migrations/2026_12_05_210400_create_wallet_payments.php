<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Payment requests sent to a wallet's gateway (ZainCash) while the customer pays on their phone.
        Schema::create('wallet_payments', function (Blueprint $table) {
            $table->id();
            $table->string('provider', 20);
            $table->string('external_id', 64)->nullable()->index();
            $table->uuid('order_uid')->index(); // the cashier's order tab
            $table->bigInteger('amount');
            $table->string('status', 10)->default('pending'); // pending | paid | failed
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamps();
        });

        // The wallets Iraqi shops take most, ready to switch on.
        if (! DB::table('payment_methods')->where('type', 'transfer')->exists()) {
            DB::table('payment_methods')->insert([
                ['name' => 'Qi Card', 'type' => 'transfer', 'wallet' => 'qicard', 'require_reference' => true, 'is_active' => true, 'sort' => 20, 'created_at' => now(), 'updated_at' => now()],
                ['name' => 'زين كاش', 'type' => 'transfer', 'wallet' => 'zaincash', 'require_reference' => true, 'is_active' => true, 'sort' => 21, 'created_at' => now(), 'updated_at' => now()],
            ]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('wallet_payments');
    }
};
