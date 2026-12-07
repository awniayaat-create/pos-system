<?php

namespace Modules\Pricelists\Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Modules\Pricelists\Models\OrderType;
use Modules\Pricelists\Models\Pricelist;

/** Demo: a wholesale list (groceries 8% off from 10 pieces) and dine-in / takeaway / delivery. */
class PricelistsSeeder extends Seeder
{
    public function run(): void
    {
        if (Pricelist::exists()) {
            return;
        }
        $wholesale = Pricelist::create(['name' => 'جملة']);
        $groceries = DB::table('product_categories')->where('name', 'مواد غذائية')->value('id');
        $wholesale->items()->create(['category_id' => $groceries, 'min_quantity' => 10, 'type' => 'percent', 'percent' => 8]);
        $delivery = Pricelist::create(['name' => 'أسعار التوصيل']);
        $delivery->items()->create(['min_quantity' => 0, 'type' => 'percent', 'percent' => -10]);

        OrderType::create(['name' => 'سفري', 'icon' => 'shopping-bag', 'sort' => 0, 'is_default' => true]);
        OrderType::create(['name' => 'صالة', 'icon' => 'utensils', 'service_percent' => 10, 'sort' => 1]);
        OrderType::create(['name' => 'توصيل', 'icon' => 'bike', 'pricelist_id' => $delivery->id, 'sort' => 2]);
    }
}
