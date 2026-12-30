<?php

namespace Modules\Market\Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Modules\Catalog\Contracts\CatalogExchange;
use Modules\Catalog\Contracts\ProductCatalog;
use Modules\Market\Models\Banner;
use Modules\Market\Models\Coupon;
use Modules\Market\Models\Store;

/** Demo: a few restaurants and shops with their menus, offers, a code, a driver and a restaurant account. */
class MarketSeeder extends Seeder
{
    public function run(CatalogExchange $exchange, ProductCatalog $catalog): void
    {
        if (Store::exists()) {
            return;
        }
        $demo = json_decode((string) file_get_contents(__DIR__.'/demo.json'), true, flags: JSON_THROW_ON_ERROR);

        $categories = [];
        $products = [];
        $sort = 100;
        foreach ($demo['stores'] as $s => $store) {
            foreach ($store['menu'] as $section => $items) {
                $categories[] = ['name' => "$section · {$store['name']}", 'color' => $store['color'], 'sort' => $sort++, 'pos_visible' => true];
                foreach ($items as $i => $item) {
                    $products[] = [
                        'sku' => sprintf('QL%d-%s', $s + 1, substr(md5($section.$item[0]), 0, 6)), 'name' => $item[0], 'price' => $item[1], 'category' => "$section · {$store['name']}",
                        'type' => 'service', 'uom' => 'unit', 'is_active' => true, 'pos_visible' => true, 'sort' => $i, 'detail' => ['description' => $item[2], 'art' => $item[3], 'is_popular' => $item[4] ?? false],
                    ];
                }
            }
        }
        $exchange->import(['categories' => $categories, 'products' => $products]);

        $found = $catalog->findBySkus(array_column($products, 'sku'));
        foreach ($products as $p) {
            DB::table('market_product_details')->insert(['product_id' => $found[$p['sku']]->id] + $p['detail']);
        }
        $ids = array_flip($catalog->categoryNames());
        foreach ($demo['stores'] as $i => $store) {
            Store::create(array_diff_key($store, ['menu' => 1]) + [
                'category_ids' => array_map(fn ($section) => $ids["$section · {$store['name']}"], array_keys($store['menu'])), 'sort' => $i,
            ]);
        }
        foreach ($demo['banners'] as $i => $banner) {
            Banner::create(['store_id' => isset($banner['store']) ? Store::where('name', $banner['store'])->value('id') : null, 'sort' => $i] + array_diff_key($banner, ['store' => 1]));
        }
        Coupon::create(['code' => 'QALAA', 'title' => 'توصيل مجاني لأول طلب', 'fee' => 0, 'min_order' => 5000, 'per_account' => 1]);

        // Demo accounts for the partners' app (pos:demo gives them random passwords on a live server).
        $driver = User::updateOrCreate(['email' => 'driver@nuqta.test'], ['name' => 'علي السايق', 'password' => 'password', 'role' => 'driver', 'pin' => '4444']);
        if (! DB::table('drivers')->where('user_id', $driver->id)->exists()) {
            DB::table('drivers')->insert(['name' => 'علي السايق', 'phone' => '07701112233', 'user_id' => $driver->id, 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
        }
        $chef = User::updateOrCreate(['email' => 'restaurant@nuqta.test'], ['name' => 'مطعم برغر القلعة', 'password' => 'password', 'role' => 'cashier', 'pin' => '5555']);
        Store::first()->users()->sync([$chef->id]);
    }
}
