<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Serial or IMEI numbers of the units sold on a line (Serials module).
        Schema::table('pos_order_lines', fn (Blueprint $table) => $table->json('serials')->nullable()->after('combo'));
    }

    public function down(): void
    {
        Schema::table('pos_order_lines', fn (Blueprint $table) => $table->dropColumn('serials'));
    }
};
