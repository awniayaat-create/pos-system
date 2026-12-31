<?php

namespace Tests\Feature;

use App\Models\Setting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request as ClientRequest;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Modules\Catalog\Contracts\ProductCatalog;
use Modules\Catalog\Models\Category;
use Modules\Catalog\Models\Product;
use Modules\Catalog\Models\Tax;
use Modules\Channels\Contracts\ChannelOrders;
use Modules\Channels\Models\Channel;
use Modules\Channels\Models\ChannelOrder;
use Modules\Market\Models\Change;
use Modules\Market\Models\Coupon;
use Modules\Market\Models\Due;
use Modules\Market\Models\LinkItem;
use Modules\Market\Models\Store;
use Modules\Market\Models\StoreLink;
use Modules\Market\Services\StoreLinks;
use Modules\Orders\Models\Order;
use Modules\WameedLink\Models\WameedOrder;
use Modules\WameedLink\Services\WameedSync;
use Modules\WameedLink\Support\Link;
use Tests\Support\PosFixtures;
use Tests\TestCase;

/**
 * A store's own Nuqta and Wameed, both ends. This one app plays the two: calls to wameed.test are answered by the test
 * kernel. The store's own products sit in its category "Grills", what customers see in the store's branch at Wameed.
 */
class WameedLinkTest extends TestCase
{
    use PosFixtures, RefreshDatabase;

    private User $manager;

    private Store $store;

    private Category $grills;

    private bool $offline = false;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');
        $this->manager = User::factory()->role('manager')->create();
        $this->grills = Category::create(['name' => 'Grills', 'pos_visible' => true]);
        $root = Category::create(['name' => 'Omar Grill', 'pos_visible' => true]);
        $this->store = Store::create(['name' => 'Omar Grill', 'category_ids' => [$root->id], 'root_category_id' => $root->id, 'is_partner' => true, 'is_active' => true, 'commission' => 10,
            'lat' => 35.47, 'lng' => 44.395, 'delivery_fee' => 1000, 'base_km' => 3, 'fee_per_km' => 250, 'min_order' => 0]);
        $this->store->users()->attach(User::factory()->role('seller')->create());

