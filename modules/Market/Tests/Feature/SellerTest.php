<?php

namespace Modules\Market\Tests\Feature;

use App\Core\Export\Xlsx;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Modules\Catalog\Models\Category;
use Modules\Catalog\Models\Product;
use Modules\Channels\Contracts\ChannelOrders;
use Modules\Channels\Events\ChannelOrderChanged;
use Modules\Market\Models\Application;
use Modules\Market\Models\Change;
use Modules\Market\Models\Due;
use Modules\Market\Models\Store;
use Tests\Support\PosFixtures;
use Tests\TestCase;

/** Outside sellers: joining, their own menu, the management's approval, Excel files and their account. */
class SellerTest extends TestCase
{
    use PosFixtures, RefreshDatabase;

    private User $manager;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');
        $this->manager = User::factory()->role('manager')->create();
    }

    /** @return array{0: Store, 1: array<string, string>, 2: User} an accepted seller, signed in */
    private function seller(string $phone = '07709998877', string $business = 'Omar Grill', float $commission = 10): array
    {
        $a = Application::create(['kind' => 'store', 'name' => 'Omar', 'phone' => $phone, 'city' => 'Kirkuk', 'business' => $business, 'business_kind' => 'restaurant']);
        $access = $this->actingAs($this->manager)->postJson(route('admin.market.applications.accept', $a), ['commission' => $commission])->assertOk()->json('access');
        $this->app['auth']->forgetGuards();
        $token = $this->postJson(route('api.v1.partner.auth.activate'), ['phone' => $phone, 'code' => $access['code'], 'password' => 'my-own-pass', 'device_name' => 'phone'])->assertCreated()->json('token');

        return [$a->refresh()->store_id ? Store::find($a->store_id) : null, ['Authorization' => "Bearer $token"], User::find($a->user_id)];
    }

    /** As the seller's phone: no one else's session. */
    private function as(array $auth): static
    {
        $this->app['auth']->forgetGuards();

        return $this->withHeaders($auth);
    }

    private function approveAll(): void
    {
        $this->app['auth']->forgetGuards();
        $this->actingAs($this->manager)->post(route('admin.market.sellers.approve'), ['changes' => Change::where('state', 'pending')->get(['id', 'rev'])->toArray()])->assertSessionHas('success');
    }

    public function test_accepting_opens_the_account_and_the_store_and_the_code_works_once(): void
    {
        $a = Application::create(['kind' => 'store', 'name' => 'Omar', 'phone' => '0770 999 8877', 'city' => 'Kirkuk', 'business' => 'Omar Grill', 'business_kind' => 'restaurant']);
        $this->actingAs($this->manager)->postJson(route('admin.market.applications.accept', $a), ['commission' => 12.5])->assertOk()->assertJsonPath('access.phone', '07709998877');
        $this->postJson(route('admin.market.applications.accept', $a))->assertStatus(422);
        $store = Store::sole();
        $this->assertTrue($store->is_partner && ! $store->is_active && $store->commission === 12.5);
        $user = $store->users()->sole();
        $this->assertSame('seller', $user->role);
        $this->assertDatabaseMissing('activity_logs', ['action' => 'market_access.code_issued', 'meta->code' => true]);

        // A new code replaces the first.
        $code = $this->postJson(route('admin.market.sellers.access', [$store, $user]))->assertOk()->json('access.code');
        $this->postJson(route('admin.market.sellers.access', [$store, $this->manager]))->assertNotFound();
        $this->app['auth']->forgetGuards();
        $body = ['phone' => '+964 770 999 8877', 'password' => 'my-own-pass', 'device_name' => 'phone'];
        $this->postJson(route('api.v1.partner.auth.activate'), ['code' => '00000000'] + $body)->assertJsonValidationErrors('code');
        $token = $this->postJson(route('api.v1.partner.auth.activate'), ['code' => $code] + $body)->assertCreated()->json('token');
        $this->postJson(route('api.v1.partner.auth.activate'), ['code' => $code] + $body)->assertJsonValidationErrors('code');
        $this->postJson(route('api.v1.partner.auth.login'), ['phone' => '07709998877', 'password' => 'wrong', 'device_name' => 'x'])->assertStatus(422);
        $this->postJson(route('api.v1.partner.auth.login'), ['phone' => '07709998877', 'password' => 'my-own-pass', 'device_name' => 'x'])->assertCreated()->assertJsonPath('user.role', 'seller');
        $this->getJson(route('api.v1.partner.index'), ['Authorization' => "Bearer $token"])->assertOk()->assertJsonPath('stores.0.active', false)->assertJsonPath('stores.0.partner', true);

        // A seller has no way into the shop itself.
        foreach (['admin.market.index', 'admin.market.sellers.index', 'pos.index', 'admin.users.index'] as $page) {
            $this->actingAs($user)->get(route($page))->assertForbidden();
        }
        $this->get(route('dashboard'))->assertInertia(fn ($p) => $p->where('cards', []));
    }

    public function test_five_wrong_codes_end_it_and_a_driver_is_added_to_the_roster(): void
    {
        $a = Application::create(['kind' => 'driver', 'name' => 'Ali', 'phone' => '07701112222', 'city' => 'Kirkuk', 'age' => 25, 'vehicle' => 'car']);
        $code = $this->actingAs($this->manager)->postJson(route('admin.market.applications.accept', $a))->assertOk()->json('access.code');
        $this->assertDatabaseHas('drivers', ['name' => 'Ali', 'user_id' => $a->refresh()->user_id]);
        $body = ['phone' => '07701112222', 'password' => 'my-own-pass', 'device_name' => 'phone'];
        foreach (range(1, 5) as $i) {
            $this->postJson(route('api.v1.partner.auth.activate'), ['code' => 'nope'] + $body)->assertStatus(422);
        }
        $this->postJson(route('api.v1.partner.auth.activate'), ['code' => $code] + $body)->assertStatus(422);

        // One number, one kind of account.
        $b = Application::create(['kind' => 'store', 'name' => 'Ali', 'phone' => '07701112222', 'city' => 'Kirkuk', 'business' => 'Ali Shop', 'business_kind' => 'shop']);
        $this->postJson(route('admin.market.applications.accept', $b))->assertJsonValidationErrors('phone');
        $this->assertSame(0, Store::count());
        $this->assertSame(0, Category::where('name', 'Ali Shop')->count());
    }

    public function test_an_item_waits_for_approval_and_a_new_price_too(): void
    {
        [$store, $auth] = $this->seller();
        $item = ['name' => 'Kebab', 'section' => 'Grills', 'price' => 8000, 'description' => 'With bread'];
        $res = $this->as($auth)->post(route('api.v1.partner.seller.items.save', $store), $item + ['photo' => UploadedFile::fake()->image('k.jpg', 2400, 1800)], ['Accept' => 'application/json'])->assertOk();
        $res->assertJsonPath('items.0.id', null)->assertJsonPath('items.0.change.state', 'pending')->assertJsonPath('steps.items', false);
        $change = Change::sole();
        [$w] = getimagesizefromstring(Storage::disk('public')->get($change->data['photo']));
        $this->assertSame(1200, $w);
        $this->assertSame(0, Product::count());

        // The seller edits it after the manager opened the page: what was looked at is not what is there.
        $this->as($auth)->postJson(route('api.v1.partner.seller.items.save', $store), ['change_id' => $change->id, 'price' => 80000] + $item)->assertOk();
        $this->app['auth']->forgetGuards();
        $this->actingAs($this->manager)->post(route('admin.market.sellers.approve'), ['changes' => [['id' => $change->id, 'rev' => 1]]])->assertSessionHas('error');
        $this->assertSame(0, Product::count());
        $this->post(route('admin.market.sellers.reject', $change), ['reason' => 'Too dear', 'rev' => 2])->assertSessionHas('success');
        $this->as($auth)->getJson(route('api.v1.partner.seller.show', $store))->assertJsonPath('items.0.change.reason', 'Too dear');
        $this->as($auth)->postJson(route('api.v1.partner.seller.items.save', $store), ['change_id' => $change->id] + $item)->assertOk();
        $this->actingAs($this->manager)->get(route('admin.market.sellers.index'))->assertInertia(fn ($p) => $p->component('Market::Sellers', false)->has('changes', 1)->where('changes.0.wants.price', 8000)->where('changes.0.now', null)->where('sellers.0.waiting', 1));
        $this->approveAll();
        $kebab = Product::sole();
        $this->assertSame([8000, $change->data['photo']], [$kebab->price, $kebab->image_path]);
        Storage::disk('public')->assertExists($kebab->image_path);

        // The new price waits while customers keep the old one.
        $store->update(['lat' => 35.4, 'lng' => 44.3, 'is_active' => true]);
        $this->as($auth)->postJson(route('api.v1.partner.seller.items.save', $store), ['product_id' => $kebab->id, 'price' => 9000] + $item)->assertJsonPath('items.0.price', 8000)->assertJsonPath('items.0.change.wants.price', 9000);
        $this->getJson(route('api.v1.market.stores.show', $store))->assertJsonPath('sections.0.items.0.price', 8000);
        // Back to what it was: nothing waits any more.
        $this->as($auth)->postJson(route('api.v1.partner.seller.items.save', $store), ['product_id' => $kebab->id] + $item)->assertJsonPath('items.0.change', null);

        // A trusted seller's change shows at once, with sizes.
        $store->update(['auto_approve' => true]);
        $this->as($auth)->postJson(route('api.v1.partner.seller.items.save', $store), ['product_id' => $kebab->id, 'sizes' => [['name' => 'Half', 'price' => 5000], ['name' => 'Full', 'price' => 9000]]] + $item)->assertJsonPath('items.0.sizes.1.price', 9000)->assertJsonPath('items.0.change', null);
        $this->assertSame(['Kebab - Half' => 5000, 'Kebab - Full' => 9000], Product::whereNotNull('parent_id')->pluck('price', 'name')->all());
        $this->as($auth)->postJson(route('api.v1.partner.seller.items.save', $store), ['product_id' => $kebab->id, 'sizes' => [['name' => 'Full', 'price' => 9500]]] + $item)->assertJsonCount(1, 'items.0.sizes')->assertJsonPath('items.0.sizes.0.price', 9500);
        $this->as($auth)->deleteJson(route('api.v1.partner.seller.items.destroy', [$store, $kebab->id]))->assertJsonPath('items', []);
        $this->assertSoftDeleted($kebab);
    }

    public function test_a_seller_only_reaches_their_own_store(): void
    {
        [$mine, $auth] = $this->seller();
        [$other, $theirs] = $this->seller('07705554433', 'Other Grill');
        $this->as($theirs)->postJson(route('api.v1.partner.seller.items.save', $other), ['name' => 'Tikka', 'section' => 'Grills', 'price' => 7000])->assertOk();
        $change = Change::sole();
        $this->approveAll();
        $tikka = Product::sole();
        $house = $this->product(1000, ['name' => 'House cola']);

        $this->as($auth)->getJson(route('api.v1.partner.seller.show', $other))->assertNotFound();
        $this->as($auth)->getJson(route('api.v1.partner.seller.dues', $other))->assertNotFound();
        foreach ([$tikka->id, $house->id] as $product) {
            $this->as($auth)->postJson(route('api.v1.partner.seller.items.save', $mine), ['product_id' => $product, 'name' => 'Mine now', 'section' => 'x', 'price' => 1])->assertNotFound();
            $this->as($auth)->deleteJson(route('api.v1.partner.seller.items.destroy', [$mine, $product]))->assertNotFound();
        }
        $this->as($auth)->postJson(route('api.v1.partner.seller.sections.rename', [$mine, $tikka->category_id]), ['name' => 'Hacked'])->assertNotFound();
        $this->as($auth)->postJson(route('api.v1.partner.seller.items.save', $mine), ['change_id' => $change->id, 'name' => 'x', 'section' => 'x', 'price' => 1])->assertNotFound();

        // The shop's own restaurant is not edited from the phone, even by who runs it there.
        $own = Store::create(['name' => 'House', 'is_partner' => false, 'is_active' => true]);
        $own->users()->attach($cashier = User::factory()->role('cashier')->create());
        $this->app['auth']->forgetGuards();
        $this->flushHeaders()->actingAs($cashier, 'sanctum')->getJson(route('api.v1.partner.seller.show', $own))->assertNotFound();
    }

    public function test_the_store_fills_in_its_details_and_opens_once_it_can(): void
    {
        [$store, $auth] = $this->seller();
        $this->as($auth)->postJson(route('api.v1.partner.seller.open', $store))->assertStatus(422);
        $hours = array_fill(0, 7, ['10:00', '23:00']);
        $hours[5] = null;
        $this->as($auth)->post(route('api.v1.partner.seller.details', $store), ['hours' => json_encode($hours), 'phone' => '07709998877', 'lat' => '35.47', 'lng' => '44.39', 'description' => 'Charcoal', 'logo' => UploadedFile::fake()->image('l.png', 900, 900)], ['Accept' => 'application/json'])->assertOk()->assertJsonPath('store.change.wants.description', 'Charcoal');
        // Putting a word back takes it out of what waits; the rest still waits.
        $this->as($auth)->postJson(route('api.v1.partner.seller.details', $store), ['description' => ''])->assertOk()->assertJsonMissingPath('store.change.wants.description')->assertJsonPath('store.change.wants.lat', 35.47);
        $this->as($auth)->postJson(route('api.v1.partner.seller.details', $store), ['description' => 'Charcoal'])->assertOk();
        $store->refresh();
        $this->assertNull($store->hours[5]);
        $this->assertSame(['10:00', '23:00'], $store->hours[6]);
        $this->assertNull($store->lat); // waits
        foreach (['A', 'B', 'C'] as $name) {
            $this->as($auth)->postJson(route('api.v1.partner.seller.items.save', $store), ['name' => $name, 'section' => 'Menu', 'price' => 1000])->assertOk();
        }
        $this->as($auth)->postJson(route('api.v1.partner.seller.open', $store))->assertOk()->assertJsonPath('open_requested', true);
        $this->app['auth']->forgetGuards();
        $this->flushHeaders()->actingAs($this->manager)->post(route('admin.market.sellers.open', $store))->assertSessionHasErrors('store');
        $this->approveAll();
        $this->post(route('admin.market.sellers.open', $store))->assertSessionHasNoErrors();
        $store->refresh();
        $this->assertTrue($store->is_active && $store->logo_path !== null && $store->lat === 35.47);
        $this->getJson(route('api.v1.market.stores.show', $store))->assertOk()->assertJsonCount(3, 'sections.0.items');

        // The store form keeps the seller's section, however it is sent.
        $this->post(route('admin.market.stores.save', $store), ['name' => 'Omar Grill', 'kind' => 'restaurant', 'category_ids' => [], 'min_order' => 0, 'delivery_fee' => 0, 'base_km' => 3, 'fee_per_km' => 0, 'prep_min' => 10, 'prep_max' => 20, 'is_active' => 1, 'user_ids' => $store->users()->pluck('users.id')->all()])->assertSessionHasNoErrors();
        $this->assertSame([$store->root_category_id], $store->refresh()->category_ids);

        // A section's new name waits as well, and stays one of its own.
        $section = Category::where('parent_id', $store->root_category_id)->sole();
        $this->as($auth)->postJson(route('api.v1.partner.seller.sections.rename', [$store, $section->id]), ['name' => 'Grills'])->assertJsonPath('sections.0.change.wants', 'Grills');
        $this->approveAll();
        $this->assertSame('Grills · Omar Grill', $section->refresh()->name);
    }

    public function test_a_menu_comes_in_from_excel(): void
    {
        [$store, $auth] = $this->seller();
        $file = tempnam(sys_get_temp_dir(), 'm');
        (new Xlsx)->sheet('x', ['القسم', 'الصنف', 'الوصف', 'السعر', 'الأحجام'], [
            ['Grills', 'Kebab', 'With bread', 8000, ''], ['Grills', 'Tikka', '', '', 'half = 5000، full = 9000'], ['Drinks', 'Laban', '', '١٬٠٠٠', ''], ['Drinks', 'Water', '', 'free', ''], ['Drinks', 'laban', '', 500, ''],
        ])->save($file);
        $send = fn (bool $save) => $this->as($auth)->post(route('api.v1.partner.seller.import', $store), ['file' => new UploadedFile($file, 'menu.xlsx', null, null, true), 'save' => $save ? 1 : 0], ['Accept' => 'application/json']);
        $send(false)->assertOk()->assertJsonPath('counts', ['new' => 3, 'changed' => 0, 'same' => 0, 'error' => 2])->assertJsonPath('rows.2.price', 1000);
        $this->assertSame(0, Change::count());
        $send(true)->assertOk();
        $this->assertSame(3, Change::where('state', 'pending')->count());
        $send(true)->assertJsonPath('counts.same', 3); // sent twice: nothing doubles
        $this->approveAll();
        $this->assertSame(5, Product::count());
        $send(false)->assertJsonPath('counts.same', 3);

        // The management's own CSV shows at once.
        file_put_contents($file, "\xEF\xBB\xBFالقسم;الصنف;السعر\nGrills;Kebab;8,500\n");
        $this->app['auth']->forgetGuards();
        $this->flushHeaders()->actingAs($this->manager)->post(route('admin.market.sellers.import', $store), ['file' => new UploadedFile($file, 'menu.csv', null, null, true), 'save' => 1], ['Accept' => 'application/json'])->assertJsonPath('counts.changed', 1);
        $this->assertSame(8500, Product::where('name', 'Kebab')->sole()->price);
        $this->assertSame('With bread', \DB::table('market_product_details')->where('product_id', Product::where('name', 'Kebab')->value('id'))->value('description'));

        file_put_contents($file, 'hello');
        $send(false)->assertJsonValidationErrors('file');
        file_put_contents($file, "PK\x03\x04garbage");
        $send(false)->assertJsonValidationErrors('file');
        $this->get(route('market.menu-template'))->assertOk();
    }

    public function test_a_delivered_order_adds_to_the_stores_account_less_the_commission(): void
    {
        [$store, $auth] = $this->seller();
        $store->update(['auto_approve' => true, 'lat' => 35.47, 'lng' => 44.39, 'is_active' => true, 'offer_percent' => 10]);
        $id = $this->as($auth)->postJson(route('api.v1.partner.seller.items.save', $store), ['name' => 'Kebab', 'section' => 'Grills', 'price' => 10000])->json('items.0.id');
        $res = $this->flushHeaders()->postJson(route('api.v1.market.auth.register'), ['name' => 'Sara', 'phone' => '07701234567', 'password' => 'secret1']);
        $me = ['Authorization' => 'Bearer '.$res->json('token')];
        $address = $this->withHeaders($me)->postJson(route('api.v1.market.addresses.store'), ['label' => 'Home', 'area' => 'x', 'details' => 'y'])->json('id');
        $order = fn (array $more, int $total) => $this->withHeaders($me)->postJson(route('api.v1.market.orders.store', $store), $more + ['key' => bin2hex(random_bytes(8)), 'total' => $total, 'lines' => [['product_id' => $id, 'quantity' => 2]]])->assertCreated()->json('order.uuid');
        $orders = app(ChannelOrders::class);

        // 20,000 less the store's own 10% offer = 18,000; 10% commission = 1,800.
        $uuid = $order(['address_id' => $address], 19000);
        $orders->acceptOrder($uuid);
        $orders->dispatch($uuid, 'Ali');
        $this->assertSame(0, Due::count());
        $orders->delivered($uuid);
        $this->assertSame([18000, 1800, 16200], [Due::sole()->sales, Due::sole()->commission, Due::sole()->amount]);
        event(new ChannelOrderChanged($uuid, 'paid', 'qalaa'));
        $this->assertSame(1, Due::count());

        // Picked up and paid at the store: the store owes the commission.
        $uuid = $order(['pickup' => true], 18000);
        $orders->acceptOrder($uuid);
        $orders->markReady($uuid);
        $orders->delivered($uuid);
        $this->assertSame(-1800, Due::latest('id')->first()->amount);

        $this->app['auth']->forgetGuards();
        $this->flushHeaders()->actingAs($this->manager)->post(route('admin.market.sellers.dues', $store), ['kind' => 'payment', 'amount' => 14000, 'note' => 'Cash'])->assertSessionHasNoErrors();
        $this->post(route('admin.market.sellers.dues', $store), ['kind' => 'correction', 'amount' => 100])->assertSessionHasErrors('note');
        $this->get(route('admin.market.sellers.statement', $store))->assertOk();
        $this->delete(route('admin.market.stores.destroy', $store))->assertSessionHas('error');
        $this->as($auth)->getJson(route('api.v1.partner.seller.dues', $store))->assertJsonPath('balance', 400)->assertJsonPath('sales', 36000)->assertJsonPath('commission', 3600)->assertJsonPath('paid', 14000)->assertJsonCount(3, 'rows');
        $this->as($auth)->postJson(route('api.v1.partner.seller.items.save', $store), [])->assertStatus(422);
    }
}
