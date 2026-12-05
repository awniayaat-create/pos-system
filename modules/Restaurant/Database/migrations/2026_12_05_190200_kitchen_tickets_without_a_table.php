<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Delivery and call center orders reach the kitchen without a table's bill.
        Schema::table('kitchen_tickets', function (Blueprint $table) {
            $table->unsignedBigInteger('restaurant_ticket_id')->nullable()->change();
            $table->string('reference', 64)->nullable()->after('restaurant_ticket_id')->index();
        });
    }

    public function down(): void
    {
        Schema::table('kitchen_tickets', function (Blueprint $table) {
            $table->dropIndex(['reference']);
            $table->dropColumn('reference');
        });
    }
};
