<?php

namespace Modules\Market\Console;

use App\Core\Audit\Audit;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Modules\Catalog\Contracts\CatalogExchange;
use Modules\Catalog\Contracts\ProductCatalog;
use Modules\Catalog\Contracts\ProductEditor;
use Modules\Channels\Contracts\ChannelOrders;
use Modules\Market\Actions\AcceptApplication;
use Modules\Market\Database\Seeders\MarketSeeder;
use Modules\Market\Models\Account;
use Modules\Market\Models\Application;
use Modules\Market\Models\Banner;
use Modules\Market\Models\Coupon;
use Modules\Market\Models\Due;
use Modules\Market\Models\MarketOrder;
use Modules\Market\Models\Store;
use Modules\Market\Models\Worker;
use Modules\Market\Services\MarketChannel;
use Modules\Market\Services\SellerMenu;

/**
 * Fills the delivery app with sample stores, menus with photos and a few orders, to see it as a customer
 * would, and takes it all away again. The shop's own products, stores and orders are not touched.
 */
class SampleMarket extends Command
{
    protected $signature = 'market:sample
        {--remove : Take the sample stores, menus, photos and orders away}
        {--password-hash= : bcrypt hash of the sample accounts\' password (without it they get one nobody knows)}';

    protected $description = 'Load (or remove) sample stores, menus with photos and orders for the delivery app.';

    public const PHONE = '9647700000001';

    /** store, state to bring it to, minutes ago, items as [name, quantity] */
    private const ORDERS = [
        ['برغر القلعة', 'new', 2, [['برغر القلعة الدبل', 2], ['بطاطا بالجبن', 1]], 'بدون بصل'],
        ['برغر القلعة', 'accepted', 9, [['برغر كلاسك', 1], ['بيبسي', 2]], null],
        ['بيتزا الساحة', 'new', 4, [['بيتزا مارگريتا', 1], ['سلطة سيزر', 1]], null],
        ['شاورما بغداد', 'ready', 18, [['شاورما دجاج صاج', 3]], 'زيادة ثومية'],
        ['كباب أبو حيدر', 'ready', 25, [['قوزي على تمن', 1]], null],
        ['حلويات القلعة', 'delivered', 70, [['كيكة شوكولاتة', 1]], null],
    ];

    /** name, trade, city, age, years of experience, about */
    private const WORKERS = [
        ['سيف (نموذج)', 'electrician', 'كركوك، رحيم آوه', 34, 12, 'تأسيس كهرباء بيوت ومحلات، وتصليح أعطال ومولدات.'],
        ['مروة (نموذج)', 'designer', 'كركوك، حي الواسطي', 26, 4, 'تصميم شعارات وإعلانات ومنشورات لصفحات المحلات.'],
        ['حسين (نموذج)', 'cooling', 'كركوك، طريق بغداد', 41, 18, 'تصليح سبالت وثلاجات وتعبئة غاز، أجي للبيت.'],
        ['نور (نموذج)', 'teacher', 'كركوك، حي القادسية', 29, 6, 'دروس رياضيات وفيزياء للمتوسطة والإعدادية.'],
        ['ياسر (نموذج)', 'chauffeur', 'كركوك، شوراو', 38, 10, 'سايق خصوصي، عندي إجازة عمومي وأعرف كل المناطق.'],
        ['زينب (نموذج)', 'cook', 'كركوك، حي النصر', 45, 20, 'أكلات بيتية وعزايم، دولمة وكبة وقوزي حسب الطلب.'],
    ];

    /** Two sellers with an empty, closed store each, to try entering a menu: phone, name, store, kind */
    public const SELLERS = [
        ['07700000002', 'صاحب مطعم (نموذج)', 'مطعم التجربة', 'restaurant'],
        ['07700000003', 'صاحب محل (نموذج)', 'محل التجربة', 'shop'],
    ];

    public function handle(ChannelOrders $orders, ProductCatalog $catalog, CatalogExchange $exchange, MarketChannel $channel): int
    {
        if ($this->option('remove')) {
            return $this->remove($orders, $exchange);
        }
        $hash = (string) $this->option('password-hash');
        if ($hash !== '' && (password_get_info($hash)['algoName'] ?? '') !== 'bcrypt') {
            $this->error('--password-hash is not a bcrypt hash.');

            return self::FAILURE;
        }
        $password = $hash ?: Str::password(32);
        if ($made = Setting::get(MarketSeeder::MADE)) {
            // Loaded before the app had job seekers, or sellers: they get what is missing alone.
            $new = DB::transaction(function () use ($made, $password) {
                $new = (isset($made['workers']) ? [] : ['workers' => $this->workers()]) + (isset($made['sellers']) ? [] : ['sellers' => $this->sellers($password)]);
                if ($new) {
                    Setting::put(MarketSeeder::MADE, $made + $new);
                }

                return $new;
            });
            $this->info($new ? 'Added to the sample: '.implode(', ', array_keys($new)).'.' : 'The sample is already loaded.');

            return self::SUCCESS;
        }
        DB::transaction(function () use ($password, $orders, $catalog, $channel) {
            $this->callSilently('db:seed', ['--class' => MarketSeeder::class, '--force' => true]);
            // Known demo PINs have no place on a live register.
            User::whereIn('email', MarketSeeder::ACCOUNTS)->get()->each->update(['password' => $password, 'pin' => null]);
            $account = Account::firstOrCreate(['phone' => self::PHONE], ['name' => 'زبون تجريبي', 'password' => $password, 'verified_at' => now()]);
            $account->addresses()->firstOrCreate(['label' => 'البيت'], ['area' => 'حي الواسطي', 'details' => 'زقاق 12، دار 8', 'lat' => 35.4662, 'lng' => 44.3868, 'is_default' => true]);
            $uuids = $this->orders($account, $orders, $catalog, $channel);
            Setting::put(MarketSeeder::MADE, Setting::get(MarketSeeder::MADE) + ['account' => $account->id, 'orders' => $uuids, 'workers' => $this->workers(), 'sellers' => $this->sellers($password)]);
        });
        Audit::log('market.sample_loaded', null, ['by' => 'console']);
        $this->info(Store::count().' stores, '.count(self::ORDERS).' orders.');

        return self::SUCCESS;
    }

    /** Without phone numbers: nobody real is called about these. @return list<int> */
    private function workers(): array
    {
        return array_map(fn ($w) => Worker::create(array_combine(['name', 'trade', 'city', 'age', 'experience', 'about'], $w) + ['state' => 'approved'])->id, self::WORKERS);
    }

    /** They join the way a real shop does. @return list<int> the requests they joined with */
    private function sellers(string $password): array
    {
        return array_map(function ($s) use ($password) {
            $request = Application::create(['kind' => 'shop', 'phone' => $s[0], 'name' => $s[1], 'business' => $s[2], 'business_kind' => $s[3], 'city' => 'كركوك', 'state' => 'new']);
            app(AcceptApplication::class)($request)->update(['password' => $password]);

            return $request->id;
        }, self::SELLERS);
    }

    /** Their stores go with what was entered in them; one with an account (it sold something) stays, switched off. */
    private function removeSellers(array $requests, CatalogExchange $exchange): void
    {
        foreach (Application::findMany($requests) as $request) {
            if ($store = Store::find($request->store_id)) {
                $menu = app(SellerMenu::class);
                array_map(app(ProductEditor::class)->deleteProduct(...), array_keys($menu->live($store)));
                $exchange->import(['categories' => [['name' => $store->name, 'pos_visible' => false]], 'products' => []]);
                Due::where('store_id', $store->id)->exists() ? $store->update(['is_active' => false]) : $store->delete();
            }
            if ($user = User::find($request->user_id)) {
                $user->update(['password' => Str::password(32)]);
                $user->tokens()->delete();
            }
            $request->delete();
        }
    }

    /** @return list<string> */
    private function orders(Account $account, ChannelOrders $orders, ProductCatalog $catalog, MarketChannel $channel): array
    {
        $code = $channel->ready();
        $address = $account->addresses()->firstOrFail();
        $uuids = [];
        foreach (self::ORDERS as $i => [$name, $state, $ago, $items, $note]) {
            $store = Store::where('name', $name)->firstOrFail();
            $skus = MarketSeeder::skus($name);
            $products = $catalog->findBySkus(array_values($skus));
            // No phone number and no customer record: nobody real is called or messaged about these.
            $order = $orders->place($code, [
                'customer_name' => $account->name, 'address' => $address->full(), 'lat' => $address->lat, 'lng' => $address->lng,
                'note' => implode(' · ', array_filter([$store->name, __('Sample order'), $note])), 'delivery_fee_amount' => $store->delivery_fee,
                'lines' => array_map(fn ($l) => ['product_id' => $products[$skus[$l[0]]]->id, 'quantity' => $l[1]], $items),
            ]);
            $uuids[] = $order->uuid;
            MarketOrder::create([
                'uuid' => $order->uuid, 'account_id' => $account->id, 'store_id' => $store->id, 'client_key' => "sample-$i-".Str::random(6),
                'subtotal' => $order->total - $order->fee(), 'delivery_fee' => $order->fee(), 'prep_minutes' => $state === 'new' ? null : 20,
                'created_at' => now()->subMinutes($ago), 'updated_at' => now()->subMinutes($ago),
            ]);
            if ($state !== 'new' && $order->state === 'new') {
                $orders->acceptOrder($order->uuid);
            }
            if (in_array($state, ['ready', 'delivered'], true)) {
                $orders->markReady($order->uuid);
            }
            if ($state === 'delivered') {
                $orders->dispatch($order->uuid, 'علي السايق');
                $orders->delivered($order->uuid);
            }
        }

        return $uuids;
    }

    private function remove(ChannelOrders $orders, CatalogExchange $exchange): int
    {
        $made = Setting::get(MarketSeeder::MADE);
        if (! $made) {
            $this->info('There is no sample to remove.');

            return self::SUCCESS;
        }
        DB::transaction(function () use ($made, $orders, $exchange) {
            // What people ordered from the sample stores while trying the app goes too, unless it was paid.
            $uuids = MarketOrder::whereIn('store_id', $made['stores'])->pluck('uuid')->merge($made['orders'] ?? [])->unique()->values()->all();
            $orders->discard($uuids);
            MarketOrder::whereIn('uuid', $uuids)->whereNotIn('uuid', array_keys($orders->findMany($uuids)))->delete();
            Banner::whereIn('id', $made['banners'])->delete();
            Coupon::whereKey($made['coupon'] ?? 0)->delete();
            Store::whereIn('id', $made['stores'])->delete();
            Worker::whereIn('id', $made['workers'] ?? [])->delete();
            $this->removeSellers($made['sellers'] ?? [], $exchange);
            Account::whereKey($made['account'] ?? 0)->delete();
            // Products stay switched off (a paid receipt may name them); the categories leave the register.
            [$categories, $products] = MarketSeeder::catalog();
            $exchange->import([
                'categories' => array_map(fn ($c) => ['pos_visible' => false] + $c, $categories),
                'products' => array_map(fn ($p) => ['is_active' => false, 'pos_visible' => false, 'image_path' => null] + $p, $products),
            ]);
            foreach (User::whereIn('email', MarketSeeder::ACCOUNTS)->get() as $user) {
                $user->update(['password' => Str::password(32)]);
                $user->tokens()->delete();
            }
            Setting::forget(MarketSeeder::MADE);
        });
        Storage::disk('public')->deleteDirectory(MarketSeeder::PHOTOS);
        Audit::log('market.sample_removed', null, ['by' => 'console']);
        $this->info('The sample is gone.');

        return self::SUCCESS;
    }
}
