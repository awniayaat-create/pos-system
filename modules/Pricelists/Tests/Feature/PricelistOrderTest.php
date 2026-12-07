<?php

namespace Modules\Pricelists\Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Modules\Customers\Models\Customer;
use Modules\Orders\Models\Order;
use Modules\Pricelists\Models\OrderType;
use Modules\Pricelists\Models\Pricelist;
use Tests\Support\PosFixtures;
use Tests\TestCase;

class PricelistOrderTest extends TestCase
{
    use PosFixtures, RefreshDatabase;

    private function cashierWithoutPriceChanges(): User
    {
        $cashier = User::factory()->role('cashier')->create();
        $this->actingAs(User::factory()->owner()->create())
            ->put(route('admin.roles.update'), ['matrix' => ['cashier' => ['pos.price_override' => false]]]);

        return $cashier;
    }

    private function wholesale(int $productId): Pricelist
    {
        $list = Pricelist::create(['name' => 'Wholesale']);
        $list->items()->create(['product_id' => $productId, 'min_quantity' => 12, 'type' => 'fixed', 'fixed_price' => 800]);
        $list->items()->create(['product_id' => null, 'category_id' => null, 'min_quantity' => 0, 'type' => 'percent', 'percent' => 5]);

        return $list;
    }

    public function test_a_wholesale_price_is_accepted_without_flags(): void
    {
        $cashier = $this->cashierWithoutPriceChanges();
        $session = $this->openSession($cashier);
        $product = $this->product(1000);
        $list = $this->wholesale($product->id);

        $orders = [
            $this->orderPayload($session, [['product_id' => $product->id, 'quantity' => '12', 'unit_price' => 800]], null, ['pricelist_id' => $list->id]),
            $this->orderPayload($session, [['product_id' => $product->id, 'quantity' => '2', 'unit_price' => 950]], null, ['pricelist_id' => $list->id]),
            // the list's price without naming the list is a price change
            $this->orderPayload($session, [['product_id' => $product->id, 'quantity' => '12', 'unit_price' => 800]]),
        ];
        $results = $this->actingAs($cashier)->postJson(route('pos.orders.sync'), ['orders' => $orders])->assertOk()->json('results');

        $this->assertSame([], $results[0]['flags']);
        $this->assertSame([], $results[1]['flags']);
        $this->assertSame('price_not_allowed', $results[2]['flags'][0]['type']);
        $first = Order::where('client_uuid', $orders[0]['client_uuid'])->sole();
        $this->assertSame($list->id, (int) $first->pricelist_id);
        $this->assertFalse((bool) $first->lines->first()->price_overridden);
        $this->assertSame(9600, $first->total);
    }

    public function test_an_order_type_adds_its_service_charge_and_refunds_give_it_back(): void
    {
        $cashier = User::factory()->role('cashier')->create();
        $session = $this->openSession($cashier);
        $product = $this->product(10000);
        $dineIn = OrderType::create(['name' => 'Dine-in', 'service_percent' => 10]);

        $sale = $this->orderPayload($session, [$this->line($product, '2')], [['method_id' => $this->cashId(), 'amount' => 22000]], ['order_type_id' => $dineIn->id, 'total' => 22000]);
        $result = $this->actingAs($cashier)->postJson(route('pos.orders.sync'), ['orders' => [$sale]])->assertOk()->json('results.0');
        $this->assertSame([], $result['flags']);

        $order = Order::sole();
        $this->assertSame(2000, $order->service_charge);
        $this->assertSame(22000, $order->total);
        $this->assertSame('Dine-in', $order->order_type);

        // Paying only the lines is short: the service charge is part of the total.
        $short = $this->orderPayload($session, [$this->line($product, '1')], [['method_id' => $this->cashId(), 'amount' => 10000]], ['order_type_id' => $dineIn->id]);
        $this->assertSame('rejected', $this->actingAs($cashier)->postJson(route('pos.orders.sync'), ['orders' => [$short]])->json('results.0.status'));

        $manager = User::factory()->role('manager')->create();
        $refund = $this->orderPayload($session, [['product_id' => $product->id, 'quantity' => '-1', 'unit_price' => 10000, 'refunded_line_id' => $order->lines->first()->id]],
            [['method_id' => $this->cashId(), 'amount' => -11000]], ['refunded_order_id' => $order->id]);
        $this->actingAs($manager)->postJson(route('pos.orders.sync'), ['orders' => [$refund]])->assertOk()->assertJsonPath('results.0.status', 'accepted');
        $this->assertSame(-1000, Order::where('is_refund', true)->sole()->service_charge);
    }

