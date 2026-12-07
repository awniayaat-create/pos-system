<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Points of interest on a floor (entrance, kitchen, cashier, bar, restrooms,
 * plants), placed on the same grid as the tables and shown as markers in 3D.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('restaurant_floors', function (Blueprint $table) {
            $table->json('markers')->nullable()->after('name');
        });
    }

    public function down(): void
    {
        Schema::table('restaurant_floors', function (Blueprint $table) {
            $table->dropColumn('markers');
        });
    }
};
