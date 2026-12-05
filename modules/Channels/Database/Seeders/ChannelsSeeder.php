<?php

namespace Modules\Channels\Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Modules\Channels\Models\Channel;

class ChannelsSeeder extends Seeder
{
    public function run(): void
    {
        // Delivery apps used in Iraq; their keys are issued from the Channels page.
        foreach ([
            ['code' => 'talabat', 'name' => 'طلبات', 'color' => '#f97316', 'commission_percent' => 20],
            ['code' => 'toters', 'name' => 'توترز', 'color' => '#16a34a', 'commission_percent' => 18],
            ['code' => 'lezzoo', 'name' => 'لزّو', 'color' => '#7c3aed', 'commission_percent' => 15],
        ] as $row) {
            Channel::firstOrCreate(['code' => $row['code']], $row + ['kind' => 'app']);
        }

        // The delivery fee is a product, so it is priced and reported like any other line.
        if (! DB::table('products')->where('sku', 'DELIVERY')->exists()) {
            DB::table('products')->insert([
                'name' => 'أجور توصيل', 'sku' => 'DELIVERY', 'type' => 'service', 'uom' => 'unit', 'price' => 3000, 'cost' => 0,
                'is_active' => true, 'pos_visible' => false, 'available' => true, 'weighable' => false, 'sort' => 0,
                'created_at' => now(), 'updated_at' => now(),
            ]);
        }
    }
}
