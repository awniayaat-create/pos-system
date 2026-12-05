<?php

namespace Modules\Loyalty\Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Modules\Loyalty\Models\GiftCard;
use Modules\Loyalty\Services\GiftCards;
use Modules\Loyalty\Services\PointsLedger;

/** Demo: a gift card to try at the till, and some points for the first customers. */
class LoyaltySeeder extends Seeder
{
    public function run(): void
    {
        if (GiftCard::exists()) {
            return;
        }
        $owner = (int) DB::table('users')->where('role', 'owner')->value('id');
        app(GiftCards::class)->issue(50000, $owner, ['code' => 'DEMO2026', 'note' => 'Demo card']);

        foreach (DB::table('customers')->orderBy('id')->limit(3)->pluck('id') as $i => $id) {
            app(PointsLedger::class)->post($id, [450, 120, 60][$i], 'adjust', null, $owner, 'Demo points');
        }
    }
}
