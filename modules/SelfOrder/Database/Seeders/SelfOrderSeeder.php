<?php

namespace Modules\SelfOrder\Database\Seeders;

use Illuminate\Database\Seeder;
use Modules\Channels\Contracts\ChannelOrders;
use Modules\SelfOrder\Models\OrderPoint;

/** Demo: six tables with QR codes and one kiosk. */
class SelfOrderSeeder extends Seeder
{
    public function run(): void
    {
        if (OrderPoint::exists()) {
            return;
        }
        for ($i = 1; $i <= 6; $i++) {
            OrderPoint::create(['name' => "طاولة {$i}", 'kind' => 'table', 'token' => OrderPoint::newToken()]);
        }
        OrderPoint::create(['name' => 'كشك 1', 'kind' => 'kiosk', 'token' => OrderPoint::newToken()]);
        app(ChannelOrders::class)->ensureChannel('self', 'طلب ذاتي', 'web', '#0d9488');
    }
}
