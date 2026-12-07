<?php

namespace Modules\Serials\Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Orders\Models\Order;
use Modules\Serials\Models\SerialNumber;
use Modules\Serials\Models\SerialProduct;
use Tests\Support\PosFixtures;
use Tests\TestCase;

class SerialsTest extends TestCase
{
    use PosFixtures, RefreshDatabase;

    public function test_a_phone_sold_with_its_imei_gets_a_warranty_and_comes_back_on_a_refund(): void
    {
        config(['pos.timezone' => 'Asia/Baghdad']);
        $this->travelTo(now()->setDate(2026, 1, 31)->setTime(12, 0));
        $phone = $this->product(450000, ['name' => 'Galaxy A55']);
        SerialProduct::create(['product_id' => $phone->id, 'warranty_months' => 1]);
        $cashier = User::factory()->role('cashier')->create();
        $session = $this->openSession($cashier);

        $this->actingAs($cashier)->get(route('pos.screen', $session->pos_config_id))->assertInertia(fn ($page) => $page->where("serial_products.{$phone->id}", 1));

        $sale = $this->orderPayload($session, [$this->line($phone, '1', ['serials' => ['356789012345678']])]);
        $this->actingAs($cashier)->postJson(route('pos.orders.sync'), ['orders' => [$sale]])->assertOk();

        $order = Order::sole();
        $this->assertSame(['356789012345678'], $order->lines->first()->serials);
        $unit = SerialNumber::sole();
        $this->assertSame('sold', $unit->status);
        $this->assertSame($order->id, $unit->order_id);
        $this->assertSame('2026-02-28', $unit->warranty_until->toDateString());

        $this->actingAs($cashier)->getJson(route('pos.serials.lookup', ['serial' => '356789012345678']))->assertOk()
            ->assertJsonPath('units.0.product', 'Galaxy A55')->assertJsonPath('units.0.under_warranty', true)->assertJsonPath('units.0.order_number', $order->number);

        $manager = User::factory()->role('manager')->create();
        $refund = $this->orderPayload($session, [['product_id' => $phone->id, 'quantity' => '-1', 'unit_price' => 450000, 'refunded_line_id' => $order->lines->first()->id, 'serials' => ['356789012345678']]],
            [['method_id' => $this->cashId(), 'amount' => -450000]], ['refunded_order_id' => $order->id]);
        $this->actingAs($manager)->postJson(route('pos.orders.sync'), ['orders' => [$refund]])->assertOk()->assertJsonPath('results.0.status', 'accepted');
        $this->assertSame('returned', $unit->refresh()->status);
        $this->assertNull($unit->warranty_until);
    }

    public function test_managers_track_products_receive_serials_and_search(): void
    {
        $owner = User::factory()->owner()->create();
        $phone = $this->product(300000, ['name' => 'Redmi 13']);

        $this->actingAs($owner)->post(route('admin.serials.products.store'), ['product_id' => $phone->id, 'warranty_months' => 12])->assertSessionHasNoErrors();
        $this->actingAs($owner)->post(route('admin.serials.store'), ['product_id' => $phone->id, 'serials' => "SN-1\nSN-2\n\nSN-2,SN-3"])->assertSessionHasNoErrors();
        $this->assertSame(3, SerialNumber::where('status', 'in_stock')->count());
        $this->actingAs($owner)->post(route('admin.serials.store'), ['product_id' => $phone->id, 'serials' => "SN-3\nSN-4"]);
        $this->assertSame(4, SerialNumber::count());

        $this->actingAs($owner)->get(route('admin.serials.index', ['q' => 'SN-4']))->assertOk()
            ->assertInertia(fn ($page) => $page->component('Serials::Index', false)->has('units', 1)->where('tracked.0.in_stock', 4));

        $unit = SerialNumber::where('serial', 'SN-1')->first();
        $this->actingAs($owner)->put(route('admin.serials.update', $unit), ['note' => 'screen replaced', 'warranty_until' => '2027-05-01'])->assertSessionHasNoErrors();
        $this->assertSame('screen replaced', $unit->refresh()->note);

        $this->actingAs($owner)->delete(route('admin.serials.products.destroy', $phone->id))->assertSessionHasNoErrors();
        $this->assertSame(0, SerialProduct::count());
        $this->actingAs(User::factory()->role('cashier')->create())->get(route('admin.serials.index'))->assertForbidden();
    }
}
