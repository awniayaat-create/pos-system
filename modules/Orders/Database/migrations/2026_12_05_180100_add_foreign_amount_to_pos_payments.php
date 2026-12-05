<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Paid in another currency: what was handed over, in that currency's minor units, at the rate used.
        Schema::table('pos_payments', function (Blueprint $table) {
            $table->string('currency', 3)->nullable()->after('reference');
            $table->bigInteger('foreign_amount')->nullable()->after('currency');
            $table->decimal('rate', 18, 6)->nullable()->after('foreign_amount'); // local major units per 1 foreign major unit
        });
    }

    public function down(): void
    {
        Schema::table('pos_payments', fn (Blueprint $table) => $table->dropColumn(['currency', 'foreign_amount', 'rate']));
    }
};
