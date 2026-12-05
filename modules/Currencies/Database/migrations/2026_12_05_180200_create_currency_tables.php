<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Every rate the manager set, newest wins: local major units for one foreign major unit (1 USD = 1310 IQD).
        Schema::create('exchange_rates', function (Blueprint $table) {
            $table->id();
            $table->string('currency', 3);
            $table->decimal('rate', 18, 6);
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('note')->nullable();
            $table->timestamp('created_at')->nullable();
            $table->index(['currency', 'id']);
        });

        // Products priced in dollars: their local price follows the rate.
        Schema::create('foreign_prices', function (Blueprint $table) {
            $table->unsignedBigInteger('product_id')->primary();
            $table->string('currency', 3);
            $table->bigInteger('amount'); // the currency's minor units (cents)
            $table->timestamps();
        });

        if (! DB::table('payment_methods')->where('type', 'foreign_cash')->exists()) {
            DB::table('payment_methods')->insert([
                'name' => 'دولار نقداً', 'type' => 'foreign_cash', 'currency' => 'USD', 'is_active' => true,
                'sort' => (int) DB::table('payment_methods')->max('sort') + 1, 'created_at' => now(), 'updated_at' => now(),
            ]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('foreign_prices');
        Schema::dropIfExists('exchange_rates');
    }
};
