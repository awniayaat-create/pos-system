<?php

namespace Modules\SelfOrder\Tests\Feature;

use App\Models\Setting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Channels\Models\ChannelOrder;
use Modules\SelfOrder\Models\OrderPoint;
use Tests\Support\PosFixtures;
use Tests\TestCase;

class SelfOrderTest extends TestCase
{
    use PosFixtures, RefreshDatabase;

    private function point(string $kind = 'table'): OrderPoint
    {
        return OrderPoint::create(['name' => 'Table 5', 'kind' => $kind, 'token' => OrderPoint::newToken()]);
    }

    public function test_a_customer_orders_from_the_table_and_follows_the_order(): void
    {
        $point = $this->point();
        $tea = $this->product(500, ['name' => 'Tea']);
        $kebab = $this->product(9000, ['name' => 'Kebab']);

        $this->get(route('self-order.menu', $point->token))->assertOk()
            ->assertInertia(fn ($page) => $page->component('SelfOrder::Menu', false)->where('point.name', 'Table 5')->has('products', 2));

        $res = $this->postJson(route('self-order.orders.store', $point->token), [
            'lines' => [['product_id' => $tea->id, 'quantity' => 2], ['product_id' => $kebab->id, 'quantity' => 1, 'note' => 'no onion']],
        ])->assertCreated()->json();

        $this->assertSame(10000, $res['order']['total']);
        $order = ChannelOrder::sole();
        $this->assertSame('new', $order->state);
        $this->assertSame('self', $order->channel->code);
        $this->assertStringContainsString('Table 5', $order->customer_name);

        $this->getJson($res['status_url'])->assertOk()->assertJsonPath('order.state', 'new')->assertJsonPath('order.lines.1.note', 'no onion');
    }

    public function test_sold_out_items_and_unknown_or_switched_off_links_are_refused(): void
    {
        $point = $this->point();
        $gone = $this->product(500, ['available' => false]);

        $this->postJson(route('self-order.orders.store', $point->token), ['lines' => [['product_id' => $gone->id, 'quantity' => 1]]])
            ->assertStatus(422);
        $this->get(route('self-order.menu', 'abcdefghijklmnop1234'))->assertNotFound();

        $point->update(['is_active' => false]);
        $this->get(route('self-order.menu', $point->token))->assertNotFound();

        $point->update(['is_active' => true]);
        Setting::put('self_order.enabled', false);
        $this->get(route('self-order.menu', $point->token))->assertNotFound();
    }

    public function test_managers_add_tables_at_once_print_them_and_cut_off_an_old_qr(): void
    {
        $owner = User::factory()->owner()->create();
        $this->actingAs($owner)->post(route('admin.self-order.store'), ['name' => 'طاولة', 'kind' => 'table', 'count' => 12])->assertSessionHasNoErrors();
        $this->assertSame(12, OrderPoint::count());
        $this->assertSame('طاولة 12', OrderPoint::latest('id')->first()->name);

        $first = OrderPoint::first();
        $old = $first->token;
        $this->actingAs($owner)->post(route('admin.self-order.token', $first))->assertSessionHasNoErrors();
        $this->assertNotSame($old, $first->refresh()->token);
        $this->get(route('self-order.menu', $old))->assertNotFound();

        $this->actingAs($owner)->get(route('admin.self-order.index'))->assertOk();
        $this->actingAs($owner)->get(route('admin.self-order.print'))->assertOk()->assertInertia(fn ($page) => $page->has('points', 12));
        $this->actingAs(User::factory()->role('cashier')->create())->get(route('admin.self-order.index'))->assertForbidden();
    }
}