    public function test_a_tip_is_paid_on_top_and_kept_apart_from_the_total(): void
    {
        $cashier = User::factory()->role('cashier')->create();
        $session = $this->openSession($cashier);
        $product = $this->product(9000);

        $sale = $this->orderPayload($session, [$this->line($product)], [['method_id' => $this->cardId(), 'amount' => 10000]], ['tip' => 1000]);
        $this->actingAs($cashier)->postJson(route('pos.orders.sync'), ['orders' => [$sale]])->assertOk()->assertJsonPath('results.0.status', 'accepted');
        $order = Order::sole();
        $this->assertSame(9000, $order->total);
        $this->assertSame(1000, $order->tip);
        $this->assertSame(10000, $order->paid_total);

        // Cash: change is worked out after the tip.
        $cash = $this->orderPayload($session, [$this->line($product)], [['method_id' => $this->cashId(), 'amount' => 25000]], ['tip' => 1000]);
        $this->actingAs($cashier)->postJson(route('pos.orders.sync'), ['orders' => [$cash]])->assertOk();
        $this->assertSame(15000, Order::where('client_uuid', $cash['client_uuid'])->sole()->change);
    }

    public function test_the_cashier_screen_gets_lists_types_and_customer_lists(): void
    {
        $owner = User::factory()->owner()->create();
        $session = $this->openSession($owner);
        $product = $this->product(1000);
        $list = $this->wholesale($product->id);
        $list->update(['is_default' => true]);
        $type = OrderType::create(['name' => 'Takeaway', 'pricelist_id' => $list->id, 'is_default' => true]);
        $customer = Customer::create(['name' => 'Abu Ali']);
        DB::table('pricelist_customer')->insert(['customer_id' => $customer->id, 'pricelist_id' => $list->id]);

        $this->actingAs($owner)->get(route('pos.screen', $session->pos_config_id))->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('pricing.default_pricelist_id', $list->id)
                ->where('pricing.order_types.0.id', $type->id)
                ->where('pricing.pricelists.0.items.0.fixed_price', 800)
                ->where('pricing.customer_pricelists.'.$customer->id, $list->id));
    }

    public function test_managers_save_lists_with_rules_and_customers(): void
    {
        $owner = User::factory()->owner()->create();
        $product = $this->product(1000);
        $customer = Customer::create(['name' => 'Haji Kareem']);

        $this->actingAs($owner)->post(route('admin.pricelists.store'), [
            'name' => 'جملة', 'is_default' => false, 'is_active' => true,
            'items' => [['applies_to' => 'product', 'product_id' => $product->id, 'min_quantity' => 12, 'type' => 'fixed', 'price' => '800']],
            'customer_ids' => [$customer->id],
        ])->assertSessionHasNoErrors();

        $list = Pricelist::sole();
        $this->assertSame(800, $list->items->first()->fixed_price);
        $this->assertSame($list->id, (int) DB::table('pricelist_customer')->where('customer_id', $customer->id)->value('pricelist_id'));

        $this->actingAs($owner)->post(route('admin.order-types.store'), ['name' => 'صالة', 'service_percent' => 10, 'pricelist_id' => $list->id, 'is_default' => true])->assertSessionHasNoErrors();
        $this->actingAs($owner)->delete(route('admin.pricelists.destroy', $list))->assertSessionHas('error');
        $this->actingAs($owner)->get(route('admin.pricelists.index'))->assertOk();
    }
}
