<?php

namespace Modules\Sessions\Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Modules\Sessions\Models\PosConfig;

class SessionsSeeder extends Seeder
{
    public function run(): void
    {
        if (PosConfig::exists()) {
            return;
        }
        $config = PosConfig::create(['name' => 'الكاشير الرئيسي', 'code' => 'C01', 'receipt_footer' => 'شكراً لزيارتكم']);
        DB::table('pos_config_payment_method')->insert(
            DB::table('payment_methods')->pluck('id')->map(fn ($id) => ['pos_config_id' => $config->id, 'payment_method_id' => $id])->all()
        );
    }
}
