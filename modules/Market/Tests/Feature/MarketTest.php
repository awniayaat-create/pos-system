<?php

namespace Modules\Market\Tests\Feature;

use App\Models\Setting;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Modules\Catalog\Models\Category;
use Modules\Channels\Models\ChannelOrder;
use Modules\Customers\Models\Customer;
use Modules\Delivery\Models\Driver;
use Modules\Market\Database\Seeders\MarketSeeder;
use Modules\Market\Models\Account;
use Modules\Market\Models\Coupon;
use Modules\Market\Models\MarketOrder;
use Modules\Market\Models\Store;
use Modules\Market\Models\Worker;
use Modules\Messaging\Contracts\MessageSender;
use Modules\Orders\Models\Order;
use Tests\Support\PosFixtures;
use Tests\TestCase;

class MarketTest extends TestCase
{
    use PosFixtures, RefreshDatabase;

    private Category $menu;

    private function shop(array $extra = []): Store
    {
        $this->menu ??= Category::create(['name' => 'Burgers', 'pos_visible' => true]);

        return Store::create($extra + ['name' => 'Qalaa Burger', 'category_ids' => [$this->menu->id], 'lat' => 35.4700, 'lng' => 44.3950, 'delivery_fee' => 1000, 'base_km' => 3, 'fee_per_km' => 250, 'min_order' => 3000]);
    }

    private function dish(int $price = 6000, array $extra = [])
    {
        return $this->product($price, $extra + ['category_id' => $this->menu->id]);
    }

    /** @return array{0: Account, 1: array<string, string>, 2: int} the account, its header and an address one street away */
    private function customer(string $phone = '07701234567'): array
    {
        $res = $this->postJson(route('api.v1.market.auth.register'), ['name' => 'Sara', 'phone' => $phone, 'password' => 'secret1'])->assertCreated();
        $auth = ['Authorization' => 'Bearer '.$res->json('token')];
        $address = $this->postJson(route('api.v1.market.addresses.store'), ['label' => 'Home', 'area' => 'Wasiti', 'details' => 'Street 5', 'lat' => 35.4710, 'lng' => 44.3960], $auth)->assertCreated()->json('id');

        return [Account::findOrFail($res->json('account.id')), $auth, $address];
    }

    private function order(Store $store, array $auth, array $body)
    {
        return $this->postJson(route('api.v1.market.orders.store', $store), $body + ['key' => 'key-'.bin2hex(random_bytes(6))], $auth);
    }

