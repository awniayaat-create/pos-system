<?php

namespace Modules\Orders\Tests\Feature;

use App\Core\Permissions\Approvals;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Catalog\Models\Tax;
use Modules\Orders\Models\Order;
use Tests\Support\PosFixtures;
use Tests\TestCase;

class RecordOrderTest extends TestCase
{
    use PosFixtures, RefreshDatabase;

    private function sync(User $user, array ...$orders)
    {
        return $this->actingAs($user)->postJson(route('pos.orders.sync'), ['orders' => $orders]);
    }

    public function test_a_cash_sale_is_recorded_with_change(): void
    {
        $cashier = User::factory()->create();
        $session = $this->openSession($cashier);
        $pepsi = $this->product(750);

        $payload = $this->orderPayload($session, [$this->line($pepsi, '2')], [['method_id' => $this->cashId(), 'amount' => 5000]], ['total' => 1500]);
        $this->sync($cashier, $payload)->assertOk()->assertJsonPath('results.0.status', 'accepted');

        $order = Order::with('lines', 'payments')->first();
        $this->assertSame(1500, $order->total);
        $this->assertSame(3500, $order->change);
        $this->assertSame(1500, $order->payments->first()->amount, 'the drawer keeps the net amount');
        $this->assertSame(5000, $order->payments->first()->tendered);
        $this->assertNull($order->flags);
        $this->assertSame('C01-0001-0001', $order->number);
    }

    public function test_sending_the_same_order_twice_records_it_once(): void
    {
        $cashier = User::factory()->create();
        $session = $this->openSession($cashier);
        $payload = $this->orderPayload($session, [$this->line($this->product(1000))]);

        $this->sync($cashier, $payload)->assertJsonPath('results.0.status', 'accepted');
        $this->sync($cashier, $payload)->assertJsonPath('results.0.status', 'duplicate');

        $this->assertSame(1, Order::count());
    }

    public function test_each_order_in_a_batch_succeeds_or_fails_on_its_own(): void
    {
        $cashier = User::factory()->create();
        $session = $this->openSession($cashier);
        $good = $this->orderPayload($session, [$this->line($this->product(1000))]);
        $unpaid = $this->orderPayload($session, [$this->line($this->product(1000))], [['method_id' => $this->cashId(), 'amount' => 500]]);

        $this->sync($cashier, $good, $unpaid)
            ->assertJsonPath('results.0.status', 'accepted')
            ->assertJsonPath('results.1.status', 'rejected')
            ->assertJsonPath('results.1.reason', 'unpaid');
    }

    public function test_the_server_prices_the_order_with_taxes(): void
    {
        $cashier = User::factory()->create();
        $session = $this->openSession($cashier);
        $vat = Tax::create(['name' => 'VAT', 'type' => 'percent', 'amount' => 15, 'price_include' => true]);
        $product = $this->product(11500, [], $vat);

        $this->sync($cashier, $this->orderPayload($session, [$this->line($product, '2')]))->assertJsonPath('results.0.status', 'accepted');

        $order = Order::with('lines')->first();
        $this->assertSame(20000, $order->subtotal);
        $this->assertSame(3000, $order->tax_total);
        $this->assertSame(23000, $order->total);
        $this->assertSame('VAT', $order->lines->first()->taxes[0]['name']);
    }

    public function test_a_wrong_total_from_the_device_is_flagged_not_lost(): void
    {
        $cashier = User::factory()->create();
        $session = $this->openSession($cashier);

        $payload = $this->orderPayload($session, [$this->line($this->product(1000))], [['method_id' => $this->cashId(), 'amount' => 1000]], ['total' => 900]);
        $this->sync($cashier, $payload)->assertJsonPath('results.0.status', 'accepted');

        $this->assertSame('total_mismatch', Order::first()->flags[0]['type']);
    }

    public function test_a_discount_over_the_limit_needs_a_manager(): void
    {
        $cashier = User::factory()->create();
        $manager = User::factory()->role('manager')->withPin('1111')->create();
        $session = $this->openSession($cashier);
        $product = $this->product(10000);
        $lines = [$this->line($product, '1', ['discount_percent' => '50'])];
        $payments = [['method_id' => $this->cashId(), 'amount' => 5000]];

        // Without approval: recorded, flagged, audited.
        $this->sync($cashier, $this->orderPayload($session, $lines, $payments))->assertJsonPath('results.0.status', 'accepted');
        $this->assertSame('discount_not_allowed', Order::first()->flags[0]['type']);
        $this->assertDatabaseHas('activity_logs', ['action' => 'order.discount_not_allowed']);

        // With the manager's PIN approval: clean, approver recorded.
        $token = app(Approvals::class)->issueToken($manager, 'pos.discount_over_limit');
        $this->sync($cashier, $this->orderPayload($session, $lines, $payments, ['approvals' => ['discount' => $token]]))->assertJsonPath('results.0.status', 'accepted');
        $order = Order::latest('id')->first();
        $this->assertNull($order->flags);
        $this->assertSame($manager->id, $order->approvals['pos.discount_over_limit']);
    }

