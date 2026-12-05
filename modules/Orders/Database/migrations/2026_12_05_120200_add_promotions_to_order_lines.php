<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('pos_order_lines', function (Blueprint $table) {
            $table->bigInteger('discount_amount')->default(0)->after('discount_percent'); // fixed discount (promotions)
            $table->unsignedBigInteger('promotion_id')->nullable()->after('discount_amount')->index(); // Promotions module
        });
    }

    public function down(): void
    {
        Schema::table('pos_order_lines', function (Blueprint $table) {
            $table->dropIndex(['promotion_id']);
            $table->dropColumn(['discount_amount', 'promotion_id']);
        });
    }
};