    public function test_from_the_app_to_the_restaurant_the_driver_and_the_register(): void
    {
        $store = $this->shop();
        $burger = $this->dish(6000, ['name' => 'Burger']);
        $group = DB::table('option_groups')->insertGetId(['name' => 'Extras', 'min_choices' => 0, 'max_choices' => 2, 'sort' => 0, 'created_at' => now(), 'updated_at' => now()]);
        $cheese = DB::table('options')->insertGetId(['option_group_id' => $group, 'name' => 'Cheese', 'price' => 500, 'sort' => 0, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('product_option_groups')->insert(['product_id' => $burger->id, 'option_group_id' => $group, 'sort' => 0]);
        [$account, $auth, $address] = $this->customer();

        $this->getJson(route('api.v1.market.home', ['lat' => 35.4710, 'lng' => 44.3960]))->assertOk()
            ->assertJsonPath('stores.0.name', 'Qalaa Burger')->assertJsonPath('stores.0.open', true)->assertJsonPath('stores.0.fee', 1000);
        $this->getJson(route('api.v1.market.stores.show', $store))->assertOk()->assertJsonPath('sections.0.items.0.groups.0.options.0.name', 'Cheese');

        $lines = [['product_id' => $burger->id, 'quantity' => 2, 'option_ids' => [$cheese], 'note' => 'no onion']];
        $this->postJson(route('api.v1.market.quote', $store), ['lines' => $lines, 'lat' => 35.4710, 'lng' => 44.3960])->assertOk()
            ->assertJsonPath('quote.subtotal', 13000)->assertJsonPath('quote.total', 14000)->assertJsonPath('quote.problem', null);

        $body = ['key' => 'one-tap-123', 'lines' => $lines, 'address_id' => $address, 'note' => 'ring twice', 'total' => 14000];
        $uuid = $this->order($store, $auth, $body)->assertCreated()
            ->assertJsonPath('order.state', 'new')->assertJsonPath('order.total', 14000)->assertJsonPath('order.note', 'ring twice')->assertJsonPath('order.can_cancel', true)->json('order.uuid');
        $this->order($store, $auth, $body)->assertCreated()->assertJsonPath('order.uuid', $uuid); // sent twice
        $this->assertSame(1, ChannelOrder::count());
        $this->assertSame('07701234567', Customer::findOrFail($account->refresh()->customer_id)->phone);

        // The restaurant's phone.
        $chef = User::factory()->role('cashier')->create();
        $store->users()->attach($chef);
        $stranger = User::factory()->role('cashier')->create();
        $this->actingAs($stranger, 'sanctum')->getJson(route('api.v1.partner.index'))->assertOk()->assertJsonPath('orders', []);
        $this->postJson(route('api.v1.partner.orders.move', [$uuid, 'accept']))->assertNotFound();
        DB::table('kitchen_stations')->insert(['name' => 'Grill', 'category_ids' => '[]', 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
        $this->actingAs($chef, 'sanctum')->getJson(route('api.v1.partner.index'))->assertJsonPath('orders.0.customer.phone', '07701234567');
        $this->postJson(route('api.v1.partner.orders.move', [$uuid, 'accept']), ['minutes' => 25])->assertOk()->assertJsonPath('orders.0.state', 'accepted');
        $ticket = json_decode(DB::table('kitchen_tickets')->where('reference', $uuid)->value('items'), true);
        $this->assertSame(['Cheese'], $ticket[0]['options']);
        $this->postJson(route('api.v1.partner.orders.move', [$uuid, 'delivered']))->assertStatus(422); // that is the driver's to say
        $this->postJson(route('api.v1.market.orders.cancel', $uuid), [], $auth)->assertStatus(409);

        // The driver sees it once it is ready, and only then who it is for.
        $driverUser = User::factory()->role('driver')->create();
        Driver::create(['name' => 'Ali', 'phone' => '07709998877', 'user_id' => $driverUser->id]);
        $this->actingAs($driverUser, 'sanctum')->postJson(route('api.v1.driver.online'), ['online' => true])->assertOk()->assertJsonPath('pool', []);
        $this->actingAs($chef, 'sanctum')->postJson(route('api.v1.partner.orders.move', [$uuid, 'ready']))->assertOk();
        $home = $this->actingAs($driverUser, 'sanctum')->getJson(route('api.v1.driver.home'))->assertOk()
            ->assertJsonPath('pool.0.uuid', $uuid)->assertJsonPath('pool.0.pickup.name', 'Qalaa Burger')->assertJsonPath('pool.0.fee', 1000);
        $this->assertArrayNotHasKey('customer_phone', $home->json('pool.0'));
        $this->postJson(route('api.v1.driver.take', $uuid))->assertOk()->assertJsonPath('runs.0.to_collect', 14000)->assertJsonPath('runs.0.customer_phone', '07701234567')->assertJsonPath('pool', []);
        $this->postJson(route('api.v1.driver.location'), ['lat' => 35.4705, 'lng' => 44.3955])->assertOk();

        $this->getJson(route('api.v1.market.orders.show', $uuid), $auth)->assertOk()
            ->assertJsonPath('order.state', 'out')->assertJsonPath('order.driver.name', 'Ali')->assertJsonPath('order.driver.lat', 35.4705);
        $other = User::factory()->role('driver')->create();
        Driver::create(['name' => 'Hassan', 'user_id' => $other->id]);
        $this->actingAs($other, 'sanctum')->postJson(route('api.v1.driver.take', $uuid))->assertStatus(409)->assertJsonPath('reason', 'taken');

        $this->postJson(route('api.v1.market.orders.rate', $uuid), ['stars' => 5], $auth)->assertStatus(409);
        $this->actingAs($driverUser, 'sanctum')->postJson(route('api.v1.driver.delivered', $uuid))->assertOk();
        $this->getJson(route('api.v1.market.orders.show', $uuid), $auth)->assertJsonPath('order.state', 'delivered')->assertJsonPath('order.driver.lat', null);
        $this->postJson(route('api.v1.market.orders.rate', $uuid), ['stars' => 4, 'driver_stars' => 5], $auth)->assertOk()->assertJsonPath('order.stars', 4);
        $this->postJson(route('api.v1.market.orders.rate', $uuid), ['stars' => 1], $auth)->assertStatus(409);
        $this->assertSame(4.0, $store->refresh()->rating());

        // The cash is taken at the register at the promised fee, with nothing for the manager to review.
        $cashier = User::factory()->role('cashier')->create();
        $session = $this->openSession($cashier);
        $feeId = (int) DB::table('products')->where('sku', 'DELIVERY')->value('id');
        $this->actingAs($cashier)->postJson(route('pos.orders.sync'), ['orders' => [$this->orderPayload($session, [
            ['product_id' => $burger->id, 'quantity' => '2', 'unit_price' => 6500, 'option_ids' => [$cheese]],
            ['product_id' => $feeId, 'quantity' => '1', 'unit_price' => 1000],
        ], null, ['client_uuid' => $uuid, 'channel' => 'qalaa'])]])->assertOk();
        $paid = Order::where('client_uuid', $uuid)->sole();
        $this->assertSame(14000, (int) $paid->total);
        $this->assertEmpty($paid->flags);
        $this->assertNotNull(ChannelOrder::sole()->paid_at);
    }

    public function test_an_order_is_refused_when_the_price_the_store_or_the_items_do_not_hold(): void
    {
        $store = $this->shop(['max_km' => 5]);
        $burger = $this->dish();
        $elsewhere = $this->product(1000); // another store's product
        [, $auth, $address] = $this->customer();
        $line = [['product_id' => $burger->id, 'quantity' => 1]];

        $this->order($store, $auth, ['lines' => $line, 'address_id' => $address, 'total' => 5000])->assertStatus(409)->assertJsonPath('reason', 'price_changed')->assertJsonPath('quote.total', 7000);
        $this->order($store, $auth, ['lines' => [['product_id' => $elsewhere->id, 'quantity' => 1]], 'address_id' => $address, 'total' => 2000])->assertStatus(422)->assertJsonPath('reason', 'unknown_items');
        $this->order($store, $auth, ['lines' => $line, 'total' => 7000])->assertStatus(422)->assertJsonPath('reason', 'address');
        $far = $this->postJson(route('api.v1.market.addresses.store'), ['label' => 'Far', 'details' => 'Baghdad', 'lat' => 33.31, 'lng' => 44.36], $auth)->json('id');
        $this->order($store, $auth, ['lines' => $line, 'address_id' => $far, 'total' => 70000])->assertStatus(422)->assertJsonPath('reason', 'too_far');

        $store->update(['min_order' => 10000]);
        $this->order($store, $auth, ['lines' => $line, 'address_id' => $address, 'total' => 7000])->assertStatus(422)->assertJsonPath('reason', 'min_order');
        $store->update(['min_order' => 0, 'paused_until' => now()->addHour()]);
        $this->order($store, $auth, ['lines' => $line, 'address_id' => $address, 'total' => 7000])->assertStatus(422)->assertJsonPath('reason', 'paused');
        $store->update(['paused_until' => null]);
        $burger->update(['available' => false]);
        $this->order($store, $auth, ['lines' => $line, 'address_id' => $address, 'total' => 7000])->assertStatus(422)->assertJsonPath('reason', 'sold_out');
        $this->assertSame(0, ChannelOrder::count());
    }

    public function test_the_fee_grows_with_the_distance_and_goes_over_a_total_or_with_a_code(): void
    {
        $store = $this->shop(['free_over' => 12000]);
        $burger = $this->dish();
        [, $auth, $address] = $this->customer();
        $quote = fn (int $n, array $extra = []) => $this->postJson(route('api.v1.market.quote', $store), $extra + ['lines' => [['product_id' => $burger->id, 'quantity' => $n]], 'lat' => 35.4710, 'lng' => 44.3960], $auth)->assertOk()->json('quote');

        $this->assertSame(1000, $quote(1)['delivery_fee']);
        $this->assertSame(1000 + 3 * 250, $quote(1, ['lat' => 35.5200, 'lng' => 44.3950])['delivery_fee']); // 5.6 km
        $this->assertSame(0, $quote(2)['delivery_fee']);
        $this->assertSame(0, $quote(1, ['pickup' => true])['delivery_fee']);

        Coupon::create(['code' => 'FREE', 'title' => 'Free', 'fee' => 0, 'per_account' => 1]);
        $this->assertSame(0, $quote(1, ['code' => 'free'])['delivery_fee']);
        $this->assertNotNull($quote(1, ['code' => 'NOPE'])['coupon_error']);

        $body = ['lines' => [['product_id' => $burger->id, 'quantity' => 1]], 'address_id' => $address, 'code' => 'FREE', 'total' => 6000];
        $uuid = $this->order($store, $auth, $body)->assertCreated()->assertJsonPath('order.delivery_fee', 0)->json('order.uuid');
        $this->order($store, $auth, $body)->assertStatus(422)->assertJsonPath('reason', 'coupon');
        // Cancelled before the restaurant took it: the code is theirs again.
        $this->postJson(route('api.v1.market.orders.cancel', $uuid), [], $auth)->assertOk()->assertJsonPath('order.state', 'cancelled');
        $this->order($store, $auth, $body)->assertCreated();
    }

    public function test_customers_tokens_and_orders_stay_apart_from_staff_and_from_each_other(): void
    {
        $store = $this->shop();
        $burger = $this->dish();
        [, $auth, $address] = $this->customer();
        $uuid = $this->order($store, $auth, ['lines' => [['product_id' => $burger->id, 'quantity' => 1]], 'address_id' => $address, 'total' => 7000])->json('order.uuid');
        [, $other] = $this->customer('07801112233');

        $this->getJson(route('api.v1.market.orders.show', $uuid), $other)->assertNotFound();
        $this->postJson(route('api.v1.market.orders.cancel', $uuid), [], $other)->assertNotFound();
        $this->putJson(route('api.v1.market.addresses.update', $address), ['label' => 'x', 'details' => 'x'], $other)->assertNotFound();
        $this->getJson(route('api.v1.market.orders.index'), $other)->assertJsonPath('orders', []);
        $this->getJson(route('api.v1.market.orders.index'))->assertUnauthorized();
        // A customer's token is nothing to the staff API.
        $this->getJson('/api/v1/me', $auth)->assertUnauthorized();
        $this->getJson(route('api.v1.partner.index'), $auth)->assertUnauthorized();

        $this->postJson(route('api.v1.market.auth.login'), ['phone' => '+964 770 123 4567', 'password' => 'wrong'])->assertStatus(422);
        $this->postJson(route('api.v1.market.auth.login'), ['phone' => '+964 770 123 4567', 'password' => 'secret1'])->assertOk();
        $this->postJson(route('api.v1.market.auth.register'), ['name' => 'Again', 'phone' => '7701234567', 'password' => 'secret1'])->assertStatus(422);

        $this->deleteJson(route('api.v1.market.me.destroy'), ['password' => 'secret1'], $auth)->assertOk();
        $this->getJson(route('api.v1.market.me'), $auth)->assertUnauthorized();
        $this->assertDatabaseHas('market_orders', ['uuid' => $uuid, 'account_id' => null]);
    }

    public function test_a_code_proves_the_number_once_the_shop_can_send_messages(): void
    {
        foreach (['messaging.sms_mode' => 'always', 'messaging.sms_driver' => 'http', 'messaging.sms_url' => 'https://sms.example.com/send'] as $key => $value) {
            Setting::put($key, $value);
        }
        $code = null;
        Http::fake(function ($request) use (&$code) {
            preg_match('/\b(\d{6})\b/', $request->body(), $m);
            $code = $m[1] ?? null;

            return Http::response(['ok' => true]);
        });
        if (! app(MessageSender::class)->automatic()) {
            $this->fail('The SMS settings changed: this test needs a shop that sends by itself.');
        }
        $body = ['name' => 'Sara', 'phone' => '07701234567', 'password' => 'secret1'];
        $this->postJson(route('api.v1.market.auth.register'), $body)->assertStatus(422)->assertJsonValidationErrors('code');
        $this->postJson(route('api.v1.market.auth.code'), ['phone' => '07701234567'])->assertOk()->assertJsonPath('required', true);
        $this->assertNotNull($code);
        $this->postJson(route('api.v1.market.auth.register'), $body + ['code' => '000000'])->assertStatus(422);
        $this->postJson(route('api.v1.market.auth.register'), $body + ['code' => $code])->assertCreated()->assertJsonPath('account.verified', true);
    }

    public function test_an_errand_goes_straight_to_the_drivers(): void
    {
        [, $auth] = $this->customer();
        $places = ['pickup' => ['address' => 'Mall', 'phone' => '07705554433', 'lat' => 35.4700, 'lng' => 44.3950], 'dropoff' => ['address' => 'Home', 'lat' => 35.4710, 'lng' => 44.3960]];
        $fee = $this->postJson(route('api.v1.market.errands.quote'), $places)->assertOk()->json('quote.fee');
        $this->assertSame(3000, $fee);
        $this->postJson(route('api.v1.market.errands.store'), $places + ['key' => 'errand-1', 'type' => 'deliver', 'what' => 'A bag', 'fee' => $fee], $auth)->assertCreated()
            ->assertJsonPath('order.kind', 'errand')->assertJsonPath('order.state', 'ready')->assertJsonPath('order.total', 3000);

        $user = User::factory()->role('driver')->create();
        Driver::create(['name' => 'Ali', 'user_id' => $user->id, 'is_online' => true]);
        $res = $this->actingAs($user, 'sanctum')->getJson(route('api.v1.driver.home'))->assertOk()->assertJsonPath('pool.0.errand.what', 'A bag')->assertJsonPath('pool.0.pickup.address', 'Mall');
        $this->assertArrayNotHasKey('phone', $res->json('pool.0.pickup'));
        $this->postJson(route('api.v1.driver.take', $res->json('pool.0.uuid')))->assertOk()->assertJsonPath('runs.0.pickup.phone', '07705554433');
    }

    public function test_opening_hours_follow_the_shops_clock_and_pass_midnight(): void
    {
        $store = $this->shop(['hours' => array_fill(0, 7, ['18:00', '02:00'])]);
        $at = fn (string $local) => CarbonImmutable::parse($local, 'Asia/Baghdad');
        $this->assertTrue($store->inHours($at('2026-12-30 23:30')));
        $this->assertTrue($store->inHours($at('2026-12-30 01:30')));
        $this->assertFalse($store->inHours($at('2026-12-30 02:00')));
        $this->assertFalse($store->inHours($at('2026-12-30 12:00')));
    }

    public function test_managers_set_up_stores_banners_and_codes(): void
    {
        Storage::fake('public');
        $this->shop();
        $dish = $this->dish();
        $manager = User::factory()->role('manager')->create();
        $body = ['name' => 'Pizza', 'kind' => 'restaurant', 'tags' => ['بيتزا'], 'category_ids' => [$this->menu->id], 'min_order' => 0, 'delivery_fee' => 1500, 'base_km' => 3, 'fee_per_km' => 250, 'prep_min' => 10, 'prep_max' => 20, 'is_active' => true,
            'hours' => [['10:00', '23:00'], null, ['10:00', '23:00'], ['10:00', '23:00'], ['10:00', '23:00'], ['10:00', '23:00'], ['10:00', '23:00']]];

        $this->actingAs($manager)->get(route('admin.market.index'))->assertOk()->assertInertia(fn ($p) => $p->component('Market::Index', false)->has('stores', 1));
        $this->post(route('admin.market.stores.save'), $body + ['logo_file' => UploadedFile::fake()->image('logo.png')])->assertSessionHasNoErrors();
        $store = Store::where('name', 'Pizza')->sole();
        Storage::disk('public')->assertExists($store->logo_path);
        $this->assertNull($store->hours[1]);
        $this->post(route('admin.market.stores.save', $store), ['name' => 'Pizza 2'] + $body)->assertSessionHasNoErrors();
        $this->assertSame('Pizza 2', $store->refresh()->name);
        $this->assertNotNull($store->logo_path);

        $this->post(route('admin.market.banners.save'), ['title' => 'Offer', 'is_active' => true])->assertSessionHasNoErrors();
        $this->post(route('admin.market.coupons.save'), ['code' => 'eid', 'title' => 'Eid', 'fee' => 0, 'min_order' => 0, 'per_account' => 1, 'is_active' => true])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('market_coupons', ['code' => 'EID']);
        $this->post(route('admin.market.products.save', $dish), ['description' => 'Fresh', 'art' => 'burger', 'is_popular' => true])->assertSessionHasNoErrors();
        $this->get(route('admin.market.menu', $store))->assertOk()->assertInertia(fn ($p) => $p->where('sections.0.items.0.description', 'Fresh'));
        $this->getJson(route('api.v1.market.home'))->assertJsonPath('popular.0.description', 'Fresh')->assertJsonPath('banners.0.title', 'Offer');
        $this->getJson(route('api.v1.market.search', ['q' => 'بيتزا']))->assertJsonPath('stores.0.name', 'Pizza 2');

        $this->actingAs(User::factory()->role('cashier')->create())->get(route('admin.market.index'))->assertForbidden();
        Setting::put('market.enabled', false);
        $this->getJson(route('api.v1.market.home'))->assertStatus(503);
    }

    public function test_the_demo_seeder_fills_the_app(): void
    {
        $this->seed(MarketSeeder::class);
        $this->assertSame(8, Store::count());
        $home = $this->getJson(route('api.v1.market.home'))->assertOk()->assertJsonCount(3, 'banners');
        $this->assertNotEmpty($home->json('popular'));
        $this->getJson(route('api.v1.market.stores.show', Store::where('name', 'برغر القلعة')->value('id')))->assertOk()->assertJsonPath('sections.0.items.0.name', 'برغر القلعة الدبل')->assertJsonCount(3, 'sections');
        $this->assertSame(0, MarketOrder::count());
    }

    public function test_sample_stores_with_photos_and_orders_load_and_leave_without_a_trace(): void
    {
        Storage::fake('public');
        $own = $this->shop(['name' => 'Own shop']);
        $this->dish();
        $hash = password_hash('try-it-out', PASSWORD_BCRYPT, ['cost' => 4]);

        $this->artisan('market:sample', ['--password-hash' => $hash])->assertSuccessful();
        $this->artisan('market:sample')->assertSuccessful(); // twice changes nothing
        $this->assertSame(6, ChannelOrder::count());
        $this->assertSame(0, Customer::count());

        $home = $this->getJson(route('api.v1.market.home'))->assertOk();
        $this->assertCount(9, $home->json('stores'));
        $burger = collect($home->json('stores'))->firstWhere('name', 'برغر القلعة');
        $this->assertStringContainsString('market/sample/', $burger['cover']);
        $menu = $this->getJson(route('api.v1.market.stores.show', $burger['id']))->assertOk()->json('sections');
        $this->assertStringContainsString('market/sample/', $menu[0]['items'][0]['image']);

        $token = $this->postJson(route('api.v1.market.auth.login'), ['phone' => '07700000001', 'password' => 'try-it-out'])->assertOk()->json('token');
        $this->assertCount(6, $this->getJson(route('api.v1.market.orders.index'), ['Authorization' => "Bearer $token"])->assertOk()->json('orders'));
        $driver = User::where('email', 'driver@nuqta.test')->firstOrFail();
        $this->assertTrue(password_verify('try-it-out', $driver->password));
        $this->assertNull($driver->pin);

        $this->assertCount(6, $this->getJson(route('api.v1.market.workers.index'))->json('workers'));
        // A server that loaded the sample before the app had job seekers gets them alone.
        Worker::query()->delete();
        Setting::put(MarketSeeder::MADE, array_diff_key(Setting::get(MarketSeeder::MADE), ['workers' => 1]));
        $this->artisan('market:sample')->assertSuccessful();
        $this->assertSame([6, 6], [Worker::count(), ChannelOrder::count()]);
        // Two sellers come with an empty store that customers do not see, and sign in with their phone.
        $this->assertSame(2, Store::where('is_partner', true)->where('is_active', false)->count());
        foreach (['07700000002', '07700000003'] as $phone) {
            $this->postJson(route('api.v1.partner.auth.login'), ['phone' => $phone, 'password' => 'try-it-out', 'device_name' => 'test'])->assertCreated();
        }

        $this->artisan('market:sample', ['--remove' => true])->assertSuccessful();
        $this->assertSame(0, Worker::count());
        $this->postJson(route('api.v1.partner.auth.login'), ['phone' => '07700000002', 'password' => 'try-it-out', 'device_name' => 'test'])->assertUnprocessable();
        $this->assertSame([$own->id], Store::pluck('id')->all());
        $this->assertSame(0, ChannelOrder::count());
        $this->assertSame(0, MarketOrder::count());
        $this->assertFalse(password_verify('try-it-out', $driver->refresh()->password));
        $this->assertSame([], Storage::disk('public')->allFiles('market/sample'));
        $this->artisan('market:sample')->assertSuccessful(); // and it can come back
        $this->assertSame(11, Store::count());
    }

    public function test_a_server_with_the_sample_gets_the_two_sellers_alone(): void
    {
        Storage::fake('public');
        $this->artisan('market:sample')->assertSuccessful();
        $this->artisan('market:sample', ['--remove' => true])->assertSuccessful();
        $this->seed(MarketSeeder::class);
        Setting::put(MarketSeeder::MADE, Setting::get(MarketSeeder::MADE) + ['workers' => []]);

        $this->artisan('market:sample', ['--password-hash' => password_hash('sellers-only', PASSWORD_BCRYPT, ['cost' => 4])])->assertSuccessful();
        $this->artisan('market:sample')->assertSuccessful();
        $this->assertSame(10, Store::count());
        $this->assertSame(0, ChannelOrder::count());
        $token = $this->postJson(route('api.v1.partner.auth.login'), ['phone' => '07700000003', 'password' => 'sellers-only', 'device_name' => 'test'])->assertCreated()->json('token');
        $store = Store::where('name', 'محل التجربة')->value('id');
        $this->getJson("/api/v1/partner/stores/$store/menu", ['Authorization' => "Bearer $token"])->assertOk();
        $this->assertFalse(password_verify('sellers-only', User::where('email', 'restaurant@nuqta.test')->value('password')));
    }
}
