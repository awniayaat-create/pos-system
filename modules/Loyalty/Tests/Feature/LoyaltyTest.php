<?php

namespace Modules\Loyalty\Tests\Feature;

use App\Models\Setting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Customers\Models\Customer;
use Modules\Loyalty\Models\GiftCard;
use Modules\Loyalty\Models\LoyaltyMove;
use Modules\Loyalty\Services\GiftCards;
use Modules\Loyalty\Services\PointsLedger;
use Modules\Orders\Models\Order;
use Tests\Support\PosFixtures;
use Tests\TestCase;

class LoyaltyTest extends TestCase
{
    use PosFixtures, RefreshDatabase;

    private function methodId(string $type): int
    {
        return (int) DB::table('payment_methods')->where('type', $type)->value('id');
    }

    private function sell(User $cashier, $session, int $price, array $payments, ?Customer $customer = null): array
    {
        return $this->actingAs($cashier)->postJson(route('pos.orders.sync'), ['orders' => [
            $this->orderPayload($session, [$this->line($this->product($price))], $payments, $customer ? ['customer_id' => $customer->id] : []),
        ]])->assertOk()->json('results.0');
    }

    public function test_customers_earn_points_on_money_paid_and_lose_them_on_refund(): void
    {
        $cashier = User::factory()->role('manager')->create();
        $session = $this->openSession($cashier);
        $customer = Customer::factory()->create();

        // 25,000 cash at 1 point per 1,000 → 25 points. Without a customer nothing is earned.
        $sale = $this->sell($cashier, $session, 25000, [['method_id' => $this->cashId(), 'amount' => 25000]], $customer);
        $this->sell($cashier, $session, 9000, [['method_id' => $this->cashId(), 'amount' => 9000]]);
        $this->assertSame(25, app(PointsLedger::class)->balance($customer->id));

        // The same order synced twice earns once.
        $order = Order::with('lines')->find($sale['id']);
        $this->actingAs($cashier)->postJson(route('pos.orders.sync'), ['orders' => [['client_uuid' => $order->client_uuid] + $this->orderPayload($session, [$this->line($this->product(25000))], null, ['customer_id' => $customer->id])]]);
        $this->assertSame(25, app(PointsLedger::class)->balance($customer->id));

        $line = $order->lines->first();
        $this->actingAs($cashier)->postJson(route('pos.orders.sync'), ['orders' => [[
            'client_uuid' => (string) Str::uuid(), 'session_id' => $session->id, 'refunded_order_id' => $order->id, 'customer_id' => $customer->id,
            'lines' => [['product_id' => $line->product_id, 'quantity' => '-1', 'unit_price' => 25000, 'refunded_line_id' => $line->id]],
            'payments' => [['method_id' => $this->cashId(), 'amount' => -25000]],
        ]]])->assertJsonPath('results.0.status', 'accepted');
        $this->assertSame(0, app(PointsLedger::class)->balance($customer->id));
    }

    public function test_paying_with_points_spends_them_and_earns_only_on_the_rest(): void
    {
        $cashier = User::factory()->role('manager')->create();
        $session = $this->openSession($cashier);
        $customer = Customer::factory()->create();
        app(PointsLedger::class)->post($customer->id, 300, 'adjust');

        // 3,000 paid with points (10 each → 300 points), 7,000 cash → 7 points earned.
        $res = $this->sell($cashier, $session, 10000, [['method_id' => $this->methodId('points'), 'amount' => 3000], ['method_id' => $this->cashId(), 'amount' => 7000]], $customer);
        $this->assertSame('accepted', $res['status']);
        $this->assertSame(7, app(PointsLedger::class)->balance($customer->id));
        $this->assertNull(Order::find($res['id'])->flags);

        // Not enough points: the sale is kept (the till already gave the goods) and flagged.
        $res = $this->sell($cashier, $session, 5000, [['method_id' => $this->methodId('points'), 'amount' => 5000]], $customer);
        $this->assertSame('stored_value', Order::find($res['id'])->flags[0]['type']);
        $this->assertSame('short', Order::find($res['id'])->flags[0]['problem']);

        // Points need a customer.
        $this->actingAs($cashier)->postJson(route('pos.orders.sync'), ['orders' => [
            $this->orderPayload($session, [$this->line($this->product(1000))], [['method_id' => $this->methodId('points'), 'amount' => 1000]]),
        ]])->assertJsonPath('results.0.reason', 'points_need_customer');
    }