        Http::fake(function (ClientRequest $request) {
            if ($this->offline) {
                throw new ConnectionException('no route');
            }
            $this->app['auth']->forgetGuards();
            $headers = ['HTTP_AUTHORIZATION' => $request->header('Authorization')[0] ?? '', 'HTTP_ACCEPT' => 'application/json'];
            $path = parse_url($request->url(), PHP_URL_PATH);
            if ($request->isMultipart()) {
                $parts = array_column($request->data(), null, 'name');
                $file = UploadedFile::fake()->createWithContent('p.jpg', $parts['photo']['contents']);
                $response = $this->call('POST', $path, ['ref' => $parts['ref']['contents']], [], ['photo' => $file], $headers);
            } else {
                $response = $this->call($request->method(), $path, [], [], [], $headers + ['CONTENT_TYPE' => 'application/json'], $request->body());
            }

            return Http::response($response->getContent(), $response->getStatusCode(), ['Content-Type' => 'application/json']);
        });
    }

    private function link(bool $trusted = true): string
    {
        $this->store->update(['auto_approve' => $trusted]);
        $code = $this->actingAs($this->manager)->postJson(route('admin.market.sellers.link', $this->store))->assertOk()->json('code');
        // The same server under another name.
        $data = json_decode(base64_decode(strtr(substr($code, 5), '-_', '+/')), true);
        $code = 'WMD1.'.rtrim(strtr(base64_encode(json_encode(['url' => 'https://wameed.test'] + $data)), '+/', '-_'), '=');
        $this->post(route('admin.wameed-link.connect'), ['code' => $code])->assertSessionHasNoErrors();
        Link::saveOptions([$this->grills->id], false);

        return $code;
    }

    private function dish(string $name, int $price, array $extra = []): Product
    {
        return $this->product($price, $extra + ['name' => $name, 'category_id' => $this->grills->id, 'type' => 'consumable']);
    }

    private function sync(): array
    {
        $this->travel(3)->seconds(); // the catalog's version counts in seconds
        $result = app(WameedSync::class)->run(now: true);
        $this->assertTrue($result['ok'], (string) $result['error']);

        return $result;
    }

    /** The item customers see. */
    private function there(Product $mine): ?Product
    {
        return Product::find(LinkItem::where('ref', (string) $mine->id)->value('product_id'));
    }

    /** @return array{0: array<string, string>, 1: string} the customer's header and the order's uuid */
    private function customerOrders(array $lines, int $total, array $extra = []): array
    {
        static $n = 0;
        $this->app['auth']->forgetGuards();
        $auth = ['Authorization' => 'Bearer '.$this->postJson(route('api.v1.market.auth.register'), ['name' => 'Sara', 'phone' => '0770123450'.$n++, 'password' => 'secret1'])->assertCreated()->json('token')];
        $address = $this->postJson(route('api.v1.market.addresses.store'), ['label' => 'Home', 'area' => 'Wasiti', 'details' => 'Street 5', 'lat' => 35.471, 'lng' => 44.396], $auth)->json('id');
        $uuid = $this->postJson(route('api.v1.market.orders.store', $this->store), $extra + ['key' => 'key-'.bin2hex(random_bytes(6)), 'lines' => $lines, 'address_id' => $address, 'total' => $total], $auth)->assertCreated()->json('order.uuid');

        return [$auth, $uuid];
    }

    private function mine(string $uuid): ?ChannelOrder
    {
        return ChannelOrder::where('external_id', $uuid)->first();
    }

    private function stateThere(string $uuid): string
    {
        return ChannelOrder::where('uuid', $uuid)->value('state');
    }

    public function test_products_are_entered_once_and_wait_for_approval_like_a_sellers(): void
    {
        $this->link(trusted: false);
        $kebab = $this->dish('Kebab', 8000);
        $tikka = $this->dish('Tikka', 0);
        foreach (['Half' => 5000, 'Full' => 9000] as $size => $price) {
            $this->dish("Tikka - $size", $price, ['parent_id' => $tikka->id, 'variant' => $size]);
        }
        $this->dish('Lamb by weight', 20000, ['weighable' => true]);
        $taxed = $this->dish('Taxed', 1000);
        $taxed->taxes()->attach(Tax::create(['name' => 'VAT', 'type' => 'percent', 'amount' => '10', 'price_include' => false, 'is_active' => true]));
        $this->product(500, ['name' => 'Bag', 'category_id' => Category::create(['name' => 'Back room', 'pos_visible' => true])->id]);

        $this->sync();
        $this->assertSame(['Kebab', 'Tikka'], Change::orderBy('id')->get()->pluck('data.name')->sort()->values()->all());
        $this->assertNull($this->there($kebab));
        $this->assertSame(['tax_on_top', 'weighed'], collect(Link::state()['left_out'])->pluck('why')->sort()->values()->all());
        $this->assertSame(2, Link::state()['hello']['waiting']);

        // Asked for once, not with every exchange.
        $rev = Change::max('rev');
        Link::remember(['menu_hash' => null]);
        $this->sync();
        $this->assertSame([2, $rev], [Change::count(), Change::max('rev')]);

        $this->actingAs($this->manager)->post(route('admin.market.sellers.approve'), ['changes' => Change::get(['id', 'rev'])->toArray()])->assertSessionHas('success');
        $this->sync();
        $this->assertSame(8000, $this->there($kebab)->price);
        $this->assertSame([5000, 9000], $this->there($tikka)->variants()->pluck('price')->sort()->values()->all());

        // A price sent back is not sent again until the store changes it.
        $kebab->update(['price' => 9999]);
        $this->sync();
        $change = Change::where('state', 'pending')->sole();
        $this->assertSame($this->there($kebab)->id, $change->target_id);
        $this->actingAs($this->manager)->post(route('admin.market.sellers.reject', $change), ['reason' => 'Too much', 'rev' => $change->rev])->assertSessionHas('success');
        Link::remember(['menu_hash' => null]);
        $this->sync();
        $this->assertSame('rejected', $change->refresh()->state);
        $this->assertSame([['name' => 'Kebab', 'reason' => 'Too much']], Link::state()['hello']['rejected']);
        $kebab->update(['price' => 8500]);
        $this->sync();
        $this->assertSame(['pending', 8500], [$change->refresh()->state, $change->data['price']]);
    }

    public function test_sold_out_taken_off_and_photos_follow_and_an_item_typed_there_before_is_not_doubled(): void
    {
        $typed = $this->product(7000, ['name' => 'kebab ', 'category_id' => $this->store->root_category_id]);
        $this->link();
        Storage::disk('public')->put('products/kebab.jpg', UploadedFile::fake()->image('k.jpg', 60, 60)->get());
        $kebab = $this->dish('Kebab', 8000, ['image_path' => 'products/kebab.jpg']);
        $cola = $this->dish('Cola', 1000, ['type' => 'stockable']);
        $this->sync();
        $this->assertSame($typed->id, $this->there($kebab)->id);
        $this->assertSame(8000, $typed->refresh()->price);
        $this->assertStringEndsWith('.webp', $typed->image_path);
        $this->assertSame([], Link::state()['photos']);
        $path = $typed->image_path;

        app(ProductCatalog::class)->setAvailable($kebab->id, false);
        $this->sync();
        $this->assertFalse($typed->refresh()->available);
        $this->assertSame($path, $typed->image_path);

        // Counted stock at zero, once the shop asks for it.
        $this->assertTrue($this->there($cola)->available);
        Link::saveOptions([$this->grills->id], true);
        $this->sync();
        $this->assertFalse($this->there($cola)->available);

        $there = $this->there($cola);
        $cola->delete();
        $this->sync();
        $this->assertSoftDeleted($there);
        $this->assertNotNull($typed->fresh());

        // The seller's phone may not change what the tills would change back.
        $this->app['auth']->forgetGuards();
        $seller = $this->store->users()->sole();
        $this->actingAs($seller, 'sanctum')->postJson(route('api.v1.partner.seller.items.save', $this->store), ['name' => 'X', 'section' => 'Y', 'price' => 5])->assertStatus(422);
        $this->postJson(route('api.v1.partner.seller.details', $this->store), ['phone' => '07701112233'])->assertOk();
    }

    public function test_an_order_reaches_the_till_its_steps_go_back_and_the_driver_finishes_it(): void
    {
        $this->link();
        $kebab = $this->dish('Kebab', 8000);
        $tikka = $this->dish('Tikka', 0);
        $full = $this->dish('Tikka - Full', 9000, ['parent_id' => $tikka->id, 'variant' => 'Full']);
        $this->sync();
        $this->store->update(['offer_percent' => 10, 'offer_min' => 0]);
        $fullThere = $this->there($tikka)->variants()->sole();
        [, $uuid] = $this->customerOrders([['product_id' => $this->there($kebab)->id, 'quantity' => 2, 'note' => 'no onion'], ['product_id' => $fullThere->id, 'quantity' => 1]], 22500 + 1000);

        // Dearer and sold out here since: the customer's price stands and the order still comes in.
        $kebab->update(['price' => 8800, 'available' => false]);
        $this->assertSame(1, $this->sync()['orders']);
        $this->assertSame(0, $this->sync()['orders']);
        $mine = $this->mine($uuid);
        $this->assertSame([[$kebab->id, 8000], [$full->id, 9000]], array_map(fn ($l) => [$l['product_id'], $l['unit_price']], $mine->lines));
        $this->assertSame(['new', 22500, true, 'no onion'], [$mine->state, $mine->total, $mine->prepaid, $mine->lines[0]['note']]);
        $this->assertStringContainsString('Wasiti', $mine->address);

        // Accepted while the internet is down: it is told when the line is back.
        $this->offline = true;
        app(ChannelOrders::class)->acceptOrder($mine->uuid);
        $this->assertSame(['new', 'accepted'], [$this->stateThere($uuid), WameedOrder::sole()->want]);
        $this->assertFalse(app(WameedSync::class)->run(now: true)['ok']);
        $this->offline = false;
        $this->sync();
        $this->assertSame(['accepted', null, 'accepted'], [$this->stateThere($uuid), WameedOrder::sole()->want, $mine->refresh()->state]);
        app(ChannelOrders::class)->markReady($mine->uuid);
        $this->assertSame('ready', $this->stateThere($uuid));

        app(ChannelOrders::class)->dispatch($uuid, 'Ali');
        $this->sync();
        $this->assertSame(['out', 'Ali'], [$mine->refresh()->state, $mine->courier]);
        app(ChannelOrders::class)->delivered($uuid);
        $this->sync();
        $this->assertSame('delivered', $mine->refresh()->state);
        $this->assertTrue(WameedOrder::sole()->done);
        // What the till sold is what Wameed's account says the store sold.
        $this->assertSame([$mine->total, 2250], [Due::sole()->sales, Due::sole()->commission]);

        // And the register takes it as paid by Wameed, at the agreed prices.
        $session = $this->openSession($this->manager);
        $lines = array_map(fn ($l) => ['product_id' => $l['product_id'], 'quantity' => $l['quantity'], 'unit_price' => $l['unit_price'], 'discount_amount' => $l['discount_amount'] ?? 0], $mine->lines);
        $this->actingAs($this->manager)->postJson(route('pos.orders.sync'), ['orders' => [$this->orderPayload($session, $lines, [['method_id' => $this->cardId(), 'amount' => 22500]], ['client_uuid' => $mine->uuid, 'channel' => 'wameed'])]])
            ->assertOk()->assertJsonPath('results.0.status', 'accepted');
        $this->assertSame([22500, []], [Order::sole()->total, Order::sole()->flags ?? []]);
        $this->assertNotNull($mine->refresh()->paid_at);
    }

    public function test_cancelling_on_either_side_and_a_code_paid_by_wameed(): void
    {
        $this->link();
        $kebab = $this->dish('Kebab', 8000);
        $this->sync();
        $line = [['product_id' => $this->there($kebab)->id, 'quantity' => 1]];
        Coupon::create(['code' => 'EAT', 'title' => 'Eat', 'gives' => 'food', 'fee' => 0, 'percent' => 50, 'per_account' => 1, 'is_active' => true]);

        [$auth, $first] = $this->customerOrders($line, 5000, ['code' => 'EAT']);
        [, $second] = $this->customerOrders($line, 9000);
        $this->sync();
        $this->assertSame(8000, $this->mine($first)->total); // the gift is Wameed's, not the store's

        // The customer changes their mind first; the till says yes a moment later, not knowing.
        $this->postJson(route('api.v1.market.orders.cancel', $first), [], $auth)->assertOk();
        app(ChannelOrders::class)->acceptOrder($this->mine($first)->uuid);
        $this->sync();
        $this->assertSame('cancelled', $this->mine($first)->state);

        app(ChannelOrders::class)->cancelOrder($this->mine($second)->uuid, 'No charcoal');
        $this->assertSame('cancelled', $this->stateThere($second));
        $this->assertSame('No charcoal', ChannelOrder::where('uuid', $second)->value('cancel_reason'));
        $this->sync();
        $this->assertSame(0, WameedOrder::where('done', false)->count());
    }

    public function test_picked_up_orders_are_paid_and_finished_at_the_till_and_an_unknown_item_still_arrives(): void
    {
        $this->link();
        $kebab = $this->dish('Kebab', 8000);
        $this->sync();
        $only = $this->product(3000, ['name' => 'Only there', 'category_id' => $this->store->root_category_id]);
        [, $uuid] = $this->customerOrders([['product_id' => $this->there($kebab)->id, 'quantity' => 1], ['product_id' => $only->id, 'quantity' => 1]], 11000, ['pickup' => true, 'address_id' => null]);
        $this->sync();
        $mine = $this->mine($uuid);
        $this->assertSame([false, null, 11000], [$mine->prepaid, $mine->address, $mine->total]);
        $this->assertSame('Only there', $mine->lines[1]['note']);

        app(ChannelOrders::class)->acceptOrder($mine->uuid);
        app(ChannelOrders::class)->markReady($mine->uuid);
        app(ChannelOrders::class)->delivered($mine->uuid);
        $this->assertSame('delivered', $this->stateThere($uuid));
        $this->assertTrue(Due::sole()->cash_at_store);
    }

    public function test_busy_at_the_till_closes_the_store_and_a_phone_that_paused_it_is_left_alone(): void
    {
        $this->link();
        $this->dish('Kebab', 8000);
        $this->sync();
        $channel = Channel::where('code', 'wameed')->sole();
        $this->actingAs($this->manager)->postJson(route('pos.channels.pause', $channel), ['minutes' => 30])->assertOk();
        $this->sync();
        $this->assertTrue($this->store->refresh()->isPaused());
        $this->actingAs($this->manager)->postJson(route('pos.channels.pause', $channel), ['minutes' => 0])->assertOk();
        $this->sync();
        $this->assertFalse($this->store->refresh()->isPaused());

        $this->store->update(['paused_until' => now()->addHour()]);
        $this->sync();
        $this->assertTrue($this->store->refresh()->isPaused());
    }

    public function test_the_key_opens_one_store_only_and_an_old_code_stops(): void
    {
        $old = $this->link();
        $other = Store::create(['name' => 'Other', 'is_partner' => true, 'is_active' => true]);
        $kebab = $this->dish('Kebab', 8000);
        $this->sync();
        [, $uuid] = $this->customerOrders([['product_id' => $this->there($kebab)->id, 'quantity' => 1]], 9000);

        $this->app['auth']->forgetGuards();
        $code = app(StoreLinks::class)->issue($other, $this->manager->id);
        $token = json_decode(base64_decode(strtr(substr($code, 5), '-_', '+/')), true)['token'];
        $auth = ['Authorization' => 'Bearer '.$token];
        $this->postJson(route('api.v1.market-link.orders'), ['following' => [$uuid]], $auth)->assertOk()->assertJsonPath('orders', []);
        $this->postJson(route('api.v1.market-link.orders.move', $uuid), ['state' => 'cancelled'], $auth)->assertNotFound();
        $this->postJson(route('api.v1.market-link.menu'), ['items' => [], 'refs' => []], $auth)->assertStatus(422);
        $this->postJson(route('api.v1.market-link.hello'), ['installation' => 'x', 'currency' => 'XXX'], $auth)->assertStatus(422);
        $this->postJson(route('api.v1.market-link.orders'), [], ['Authorization' => 'Bearer 1.wrong'])->assertUnauthorized();

        app(StoreLinks::class)->issue($this->store, $this->manager->id);
        $this->assertFalse(app(WameedSync::class)->run(now: true)['ok']);
        $this->assertNotNull(Link::state()['retry_at']);
        try {
            app(WameedSync::class)->connect(Link::read($old));
            $this->fail('The old code still works.');
        } catch (RequestException $e) {
            $this->assertSame(401, $e->response->status());
        }
        $this->actingAs($this->manager)->post(route('admin.wameed-link.connect'), ['code' => 'WMD1.nonsense'])->assertSessionHasErrors('code');
        $this->actingAs(User::factory()->role('cashier')->create())->get(route('admin.wameed-link.show'))->assertForbidden();

        $this->actingAs($this->manager)->get(route('admin.wameed-link.show'))->assertOk()->assertInertia(fn ($p) => $p->where('linked', true)->where('host', 'wameed.test')->missing('token'));
        $this->assertStringNotContainsString(explode('.', $token)[1], json_encode(Setting::allSettings()));
        $this->delete(route('admin.market.sellers.unlink', $this->store))->assertSessionHas('success');
        $this->assertSame(1, StoreLink::count());
        $this->assertNotNull($this->store->fresh());
    }
}
