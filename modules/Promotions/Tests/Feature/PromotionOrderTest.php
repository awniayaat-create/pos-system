<?php

namespace Modules\Promotions\Tests\Feature;

use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Modules\Orders\Models\Order;
use Modules\Promotions\Models\Promotion;
use Tests\Support\PosFixtures;
use Tests\TestCase;

class PromotionOrderTest extends TestCase
{
    use PosFixtures, RefreshDatabase;

    private function cashierWithoutDiscounts(): User
    {
        $cashier = User::factory()->role('cashier')->create();
        $this->actingAs(User::factory()->owner()->create())
            ->put(route('admin.roles.update'), ['matrix' => ['cashier' => ['pos.discount' => false]]]);

        return $cashier;
    }

    public function test_a_promotion_discount_needs_no_permission_and_is_kept_on_the_line(): void
    {
        $cashier = $this->cashierWithoutDiscounts();
        $session = $this->openSession($cashier);
        $product = $this->product(750);
        $promo = Promotion::create(['name' => 'Buy 2 get 1', 'type' => 'buy_x_get_y', 'applies_to' => 'product', 'product_ids' => [$product->id], 'buy_qty' => 2, 'free_qty' => 1]);

        $payload = $this->orderPayload($session, [$this->line($product, '3', ['discount_amount' => 750, 'promotion_id' => $promo->id])], [['method_id' => $this->cashId(), 'amount' => 1500]]);
        $payload['total'] = 1500;
        $result = $this->actingAs($cashier)->postJson(route('pos.orders.sync'), ['orders' => [$payload]])->assertOk()->json('results.0');

        $this->assertSame('accepted', $result['status']);
        $this->assertSame([], $result['flags']);
        $line = Order::sole()->lines->first();
        $this->assertSame(750, (int) $line->discount_amount);
        $this->assertSame($promo->id, $line->promotion_id);
        $this->assertSame(1500, Order::sole()->total);
    }

    public function test_a_discount_bigger_than_the_promotion_is_flagged(): void
    {
        $cashier = $this->cashierWithoutDiscounts();
        $session = $this->openSession($cashier);
        $product = $this->product(1000);
        $promo = Promotion::create(['name' => '10%', 'type' => 'percent', 'applies_to' => 'all', 'percent' => 10]);

        $result = $this->actingAs($cashier)->postJson(route('pos.orders.sync'), ['orders' => [
            $this->orderPayload($session, [$this->line($product, '1', ['discount_percent' => '30', 'promotion_id' => $promo->id])], [['method_id' => $this->cashId(), 'amount' => 700]]),
        ]])->json('results.0');

        $this->assertSame('discount_not_allowed', $result['flags'][0]['type']);
        $this->assertNull(Order::sole()->lines->first()->promotion_id);
    }

    public function test_a_happy_hour_is_checked_at_the_time_of_the_order(): void
    {
        $cashier = $this->cashierWithoutDiscounts();
        $session = $this->openSession($cashier);
        $product = $this->product(1000);
        $promo = Promotion::create(['name' => 'Happy hour', 'type' => 'percent', 'applies_to' => 'all', 'percent' => 20, 'time_from' => '16:00', 'time_to' => '18:00']);
        $line = fn () => [$this->line($product, '1', ['discount_percent' => '20', 'promotion_id' => $promo->id])];
        $pay = [['method_id' => $this->cashId(), 'amount' => 800]];

        // 17:00 in Baghdad = 14:00 UTC (synced later: the order's own time counts)
        $inside = $this->orderPayload($session, $line(), $pay, ['ordered_at' => CarbonImmutable::parse('2026-12-05 14:00:00', 'UTC')->toIso8601String()]);
        $outside = $this->orderPayload($session, $line(), $pay, ['ordered_at' => CarbonImmutable::parse('2026-12-05 16:00:00', 'UTC')->toIso8601String()]);
        $results = $this->actingAs($cashier)->postJson(route('pos.orders.sync'), ['orders' => [$inside, $outside]])->json('results');

        $this->assertSame([], $results[0]['flags']);
        $this->assertSame('discount_not_allowed', $results[1]['flags'][0]['type']);
    }

    public function test_refunding_a_promotion_line_gives_back_what_was_paid(): void
    {
        $manager = User::factory()->role('manager')->create();
        $session = $this->openSession($manager);
        $product = $this->product(750);
        $promo = Promotion::create(['name' => 'Buy 2 get 1', 'type' => 'buy_x_get_y', 'applies_to' => 'product', 'product_ids' => [$product->id], 'buy_qty' => 2, 'free_qty' => 1]);
        $this->actingAs($manager)->postJson(route('pos.orders.sync'), ['orders' => [
            $this->orderPayload($session, [$this->line($product, '3', ['discount_amount' => 750, 'promotion_id' => $promo->id])], [['method_id' => $this->cashId(), 'amount' => 1500]]),
        ]]);
        $sale = Order::with('lines')->sole();

        $result = $this->actingAs($manager)->postJson(route('pos.orders.sync'), ['orders' => [[
            'client_uuid' => (string) Str::uuid(), 'session_id' => $session->id, 'refunded_order_id' => $sale->id,
            'lines' => [['product_id' => $product->id, 'quantity' => '-3', 'unit_price' => 750, 'refunded_line_id' => $sale->lines[0]->id, 'discount_amount' => 0]],
            'payments' => [['method_id' => $this->cashId(), 'amount' => -1500]],
        ]]])->json('results.0');

        $this->assertSame('accepted', $result['status']);
        $this->assertSame(-1500, Order::where('is_refund', true)->sole()->total);
    }

    public function test_the_cashier_screen_gets_running_promotions_and_managers_edit_them(): void
    {
        $manager = User::factory()->role('manager')->create();
        Promotion::create(['name' => 'Running', 'type' => 'percent', 'applies_to' => 'all', 'percent' => 5]);
        Promotion::create(['name' => 'Off', 'type' => 'percent', 'applies_to' => 'all', 'percent' => 5, 'is_active' => false]);
        $config = $this->register();

        $this->actingAs($manager)->get(route('pos.screen', $config))->assertInertia(fn ($page) => $page->has('promotions', 1)->where('promotions.0.name', 'Running'));

        $this->actingAs($manager)->post(route('admin.promotions.store'), ['name' => 'Weekend', 'type' => 'percent', 'applies_to' => 'all', 'percent' => '15', 'weekdays' => [5, 6], 'time_from' => '10:00', 'time_to' => '12:00'])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame([5, 6], Promotion::where('name', 'Weekend')->sole()->weekdays);
        $this->actingAs(User::factory()->role('cashier')->create())->get(route('admin.promotions.index'))->assertForbidden();
    }
}
