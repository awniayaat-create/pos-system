<?php

namespace Modules\Restaurant\Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Modules\Restaurant\Models\Floor;
use Modules\Restaurant\Models\OptionGroup;
use Modules\Restaurant\Models\Station;

/**
 * Demo restaurant: a second register with a hall and a terrace, kitchen stations,
 * dishes and their options. The main register stays a plain shop till.
 * Other modules' tables are written directly, as a seeder only.
 */
class RestaurantSeeder extends Seeder
{
    public function run(): void
    {
        if (Floor::exists()) {
            return;
        }
        $now = now();
        $configId = DB::table('pos_configs')->insertGetId(['name' => 'كاشير المطعم', 'code' => 'R01', 'receipt_footer' => 'بالعافية', 'created_at' => $now, 'updated_at' => $now]);
        DB::table('pos_config_payment_method')->insert(
            DB::table('payment_methods')->pluck('id')->map(fn ($id) => ['pos_config_id' => $configId, 'payment_method_id' => $id])->all()
        );

        $menu = [
            ['مشويات', 'Grills', '#b45309', [['كباب', 'Kebab', 9000], ['تكة', 'Tikka', 10000], ['نص دجاج مشوي', 'Half grilled chicken', 8000]]],
            ['سندويشات', 'Sandwiches', '#7c3aed', [['برغر', 'Burger', 6000], ['شاورما دجاج', 'Chicken shawarma', 3000]]],
            ['مشروبات ساخنة', 'Hot drinks', '#0f766e', [['شاي عراقي', 'Iraqi tea', 500], ['قهوة', 'Coffee', 2500]]],
        ];
        $categories = [];
        $products = [];
        foreach ($menu as $i => [$name, $alt, $color, $items]) {
            $categories[$alt] = DB::table('product_categories')->insertGetId(['name' => $name, 'name_alt' => $alt, 'color' => $color, 'sort' => 20 + $i, 'created_at' => $now, 'updated_at' => $now]);
            foreach ($items as [$pName, $pAlt, $price]) {
                $products[$pAlt] = DB::table('products')->insertGetId([
                    'name' => $pName, 'name_alt' => $pAlt, 'category_id' => $categories[$alt], 'type' => 'consumable',
                    'price' => $price, 'cost' => (int) round($price * 0.4), 'created_at' => $now, 'updated_at' => $now,
                ]);
            }
        }

        Station::create(['name' => 'المشويات', 'category_ids' => [$categories['Grills'], $categories['Sandwiches']], 'printer' => 'kitchen', 'is_active' => true]);
        Station::create(['name' => 'البار', 'category_ids' => [$categories['Hot drinks']], 'printer' => null, 'is_active' => true]);

        $hall = Floor::create(['pos_config_id' => $configId, 'name' => 'الصالة', 'sort' => 1, 'markers' => [
            ['type' => 'kitchen', 'label' => 'المطبخ', 'x' => 21, 'y' => 1, 'w' => 3, 'h' => 3],
            ['type' => 'cashier', 'label' => null, 'x' => 21, 'y' => 6, 'w' => 3, 'h' => 2],
            ['type' => 'restroom', 'label' => null, 'x' => 21, 'y' => 12, 'w' => 3, 'h' => 3],
            ['type' => 'bar', 'label' => 'بار العصائر', 'x' => 11, 'y' => 11, 'w' => 6, 'h' => 1],
            ['type' => 'entrance', 'label' => null, 'x' => 14, 'y' => 15, 'w' => 3, 'h' => 1],
            ['type' => 'plant', 'label' => null, 'x' => 11, 'y' => 14, 'w' => 1, 'h' => 1],
            ['type' => 'plant', 'label' => null, 'x' => 19, 'y' => 14, 'w' => 1, 'h' => 1],
        ]]);
        $n = 0;
        foreach ([1, 5, 9, 13, 17] as $x) {
            foreach ([1, 6] as $y) {
                $hall->tables()->create(['name' => (string) ++$n, 'seats' => 4, 'shape' => 'square', 'x' => $x, 'y' => $y, 'w' => 3, 'h' => 3]);
            }
        }
        $hall->tables()->create(['name' => 'VIP', 'seats' => 10, 'shape' => 'square', 'x' => 1, 'y' => 11, 'w' => 8, 'h' => 4]);
        $terrace = Floor::create(['pos_config_id' => $configId, 'name' => 'التراس', 'sort' => 2]);
        foreach ([2, 8, 14, 20] as $i => $x) {
            $terrace->tables()->create(['name' => 'T'.($i + 1), 'seats' => 2, 'shape' => 'round', 'x' => $x, 'y' => 3, 'w' => 3, 'h' => 3]);
        }

        $doneness = OptionGroup::create(['name' => 'درجة الاستواء', 'min_choices' => 1, 'max_choices' => 1, 'sort' => 1]);
        foreach (['وسط', 'مستوي زين'] as $i => $name) {
            $doneness->options()->create(['name' => $name, 'price' => 0, 'sort' => $i]);
        }
        $doneness->syncProducts([$products['Kebab'], $products['Tikka'], $products['Burger']]);

        $extras = OptionGroup::create(['name' => 'إضافات', 'min_choices' => 0, 'max_choices' => 0, 'sort' => 2]);
        foreach ([['جبن', 1000], ['بيض', 500], ['بدون بصل', 0]] as $i => [$name, $price]) {
            $extras->options()->create(['name' => $name, 'price' => $price, 'sort' => $i]);
        }
        $extras->syncProducts([$products['Burger'], $products['Chicken shawarma']]);

        $size = OptionGroup::create(['name' => 'الحجم', 'min_choices' => 1, 'max_choices' => 1, 'sort' => 3]);
        foreach ([['صغير', 0], ['كبير', 1000]] as $i => [$name, $price]) {
            $size->options()->create(['name' => $name, 'price' => $price, 'sort' => $i]);
        }
        $size->syncProducts([$products['Coffee']]);
    }
}
