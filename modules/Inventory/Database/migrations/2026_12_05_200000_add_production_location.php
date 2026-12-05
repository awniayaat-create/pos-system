<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        // Where components go when a kitchen turns them into something else.
        if (! DB::table('stock_locations')->where('type', 'production')->exists()) {
            DB::table('stock_locations')->insert(['warehouse_id' => null, 'name' => 'Production', 'type' => 'production', 'created_at' => now(), 'updated_at' => now()]);
        }
    }

    public function down(): void
    {
        DB::table('stock_locations')->where('type', 'production')->whereNotExists(fn ($q) => $q->from('stock_moves')->whereColumn('stock_moves.from_location_id', 'stock_locations.id'))->delete();
    }
};
