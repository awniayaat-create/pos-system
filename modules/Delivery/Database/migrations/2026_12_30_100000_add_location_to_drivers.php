<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('drivers', function (Blueprint $table) {
            $table->boolean('is_online')->default(false)->after('is_active'); // takes orders from the pool
            $table->decimal('lat', 10, 7)->nullable()->after('is_online');    // last place the driver's phone sent
            $table->decimal('lng', 10, 7)->nullable()->after('lat');
            $table->timestamp('located_at')->nullable()->after('lng');
        });
    }

    public function down(): void
    {
        Schema::table('drivers', fn (Blueprint $table) => $table->dropColumn(['is_online', 'lat', 'lng', 'located_at']));
    }
};
