<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('report_orders', function (Blueprint $table) {
            $table->bigInteger('service')->default(0)->after('discount'); // service charge, part of total
            $table->bigInteger('tip')->default(0)->after('total');        // paid on top, the staff's
        });
    }

    public function down(): void
    {
        Schema::table('report_orders', fn (Blueprint $table) => $table->dropColumn(['service', 'tip']));
    }
};
