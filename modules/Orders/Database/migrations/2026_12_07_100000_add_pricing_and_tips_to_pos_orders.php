<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('pos_orders', function (Blueprint $table) {
            // Price list and order type (dine-in, takeaway, delivery) the order was sold with (Pricelists module).
            $table->unsignedBigInteger('pricelist_id')->nullable()->after('channel');
            $table->unsignedBigInteger('order_type_id')->nullable()->after('pricelist_id');
            $table->string('order_type', 60)->nullable()->after('order_type_id');
            $table->decimal('service_percent', 5, 2)->default(0)->after('discount_total');
            $table->bigInteger('service_charge')->default(0)->after('service_percent');
            // A tip is paid with the order but is not a sale: it belongs to the staff.
            $table->bigInteger('tip')->default(0)->after('total');
        });
        Schema::table('pos_order_lines', function (Blueprint $table) {
            // A line that is part of a combo: {key, product_id, item_id, name}.
            $table->json('combo')->nullable()->after('options');
        });
    }

    public function down(): void
    {
        Schema::table('pos_order_lines', fn (Blueprint $table) => $table->dropColumn('combo'));
        Schema::table('pos_orders', fn (Blueprint $table) => $table->dropColumn(['pricelist_id', 'order_type_id', 'order_type', 'service_percent', 'service_charge', 'tip']));
    }
};
