<?php

namespace Modules\Market\Database\Seeders;

use App\Models\Setting;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Modules\Catalog\Contracts\CatalogExchange;
use Modules\Catalog\Contracts\ProductCatalog;
use Modules\Market\Models\Banner;
use Modules\Market\Models\Coupon;
use Modules\Market\Models\Store;

/** Demo: a few restaurants and shops with their menus, offers, a code, a driver and a restaurant account. */
class MarketSeeder extends Seeder
{
    /** The setting that remembers what was made here, so that it can be taken away again. */
    public const MADE = 'market.sample';

    public const ACCOUNTS = ['driver@nuqta.test', 'restaurant@nuqta.test'];

    public const PHOTOS = 'market/sample';

    public function run(CatalogExchange $exchange, ProductCatalog $catalog): void
    {
        if (Setting::get(self::MADE)) {
            return;
        }
        $demo = self::content();
        $made = ['stores' => [], 'banners' => []];

        [$categories, $products] = self::catalog();
        foreach ($products as $i => $product) {
            $products[$i]['image_path'] = $this->photo($product['photo']);
        }
        $exchange->import(['categories' => $categories, 'products' => $products]);

        $found = $catalog->findBySkus(array_column($products, 'sku'));
        foreach ($products as $p) {
            DB::table('market_product_details')->updateOrInsert(['product_id' => $found[$p['sku']]->id], $p['detail']);
        }
        $ids = array_flip($catalog->categoryNames());
        foreach ($demo['stores'] as $i => $store) {
            $made['stores'][] = Store::create(array_diff_key($store, ['menu' => 1, 'cover' => 1, 'logo' => 1]) + [
                'cover_path' => $this->photo($store['cover'] ?? null), 'logo_path' => $this->photo($store['logo'] ?? null),
                'category_ids' => array_map(fn ($section) => $ids["$section · {$store['name']}"], array_keys($store['menu'])), 'sort' => $i,
            ])->id;
        }
        foreach ($demo['banners'] as $i => $banner) {
            $made['banners'][] = Banner::create(['store_id' => isset($banner['store']) ? Store::where('name', $banner['store'])->value('id') : null, 'sort' => $i] + array_diff_key($banner, ['store' => 1]))->id;
        }
        $coupon = Coupon::firstOrCreate(['code' => 'WAMEED'], ['title' => 'توصيل مجاني لأول طلب', 'fee' => 0, 'min_order' => 5000, 'per_account' => 1]);

        // Demo accounts for the partners' app (pos:demo gives them random passwords on a live server).
        $driver = User::updateOrCreate(['email' => 'driver@nuqta.test'], ['name' => 'علي السايق', 'password' => 'password', 'role' => 'driver', 'pin' => '4444']);
        if (! DB::table('drivers')->where('user_id', $driver->id)->exists()) {
            DB::table('drivers')->insert(['name' => 'علي السايق', 'phone' => '07701112233', 'user_id' => $driver->id, 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
        }
        $chef = User::updateOrCreate(['email' => 'restaurant@nuqta.test'], ['name' => 'مطعم برغر القلعة', 'password' => 'password', 'role' => 'cashier', 'pin' => '5555']);
        Store::findOrFail($made['stores'][0])->users()->sync([$chef->id]);
        Setting::put(self::MADE, $made + ['coupon' => $coupon->wasRecentlyCreated ? $coupon->id : null]);
    }

    public static function content(): array
    {
        return json_decode((string) file_get_contents(__DIR__.'/demo.json'), true, flags: JSON_THROW_ON_ERROR);
    }

    /** @return list<array{file: string, title: string, by: string, license: string, license_url: string, page: string}> */
    public static function credits(): array
    {
        return json_decode((string) file_get_contents(__DIR__.'/photos/credits.json'), true, flags: JSON_THROW_ON_ERROR);
    }

    /** The sample's categories and products as CatalogExchange takes them, with what the app adds. @return array{0: list<array>, 1: list<array>} */
    public static function catalog(): array
    {
        $categories = [];
        $products = [];
        $sort = 100;
        foreach (self::content()['stores'] as $s => $store) {
            foreach ($store['menu'] as $section => $items) {
                $categories[] = ['name' => "$section · {$store['name']}", 'color' => $store['color'], 'sort' => $sort++, 'pos_visible' => true];
                foreach ($items as $i => $item) {
                    $products[] = [
                        'sku' => self::sku($s, $section, $item[0]), 'name' => $item[0], 'price' => $item[1], 'category' => "$section · {$store['name']}",
                        'type' => 'service', 'uom' => 'unit', 'is_active' => true, 'pos_visible' => true, 'sort' => $i, 'photo' => $item[5] ?? null,
                        'detail' => ['description' => $item[2], 'art' => $item[3], 'is_popular' => $item[4] ?? false],
                    ];
                }
            }
        }

        return [$categories, $products];
    }

    /** @return array<string, string> a store's items: name → SKU */
    public static function skus(string $name): array
    {
        $skus = [];
        foreach (self::content()['stores'] as $s => $store) {
            foreach ($store['name'] === $name ? $store['menu'] : [] as $section => $items) {
                foreach ($items as $item) {
                    $skus[$item[0]] = self::sku($s, $section, $item[0]);
                }
            }
        }

        return $skus;
    }

    private static function sku(int $store, string $section, string $item): string
    {
        return sprintf('QL%d-%s', $store + 1, substr(md5($section.$item), 0, 6));
    }

    /** Puts a bundled photo where the shop's own photos are (Database/Seeders/photos, see credits.json there). */
    private function photo(?string $name): ?string
    {
        if (! $name) {
            return null;
        }
        Storage::disk('public')->put($path = self::PHOTOS."/$name.jpg", (string) file_get_contents(__DIR__."/photos/$name.jpg"));

        return $path;
    }
}
