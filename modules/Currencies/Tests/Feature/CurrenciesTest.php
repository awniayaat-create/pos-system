<?php

namespace Modules\Currencies\Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Modules\Currencies\Services\ExchangeRates;
use Modules\Orders\Models\Order;
use Modules\Sessions\Services\SessionReport;
use Tests\Support\PosFixtures;
use Tests\TestCase;

class CurrenciesTest extends TestCase
{
    use PosFixtures, RefreshDatabase;

    private function dollarsId(): int
    {
        return (int) DB::table('payment_methods')->where('type', 'foreign_cash')->value('id');
    }

    public function test_a_new_rate_reprices_products_priced_in_dollars(): void
    {
        $manager = User::factory()->role('manager')->create();
        $phone = $this->product(1);
        $this->actingAs($manager)->post(route('admin.currencies.rates.store'), ['currency' => 'USD', 'rate' => '1310'])->assertRedirect();
        // $199.99 at 1,310 = 261,986.9 → rounded to 250 = 262,000
        $this->actingAs($manager)->post(route('admin.currencies.prices.store'), ['currency' => 'USD', 'product_id' => $phone->id, 'amount' => 19999])->assertRedirect();
        $this->assertSame(262000, $phone->fresh()->price);

        $this->actingAs($manager)->post(route('admin.currencies.rates.store'), ['currency' => 'USD', 'rate' => '1500.5'])->assertRedirect();
        $this->assertSame('1500.5', app(ExchangeRates::class)->rate('USD'));
        $this->assertSame(300000, $phone->fresh()->price); // 300,084.995 → 300,000

        $this->actingAs($manager)->get(route('admin.currencies.index'))->assertOk()
            ->assertInertia(fn ($page) => $page->component('Currencies::ExchangeRate', false)->where('rate', '1500.5')->has('prices', 1)->has('history', 2));

        $cashier = User::factory()->role('cashier')->create();
        $this->actingAs($cashier)->post(route('admin.currencies.rates.store'), ['currency' => 'USD', 'rate' => '1'])->assertForbidden();
    }

    public function test_paying_in_dollars_gives_change_in_dinars_from_the_drawer(): void
    {
        $cashier = User::factory()->role('manager')->create();
        $session = $this->openSession($cashier, 50000);
        $product = $this->product(22000);

        $result = $this->actingAs($cashier)->postJson(route('pos.orders.sync'), ['orders' => [
            $this->orderPayload($session, [$this->line($product)], [['method_id' => $this->dollarsId(), 'amount' => 26200, 'foreign_amount' => 2000, 'rate' => '1310']]),
        ]])->assertOk()->json('results.0');
        $this->assertSame('accepted', $result['status'], json_encode($result));

        $order = Order::with('payments')->find($result['id']);
        $dollars = $order->payments->firstWhere('payment_method_id', $this->dollarsId());
        $this->assertSame(26200, $dollars->amount);
        $this->assertSame(2000, (int) $dollars->foreign_amount);
        $this->assertSame(-4200, $order->payments->firstWhere('payment_method_id', $this->cashId())->amount);

        $report = app(SessionReport::class)->build($session->fresh());
        $this->assertSame(50000 - 4200, $report['cash']['expected']);
        $usd = collect($report['payments'])->firstWhere('method_id', $this->dollarsId());
        $this->assertSame(2000, $usd['foreign_amount']);
        $this->assertSame('USD', $usd['currency']);
    }

    public function test_the_server_works_out_the_worth_and_needs_a_rate(): void
    {
        $cashier = User::factory()->role('manager')->create();
        $session = $this->openSession($cashier);
        $product = $this->product(13100);

        // The device's dinar amount is ignored: $10 at 1,310 is 13,100.
        $ok = $this->actingAs($cashier)->postJson(route('pos.orders.sync'), ['orders' => [
            $this->orderPayload($session, [$this->line($product)], [['method_id' => $this->dollarsId(), 'amount' => 1, 'foreign_amount' => 1000, 'rate' => '1310']]),
        ]])->json('results.0');
        $this->assertSame('accepted', $ok['status'], json_encode($ok));

        $bad = $this->actingAs($cashier)->postJson(route('pos.orders.sync'), ['orders' => [
            $this->orderPayload($session, [$this->line($product)], [['method_id' => $this->dollarsId(), 'amount' => 13100]]),
        ]])->json('results.0');
        $this->assertSame('rejected', $bad['status']);
        $this->assertSame('foreign_amount', $bad['code'] ?? $bad['reason'] ?? null, json_encode($bad));
    }
}
