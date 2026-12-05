<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('pos_order_lines', function (Blueprint $table) {
            $table->json('options')->nullable()->after('name'); // [{id, name, price}] as sold
        });
    }

    public function down(): void
    {
        Schema::table('pos_order_lines', fn (Blueprint $table) => $table->dropColumn('options'));
    }
};
