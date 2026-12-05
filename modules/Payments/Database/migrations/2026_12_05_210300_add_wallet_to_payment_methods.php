<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Wallets (Qi Card, ZainCash, FastPay, FIB): which one, the shop's QR for the customer to scan,
        // and whether the cashier must type the transfer's number.
        Schema::table('payment_methods', function (Blueprint $table) {
            $table->string('wallet', 20)->nullable()->after('currency');
            $table->string('merchant_qr', 500)->nullable()->after('wallet');
            $table->boolean('require_reference')->default(false)->after('merchant_qr');
        });
    }

    public function down(): void
    {
        Schema::table('payment_methods', fn (Blueprint $table) => $table->dropColumn(['wallet', 'merchant_qr', 'require_reference']));
    }
};