    public function test_split_payment_and_card_cannot_give_change(): void
    {
        $cashier = User::factory()->create();
        $session = $this->openSession($cashier);
        $product = $this->product(10000);

        $split = $this->orderPayload($session, [$this->line($product)], [['method_id' => $this->cardId(), 'amount' => 6000], ['method_id' => $this->cashId(), 'amount' => 5000]]);
        $this->sync($cashier, $split)->assertJsonPath('results.0.status', 'accepted');
        $this->assertSame(1000, Order::first()->change);

        $cardOver = $this->orderPayload($session, [$this->line($product)], [['method_id' => $this->cardId(), 'amount' => 12000]]);
        $this->sync($cashier, $cardOver)->assertJsonPath('results.0.reason', 'overpaid');
    }

    public function test_refunds_cannot_return_more_than_was_sold(): void
    {
        $manager = User::factory()->role('manager')->create();
        $session = $this->openSession($manager);
        $product = $this->product(1000);
        $this->sync($manager, $this->orderPayload($session, [$this->line($product, '3')]));
        $sale = Order::with('lines')->first();
        $lineId = $sale->lines->first()->id;

        $refund = fn (string $qty, int $amount) => $this->orderPayload($session,
            [$this->line($product, $qty, ['refunded_line_id' => $lineId])],
            [['method_id' => $this->cashId(), 'amount' => $amount]],
            ['refunded_order_id' => $sale->id]);

        $this->sync($manager, $refund('-2', -2000))->assertJsonPath('results.0.status', 'accepted');
        $this->sync($manager, $refund('-2', -2000))->assertJsonPath('results.0.reason', 'refund_too_much');
        $this->sync($manager, $refund('-1', -1000))->assertJsonPath('results.0.status', 'accepted');

        $this->assertSame(-3000, (int) Order::where('is_refund', true)->sum('total'));
        $this->assertDatabaseHas('activity_logs', ['action' => 'order.refunded']);
    }

    public function test_a_cashier_refund_without_approval_is_flagged(): void
    {
        $cashier = User::factory()->create();
        $session = $this->openSession($cashier);
        $product = $this->product(1000);
        $this->sync($cashier, $this->orderPayload($session, [$this->line($product)]));
        $sale = Order::with('lines')->first();

        $this->sync($cashier, $this->orderPayload($session,
            [$this->line($product, '-1', ['refunded_line_id' => $sale->lines->first()->id])],
            [['method_id' => $this->cashId(), 'amount' => -1000]],
            ['refunded_order_id' => $sale->id]))->assertJsonPath('results.0.status', 'accepted');

        $this->assertSame('refund_not_allowed', Order::where('is_refund', true)->first()->flags[0]['type']);
    }

    public function test_orders_for_a_closed_session_are_rejected(): void
    {
        $cashier = User::factory()->create();
        $session = $this->openSession($cashier);
        $session->update(['state' => 'closed']);

        $this->sync($cashier, $this->orderPayload($session, [$this->line($this->product(1000))]))
            ->assertJsonPath('results.0.reason', 'session_closed');
    }

    public function test_credit_sales_need_a_customer(): void
    {
        $cashier = User::factory()->create();
        $session = $this->openSession($cashier);
        $credit = \DB::table('payment_methods')->insertGetId(['name' => 'Credit', 'type' => 'credit', 'is_active' => true, 'sort' => 5]);
        \DB::table('pos_config_payment_method')->insert(['pos_config_id' => $session->pos_config_id, 'payment_method_id' => $credit]);

        $this->sync($cashier, $this->orderPayload($session, [$this->line($this->product(1000))], [['method_id' => $credit, 'amount' => 1000]]))
            ->assertJsonPath('results.0.reason', 'credit_needs_customer');
    }

    public function test_people_without_pos_sell_cannot_sync(): void
    {
        $accountant = User::factory()->role('accountant')->create();
        $session = $this->openSession();

        $this->sync($accountant, $this->orderPayload($session, [$this->line($this->product(1000))]))->assertForbidden();
    }
}
