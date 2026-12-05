<?php

namespace Modules\Channels\Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Modules\Channels\Contracts\ChannelOrders;
use Modules\Channels\Models\Channel;
use Modules\Channels\Models\ChannelOrder;
use Tests\Support\PosFixtures;
use Tests\TestCase;

class ChannelsTest extends TestCase
{
    use PosFixtures, RefreshDatabase;

    private function app_(string $code = 'talabat', array $extra = []): array
    {
        $channel = Channel::create(['code' => $code, 'name' => 'Talabat', 'kind' => 'app', 'token' => 'secret-key-123', 'commission_percent' => 20] + $extra);

        return [$channel, ['Authorization' => 'Bearer secret-key-123']];
    }

    public function test_a_sold_out_item_leaves_the_cashier_the_menu_feed_and_new_app_orders(): void
    {
        $cashier = User::factory()->role('cashier')->create();
        $burger = $this->product(6000, ['sku' => 'BRG']);
        [, $auth] = $this->app_();

        $this->actingAs($cashier)->postJson(route('products.availability', $burger), ['available' => false])
            ->assertOk()->assertJsonPath('product.available', false);
        $this->assertDatabaseHas('activity_logs', ['action' => 'product.sold_out']);

        $this->getJson(route('pos.catalog', ['since' => 0]))->assertOk()
            ->assertJsonFragment(['id' => $burger->id, 'available' => false]);
        $this->getJson(route('api.v1.channels.menu', 'talabat'), $auth)->assertOk()
            ->assertJsonFragment(['sku' => 'BRG', 'available' => false]);

        $this->postJson(route('api.v1.channels.orders.store', 'talabat'), ['external_id' => 'T1', 'lines' => [['sku' => 'BRG', 'quantity' => 1]]], $auth)
            ->assertStatus(422)->assertJsonPath('reason', 'sold_out');

        $this->postJson(route('products.availability', $burger), ['available' => true])->assertOk();
        $this->postJson(route('api.v1.channels.orders.store', 'talabat'), ['external_id' => 'T1', 'lines' => [['sku' => 'BRG', 'quantity' => 1]]], $auth)
            ->assertCreated();
    }

    public function test_apps_need_their_key_and_an_order_sent_twice_is_kept_once(): void
    {
        $this->product(5000, ['sku' => 'PZ']);
        [, $auth] = $this->app_();
        $body = ['external_id' => 'A-77', 'customer' => ['name' => 'Ali', 'phone' => '07701234567', 'address' => 'Mansour, street 14'], 'lines' => [['sku' => 'PZ', 'quantity' => 2, 'note' => 'no onion']]];

        $this->postJson(route('api.v1.channels.orders.store', 'talabat'), $body)->assertUnauthorized();
        $this->postJson(route('api.v1.channels.orders.store', 'talabat'), $body, ['Authorization' => 'Bearer wrong'])->assertUnauthorized();

        $first = $this->postJson(route('api.v1.channels.orders.store', 'talabat'), $body, $auth)->assertCreated()
            ->assertJsonPath('order.state', 'new')->assertJsonPath('order.total', 10000)->json('order.uuid');
        $again = $this->postJson(route('api.v1.channels.orders.store', 'talabat'), $body, $auth)->json('order.uuid');
        $this->assertSame($first, $again);
        $this->assertSame(1, ChannelOrder::count());

        $this->postJson(route('api.v1.channels.orders.store', 'talabat'), ['external_id' => 'A-78', 'lines' => [['sku' => 'NOPE', 'quantity' => 1]]], $auth)
            ->assertStatus(422)->assertJsonPath('reason', 'unknown_items');
        $this->getJson(route('api.v1.channels.orders.show', ['talabat', 'A-77']), $auth)->assertOk()->assertJsonPath('order.state', 'new');
    }