    public function test_gift_cards_are_issued_looked_up_spent_and_refunded(): void
    {
        $manager = User::factory()->role('manager')->create();
        $session = $this->openSession($manager);

        $this->actingAs($manager)->post(route('admin.loyalty.cards.store'), ['amount' => 50000, 'code' => 'gift-2026'])->assertSessionHasNoErrors();
        $card = GiftCard::firstOrFail();
        $this->assertSame('GIFT2026', $card->code);
        $this->assertSame(50000, $card->balance);

        $this->actingAs($manager)->getJson(route('pos.loyalty.card', 'gift 2026'))->assertJsonPath('card.balance', 50000);
        $this->actingAs($manager)->getJson(route('pos.loyalty.card', 'NOPE'))->assertNotFound();

        $res = $this->sell($manager, $session, 20000, [['method_id' => $this->methodId('voucher'), 'amount' => 20000, 'reference' => 'GIFT2026']]);
        $this->assertSame(30000, $card->fresh()->balance);
        $order = Order::with('lines')->find($res['id']);

        // A refund to the card puts the money back on it.
        $line = $order->lines->first();
        $this->actingAs($manager)->postJson(route('pos.orders.sync'), ['orders' => [[
            'client_uuid' => (string) Str::uuid(), 'session_id' => $session->id, 'refunded_order_id' => $order->id,
            'lines' => [['product_id' => $line->product_id, 'quantity' => '-1', 'unit_price' => 20000, 'refunded_line_id' => $line->id]],
            'payments' => [['method_id' => $this->methodId('voucher'), 'amount' => -20000, 'reference' => 'GIFT2026']],
        ]]])->assertJsonPath('results.0.status', 'accepted');
        $this->assertSame(50000, $card->fresh()->balance);
        $this->assertSame(['issue', 'spend', 'refund'], $card->moves()->orderBy('id')->pluck('reason')->all());

        // A switched-off card: the sale is flagged, the balance is not touched.
        $this->actingAs($manager)->put(route('admin.loyalty.cards.update', $card), ['is_active' => false])->assertSessionHasNoErrors();
        $res = $this->sell($manager, $session, 1000, [['method_id' => $this->methodId('voucher'), 'amount' => 1000, 'reference' => 'GIFT2026']]);
        $this->assertSame('inactive', Order::find($res['id'])->flags[0]['problem']);
    }

    public function test_back_office_pages_adjustments_and_permissions(): void
    {
        $manager = User::factory()->role('manager')->create();
        $cashier = User::factory()->role('cashier')->create();
        $customer = Customer::factory()->create(['name' => 'Ali']);

        $this->actingAs($manager)->post(route('admin.loyalty.members.adjust', $customer->id), ['points' => 120, 'note' => 'Welcome gift'])->assertSessionHasNoErrors();
        $this->assertSame('adjust', LoyaltyMove::first()->reason);
        $this->actingAs($cashier)->post(route('admin.loyalty.members.adjust', $customer->id), ['points' => 5, 'note' => 'x'])->assertForbidden();

        $this->actingAs($cashier)->get(route('admin.loyalty.members'))
            ->assertInertia(fn ($page) => $page->component('Loyalty::Members', false)->where('members.data.0.name', 'Ali')->where('members.data.0.points', 120)->where('canAdjust', false));
        $this->actingAs($manager)->getJson(route('admin.loyalty.members.history', $customer->id))->assertJsonPath('moves.0.points', 120);

        $card = app(GiftCards::class)->issue(10000, $manager->id);
        $this->actingAs($manager)->post(route('admin.loyalty.cards.adjust', $card), ['amount' => -20000, 'note' => 'x'])->assertSessionHasErrors('amount');
        $this->actingAs($manager)->post(route('admin.loyalty.cards.adjust', $card), ['amount' => -4000, 'note' => 'Damaged goods'])->assertSessionHasNoErrors();
        $this->assertSame(6000, $card->fresh()->balance);
        $this->actingAs($cashier)->post(route('admin.loyalty.cards.store'), ['amount' => 1000])->assertForbidden();
        $this->actingAs($cashier)->get(route('admin.loyalty.cards'))->assertInertia(fn ($page) => $page->component('Loyalty::GiftCards', false)->has('cards.data', 1));

        // The cashier screen gets the rules and the points.
        Setting::put('loyalty.point_value', 25);
        $config = $this->register();
        $this->openSession($cashier, 0, $config);
        $this->actingAs($cashier)->get(route('pos.screen', $config))
            ->assertInertia(fn ($page) => $page->where('loyalty.point_value', 25)->where("loyalty.points.{$customer->id}", 120));
    }
}
