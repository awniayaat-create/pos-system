<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('payment_methods', function (Blueprint $table) {
            $table->string('currency', 3)->nullable()->after('type'); // foreign_cash only: USD, EUR
        });
    }

    public function down(): void
    {
        Schema::table('payment_methods', fn (Blueprint $table) => $table->dropColumn('currency'));
    }
};
