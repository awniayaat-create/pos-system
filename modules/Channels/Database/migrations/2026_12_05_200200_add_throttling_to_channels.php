<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('channels', function (Blueprint $table) {
            // Keeps the kitchen from drowning: at most this many orders from the channel per time slot.
            $table->unsignedSmallInteger('max_orders')->nullable()->after('auto_accept');
            // "Busy": the channel takes no orders until then.
            $table->timestamp('paused_until')->nullable()->after('max_orders');
        });
    }

    public function down(): void
    {
        Schema::table('channels', fn (Blueprint $table) => $table->dropColumn(['max_orders', 'paused_until']));
    }
};
