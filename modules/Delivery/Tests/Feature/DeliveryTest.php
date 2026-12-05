<?php

namespace Modules\Delivery\Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Channels\Models\ChannelOrder;
use Modules\Customers\Models\Customer;
use Modules\Delivery\Models\CustomerAddress;
use Modules\Delivery\Models\DeliveryRun;
use Modules\Delivery\Models\Driver;
use Tests\Support\PosFixtures;
use Tests\TestCase;

class DeliveryTest extends TestCase
{
    use PosFixtures, RefreshDatabase;

    public function test_the_call_center_knows_the_caller_saves_the_address_and_sends_the_order(): void
    {
        $this->product(3000, ['sku' => 'DELIVERY', 'pos_visible' => false]);
        $shawarma = $this->product(4500);
        $agent = User::factory()->role('cashier')->create();
        $known = Customer::create(['name' => 'Mustafa', 'phone' => '0770 123 4567', 'is_active' => true]);
        CustomerAddress::create(['customer_id' => $known->id, 'area' => 'Adhamiya', 'address' => 'Street 5, house 12', 'label' => 'Home']);

        $this->actingAs($agent)->get(route('delivery.call-center'))->assertOk()
            ->assertInertia(fn ($p) => $p->component('Delivery::CallCenter', false)->where('deliveryFee', 3000));

        $this->getJson(route('delivery.call-center.lookup', ['phone' => '+964 770 123 4567']))->assertOk()
            ->assertJsonPath('customer.id', $known->id)->assertJsonPath('addresses.0.label', 'Home');

        // A new caller: the customer and the address are saved with the order.
        $res = $this->postJson(route('delivery.call-center.store'), [
            'phone' => '07809998877', 'name' => 'Zainab', 'address' => ['area' => 'Jadriya', 'address' => 'Near the bridge'],
            'lines' => [['product_id' => $shawarma->id, 'quantity' => 2, 'note' => 'spicy']], 'delivery_fee' => true,
        ])->assertCreated()->assertJsonPath('order.state', 'accepted')->assertJsonPath('order.total', 12000)
            ->assertJsonPath('order.address', 'Jadriya، Near the bridge');
        $customer = Customer::where('phone', '07809998877')->firstOrFail();
        $this->assertSame($customer->id, $res->json('order.customer_id'));
        $this->assertDatabaseHas('customer_addresses', ['customer_id' => $customer->id, 'area' => 'Jadriya']);

        // Calling again: the last order comes up to repeat.
        $this->getJson(route('delivery.call-center.lookup', ['phone' => '0780 999 8877']))->assertJsonPath('recent.0.number', $res->json('order.number'));

        // Pickup: no address, no fee.
        $this->postJson(route('delivery.call-center.store'), ['phone' => '07809998877', 'name' => 'Zainab', 'pickup' => true, 'lines' => [['product_id' => $shawarma->id, 'quantity' => 1]]])
            ->assertCreated()->assertJsonPath('order.total', 4500)->assertJsonPath('order.address', null);
        $this->postJson(route('delivery.call-center.store'), ['phone' => '07809998877', 'name' => 'Zainab', 'lines' => [['product_id' => $shawarma->id, 'quantity' => 1]]])
            ->assertStatus(422);
    }

    public function test_a_driver_takes_the_order_delivers_it_and_brings_the_cash_back(): void
    {
        $cashier = User::factory()->role('cashier')->create();
        $session = $this->openSession($cashier);
        $kebab = $this->product(5000);
        $driverUser = User::factory()->role('driver')->create();
        $driver = Driver::create(['name' => 'Abbas', 'user_id' => $driverUser->id]);

        $uuid = $this->actingAs($cashier)->postJson(route('delivery.call-center.store'), [
            'phone' => '07701112233', 'name' => 'Omar', 'address' => ['address' => 'Palestine street'],
            'lines' => [['product_id' => $kebab->id, 'quantity' => 2]], 'delivery_fee' => false,
        ])->assertCreated()->json('order.uuid');

        $this->get(route('delivery.dispatch'))->assertOk()
            ->assertInertia(fn ($p) => $p->component('Delivery::Dispatch', false)->where('orders.0.uuid', $uuid)->where('drivers.0.name', 'Abbas'));
        $this->postJson(route('pos.delivery.assign', $uuid), ['driver_id' => $driver->id])->assertOk()->assertJsonPath('order.state', 'out')->assertJsonPath('order.courier', 'Abbas');
        $this->assertSame(10000, DeliveryRun::where('channel_order_uuid', $uuid)->value('to_collect'));

        // The driver's phone.
        $this->actingAs($driverUser)->getJson(route('driver.runs'))->assertOk()->assertJsonPath('runs.0.uuid', $uuid)->assertJsonPath('runs.0.to_collect', 10000);
        $this->actingAs($cashier)->getJson(route('driver.runs'))->assertForbidden();
        $this->actingAs($driverUser)->postJson(route('driver.delivered', $uuid))->assertOk()->assertJsonPath('runs.0.delivered_at', fn ($v) => $v !== null);
        $this->assertSame('delivered', ChannelOrder::where('uuid', $uuid)->value('state'));

        $this->actingAs($cashier)->get(route('delivery.dispatch'))->assertInertia(fn ($p) => $p->where('drivers.0.cash', 10000)->where('drivers.0.delivered', 1));

        // Back at the shop: the cash is taken at the register.
        $this->postJson(route('pos.orders.sync'), ['orders' => [
            $this->orderPayload($session, [$this->line($kebab, '2')], null, ['client_uuid' => $uuid, 'channel' => 'phone']),
        ]])->assertOk();
        $this->get(route('delivery.dispatch'))->assertInertia(fn ($p) => $p->where('drivers.0.cash', 0)->where('orders', []));
        $this->actingAs($driverUser)->getJson(route('driver.runs'))->assertJsonPath('runs.0.to_collect', 0);
    }

    public function test_the_cashier_screen_gets_the_drivers_for_its_delivery_board(): void
    {
        $cashier = User::factory()->role('cashier')->create();
        $session = $this->openSession($cashier);
        Driver::create(['name' => 'Haider']);

        $this->actingAs($cashier)->get(route('pos.screen', $session->pos_config_id))->assertOk()
            ->assertInertia(fn ($p) => $p->where('channels.list.0.code', 'phone')->where('delivery.drivers.0.name', 'Haider'));
    }
}