    public function test_from_the_app_to_the_kitchen_to_the_driver_and_paid_at_the_register(): void
    {
        $cashier = User::factory()->role('cashier')->create();
        $session = $this->openSession($cashier);
        DB::table('kitchen_stations')->insert(['name' => 'Grill', 'category_ids' => '[]', 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
        $wrap = $this->product(4000, ['sku' => 'WRP']);
        [$channel, $auth] = $this->app_('talabat', ['payment_method_id' => $this->cardId()]);

        $uuid = $this->postJson(route('api.v1.channels.orders.store', 'talabat'), ['external_id' => 'X1', 'customer' => ['name' => 'Sara', 'address' => 'Karrada'], 'lines' => [['sku' => 'WRP', 'quantity' => 3]]], $auth)->json('order.uuid');

        $this->actingAs($cashier)->getJson(route('pos.channels.orders'))->assertOk()->assertJsonPath('orders.0.uuid', $uuid);
        $accepted = $this->postJson(route('pos.channels.move', [$uuid, 'accept']))->assertOk()->assertJsonPath('order.state', 'accepted');
        $this->assertCount(1, $accepted->json('kitchen'));
        $ticket = DB::table('kitchen_tickets')->where('reference', $uuid)->first();
        $this->assertNull($ticket->restaurant_ticket_id);
        $this->assertSame(3.0, (float) json_decode($ticket->items, true)[0]['quantity']);

        // The kitchen bumps it: the order waits for its driver.
        $this->postJson(route('kitchen.state', $ticket->id), ['state' => 'ready'])->assertOk();
        $this->assertSame('ready', ChannelOrder::where('uuid', $uuid)->value('state'));

        $this->postJson(route('pos.channels.move', [$uuid, 'out']), ['courier' => 'Talabat rider'])->assertOk()->assertJsonPath('order.courier', 'Talabat rider');
        $this->postJson(route('pos.channels.move', [$uuid, 'delivered']))->assertOk()->assertJsonPath('order.state', 'delivered');
        $this->postJson(route('pos.channels.move', [$uuid, 'accept']))->assertStatus(409);

        // Settled at the register with the app's payment method; the order keeps its channel.
        $this->postJson(route('pos.orders.sync'), ['orders' => [
            $this->orderPayload($session, [$this->line($wrap, '3')], [['method_id' => $this->cardId(), 'amount' => 12000]], ['client_uuid' => $uuid, 'channel' => 'talabat']),
        ]])->assertOk();
        $this->assertDatabaseHas('pos_orders', ['client_uuid' => $uuid, 'channel' => 'talabat']);
        $order = ChannelOrder::where('uuid', $uuid)->first();
        $this->assertNotNull($order->paid_at);
        $this->assertNotNull($order->pos_order_id);
        $this->getJson(route('pos.channels.orders'))->assertJsonCount(0, 'orders');

        $this->actingAs(User::factory()->role('manager')->create())->get(route('admin.channels.index', ['days' => 1]))->assertOk()
            ->assertInertia(fn ($p) => $p->component('Channels::Index', false)->where('channels.1.orders', 1)->where('channels.1.sales', 12000)->where('channels.1.commission', 2400));
    }

    public function test_apps_hear_of_sold_out_items_and_cancelling_tells_the_kitchen(): void
    {
        Http::fake(['hooks.example/*' => Http::response(['ok' => true])]);
        $cashier = User::factory()->role('cashier')->create();
        DB::table('kitchen_stations')->insert(['name' => 'Grill', 'category_ids' => '[]', 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
        $item = $this->product(3000, ['sku' => 'FR']);
        [, $auth] = $this->app_('toters', ['webhook_url' => 'https://hooks.example/nuqta']);

        $this->actingAs($cashier)->postJson(route('products.availability', $item), ['available' => false])->assertOk();
        Http::assertSent(function (HttpRequest $r) {
            return $r['event'] === 'menu.availability' && $r['data']['sku'] === 'FR' && $r['data']['available'] === false
                && $r->header('X-Nuqta-Signature')[0] === hash_hmac('sha256', $r->body(), 'secret-key-123');
        });
        $this->postJson(route('products.availability', $item), ['available' => true]);

        $uuid = $this->postJson(route('api.v1.channels.orders.store', 'toters'), ['external_id' => 'Z9', 'lines' => [['sku' => 'FR', 'quantity' => 2]]], $auth)->json('order.uuid');
        $this->postJson(route('pos.channels.move', [$uuid, 'accept']))->assertOk();
        Http::assertSent(fn (HttpRequest $r) => $r['event'] === 'order.state' && $r['data']['state'] === 'accepted' && $r['data']['external_id'] === 'Z9');

        $this->postJson(route('api.v1.channels.orders.cancel', ['toters', 'Z9']), ['reason' => 'Customer changed mind'], $auth)
            ->assertOk()->assertJsonPath('order.state', 'cancelled');
        $void = json_decode(DB::table('kitchen_tickets')->where('reference', $uuid)->orderByDesc('id')->value('items'), true);
        $this->assertSame(-2.0, (float) $void[0]['quantity']);
        $this->assertTrue($void[0]['void']);
    }

    public function test_phone_orders_are_accepted_at_once_with_the_delivery_fee(): void
    {
        $this->product(2500, ['sku' => 'DELIVERY', 'pos_visible' => false]);
        $tea = $this->product(1000);
        $agent = User::factory()->role('manager')->create();

        $order = app(ChannelOrders::class)->place('phone', [
            'customer_name' => 'Hassan', 'customer_phone' => '07801112222', 'address' => 'Zayouna',
            'lines' => [['product_id' => $tea->id, 'quantity' => 4]], 'delivery_fee' => true,
        ], $agent->id);

        $this->assertSame('accepted', $order->state);
        $this->assertSame(6500, $order->total);
        $this->assertSame('DELIVERY', collect($order->lines)->firstWhere('fee', true) ? 'DELIVERY' : null);
        $this->assertStringStartsWith('P-', $order->number);
    }

    public function test_a_busy_kitchen_pauses_a_channel_or_limits_its_orders(): void
    {
        $cashier = User::factory()->role('cashier')->create();
        $this->product(2000, ['sku' => 'TEA']);
        [$channel, $auth] = $this->app_('lezzoo', ['max_orders' => 2]);
        $send = fn (string $id) => $this->postJson(route('api.v1.channels.orders.store', 'lezzoo'), ['external_id' => $id, 'lines' => [['sku' => 'TEA', 'quantity' => 1]]], $auth);

        $send('L1')->assertCreated();
        $send('L2')->assertCreated();
        $send('L3')->assertStatus(429)->assertJsonPath('reason', 'busy')->assertJsonPath('retry_after', 900);
        $send('L1')->assertCreated(); // the same order again is not a new one

        $channel->update(['max_orders' => null]);
        $this->actingAs($cashier)->postJson(route('pos.channels.pause', $channel), ['minutes' => 30])->assertOk()
            ->assertJsonPath('channel.paused_until', fn ($v) => $v !== null);
        $send('L4')->assertStatus(503)->assertJsonPath('reason', 'paused');
        $this->getJson(route('api.v1.channels.menu', 'lezzoo'), $auth)->assertJsonPath('accepting', false);
        // Phone orders are never refused: a person takes them.
        $this->assertSame('accepted', app(ChannelOrders::class)->place('phone', ['lines' => [['sku' => 'TEA', 'quantity' => 1]]])->state);

        $this->postJson(route('pos.channels.pause', $channel), ['minutes' => 0])->assertOk()->assertJsonPath('channel.paused_until', null);
        $send('L4')->assertCreated();
    }
}
