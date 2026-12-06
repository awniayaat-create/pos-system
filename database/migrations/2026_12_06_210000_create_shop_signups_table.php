<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Shops that asked for Nuqta POS on the vendor's sign-up page, and the codes issued to them. */
    public function up(): void
    {
        Schema::create('shop_signups', function (Blueprint $table) {
            $table->id();
            $table->string('shop');
            $table->string('owner');
            $table->string('phone', 32);
            $table->string('city', 80)->nullable();
            $table->string('email')->nullable();
            $table->string('business', 20);      // shop, market, restaurant, cafe, other
            $table->string('plan', 20);
            $table->unsignedSmallInteger('branches')->default(1);
            $table->string('status', 20)->default('new'); // new, contacted, active, rejected
            $table->text('notes')->nullable();
            $table->text('code')->nullable();      // the last code issued
            $table->date('code_until')->nullable();
            $table->string('ip', 45)->nullable();
            $table->timestamps();
            $table->index(['status', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('shop_signups');
    }
};
