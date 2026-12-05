<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Points: a ledger of moves; the balance per customer is a cache kept in the same transaction.
        Schema::create('loyalty_accounts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('customer_id')->unique()->constrained()->cascadeOnDelete();
            $table->bigInteger('points')->default(0);
            $table->bigInteger('earned_total')->default(0);
            $table->timestamps();
        });
        Schema::create('loyalty_moves', function (Blueprint $table) {
            $table->id();
            $table->foreignId('customer_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('pos_order_id')->nullable()->index();
            $table->bigInteger('points');
            $table->string('reason', 16); // earn | unearn (refund of a sale) | spend | refund (points given back) | adjust
            $table->string('note')->nullable();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamp('created_at')->useCurrent();
            $table->index(['customer_id', 'id']);
        });

        Schema::create('gift_cards', function (Blueprint $table) {
            $table->id();
            $table->string('code', 32)->unique();
            $table->bigInteger('initial_amount');
            $table->bigInteger('balance');
            $table->foreignId('customer_id')->nullable()->constrained()->nullOnDelete();
            $table->date('expires_on')->nullable();
            $table->boolean('is_active')->default(true);
            $table->string('note')->nullable();
            $table->foreignId('issued_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
        Schema::create('gift_card_moves', function (Blueprint $table) {
            $table->id();
            $table->foreignId('gift_card_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('pos_order_id')->nullable()->index();
            $table->bigInteger('amount'); // + adds to the balance, - spends it
            $table->string('reason', 16); // issue | spend | refund | adjust
            $table->string('note')->nullable();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamp('created_at')->useCurrent();
        });

        // The two ways to pay this module adds; registers that list their methods get them from the back office.
        foreach ([['بطاقة هدية', 'voucher', 60], ['نقاط الولاء', 'points', 70]] as [$name, $type, $sort]) {
            if (! DB::table('payment_methods')->where('type', $type)->exists()) {
                DB::table('payment_methods')->insert(['name' => $name, 'type' => $type, 'is_active' => true, 'sort' => $sort, 'created_at' => now(), 'updated_at' => now()]);
            }
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('gift_card_moves');
        Schema::dropIfExists('gift_cards');
        Schema::dropIfExists('loyalty_moves');
        Schema::dropIfExists('loyalty_accounts');
    }
};
