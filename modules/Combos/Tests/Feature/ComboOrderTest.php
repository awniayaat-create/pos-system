<?php

namespace Modules\Combos\Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Combos\Models\ComboGroup;
use Modules\Orders\Models\Order;
use Tests\Support\PosFixtures;
use Tests\TestCase;

class ComboOrderTest extends TestCase
{
    use PosFixtures, RefreshDatabase;

    /** "Shawarma meal" 6000: sandwich + (fries) + (pepsi, or a big pepsi for 500 more). */
    private function meal(): array
    {
        $meal = $this->product(6000, ['name' => 'Shawarma meal', 'type' => 'service']);
        $sandwich = $this->product(4000);
        $fries = $this->product(1500);
        $pepsi = $this->product(1000);
        $bigPepsi = $this->product(1500);
        $main = ComboGroup::create(['product_id' => $meal->id, 'name' => 'Sandwich']);
        $side = ComboGroup::create(['product_id' => $meal->id, 'name' => 'Side']);
        $drink = ComboGroup::create(['product_id' => $meal->id, 'name' => 'Drink']);
        $items = [
            'sandwich' => $main->items()->create(['product_id' => $sandwich->id]),
            'fries' => $side->items()->create(['product_id' => $fries->id]),
            'pepsi' => $drink->items()->create(['product_id' => $pepsi->id]),
            'big' => $drink->items()->create(['product_id' => $bigPepsi->id, 'extra_price' => 500]),
        ];

        return compact('meal', 'sandwich', 'fries', 'pepsi', 'bigPepsi', 'items');
    }

    private function comboLine($product, $item, $meal, int $price, string $key = 'k1', string $qty = '1'): array
    {
        return ['product_id' => $product->id, 'quantity' => $qty, 'unit_price' => $price, 'combo' => ['key' => $key, 'product_id' => $meal->id, 'item_id' => $item->id]];
    }

    public function test_a_combo_sells_as_its_items_sharing_its_price(): void
    {
        $cashier = User::factory()->role('cashier')->create();
        $this->actingAs(User::factory()->owner()->create())->put(route('admin.roles.update'), ['matrix' => ['cashier' => ['pos.price_override' => false]]]);
        $session = $this->openSession($cashier);
        $m = $this->meal();

        // 6000 shared 4000:1500:1500 → 3692, 1385, 1385 (+500 for the big drink on its own line) = 6500
        $lines = [
            $this->comboLine($m['sandwich'], $m['items']['sandwich'], $m['meal'], 3692, 'k1', '2'),
            $this->comboLine($m['fries'], $m['items']['fries'], $m['meal'], 1385, 'k1', '2'),
            $this->comboLine($m['bigPepsi'], $m['items']['big'], $m['meal'], 1423, 'k1', '2'),
        ];
        $result = $this->actingAs($cashier)->postJson(route('pos.orders.sync'), ['orders' => [
            $this->orderPayload($session, $lines, [['method_id' => $this->cashId(), 'amount' => 13000]]),
        ]])->assertOk()->json('results.0');

        $this->assertSame('accepted', $result['status']);
        $this->assertSame([], $result['flags']);
        $order = Order::sole();
        $this->assertSame(13000, $order->total);
        $this->assertCount(3, $order->lines);
        $this->assertSame('Shawarma meal', $order->lines->first()->combo['name']);
        $this->assertFalse((bool) $order->lines->first()->price_overridden);
    }

    public function test_a_combo_that_does_not_add_up_or_misses_a_group_is_flagged(): void
    {
        $cashier = User::factory()->role('cashier')->create();
        $this->actingAs(User::factory()->owner()->create())->put(route('admin.roles.update'), ['matrix' => ['cashier' => ['pos.price_override' => false]]]);
        $session = $this->openSession($cashier);
        $m = $this->meal();

        $cheap = [
            $this->comboLine($m['sandwich'], $m['items']['sandwich'], $m['meal'], 3000),
            $this->comboLine($m['fries'], $m['items']['fries'], $m['meal'], 1000),
            $this->comboLine($m['pepsi'], $m['items']['pepsi'], $m['meal'], 1000),
        ];
        $missing = [
            $this->comboLine($m['sandwich'], $m['items']['sandwich'], $m['meal'], 4500, 'k2'),
            $this->comboLine($m['fries'], $m['items']['fries'], $m['meal'], 1500, 'k2'),
        ];
        $results = $this->actingAs($cashier)->postJson(route('pos.orders.sync'), ['orders' => [
            $this->orderPayload($session, $cheap),
            $this->orderPayload($session, $missing),
        ]])->assertOk()->json('results');

        $this->assertSame('combo_not_valid', $results[0]['flags'][0]['type']);
        $this->assertSame(6000, $results[0]['flags'][0]['expected']);
        $this->assertSame('combo_not_valid', $results[1]['flags'][0]['type']);
        $this->assertTrue((bool) Order::first()->lines->first()->price_overridden);
    }

    public function test_managers_set_up_combos_and_the_cashier_screen_gets_them(): void
    {
        $owner = User::factory()->owner()->create();
        $meal = $this->product(6000);
        $a = $this->product(4000);
        $b = $this->product(1000);

        $this->actingAs($owner)->put(route('admin.combos.update', $meal->id), ['groups' => [
            ['name' => 'Main', 'items' => [['product_id' => $a->id]]],
            ['name' => 'Drink', 'items' => [['product_id' => $b->id, 'extra_price' => '500']]],
        ]])->assertSessionHasNoErrors();
        $this->assertSame(2, ComboGroup::count());

        $session = $this->openSession($owner);
        $this->actingAs($owner)->get(route('pos.screen', $session->pos_config_id))->assertOk()
            ->assertInertia(fn ($page) => $page->where("combos.{$meal->id}.1.items.0.extra_price", 500));

        $this->actingAs($owner)->get(route('admin.combos.index'))->assertOk();
        $this->actingAs($owner)->delete(route('admin.combos.destroy', $meal->id));
        $this->assertSame(0, ComboGroup::count());
    }
}
