<?php

namespace Modules\Customers\Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Customers\Models\Customer;
use Modules\Customers\Models\LedgerEntry;
use Modules\Customers\Services\CustomerLedger;
use Modules\Orders\Models\Order;
use Tests\Support\PosFixtures;
use Tests\TestCase;

class CustomerAccountTest extends TestCase
{
    use PosFixtures, RefreshDatabase;

    private function creditId(): int
    {
        return (int) DB::table('payment_methods')->where('type', 'credit')->value('id');
    }

    private function sell(User $cashier, $session, Customer $customer, int $price, ?array $payments = null): array
    {
        $creditId = $this->creditId();
        DB::table('pos_config_payment_method')->insertOrIgnore(['pos_config_id' => $session->pos_config_id, 'payment_method_id' => $creditId]);
        $product = $this->product($price);

        return $this->actingAs($cashier)->postJson(route('pos.orders.sync'), ['orders' => [
            $this->orderPayload($session, [$this->line($product)], $payments ?? [['method_id' => $creditId, 'amount' => $price]], ['customer_id' => $customer->id]),
        ]])->assertOk()->json('results.0');
    }

    public function test_a_credit_sale_goes_on_the_customer_account(): void
    {
        $cashier = User::factory()->role('cashier')->create();
        $session = $this->openSession($cashier);
        $customer = Customer::factory()->credit()->create();

        $result = $this->sell($cashier, $session, $customer, 25000);
        $this->assertSame('accepted', $result['status']);
        $this->assertSame([], $result['flags']);

        $customer->refresh();
        $this->assertSame(25000, $customer->balance);
        $entry = LedgerEntry::sole();
        $this->assertSame('sale', $entry->type);
        $this->assertSame(Order::sole()->id, $entry->pos_order_id);
    }

    public function test_part_cash_part_credit_only_puts_the_credit_part_on_account(): void
    {
        $cashier = User::factory()->role('cashier')->create();
        $session = $this->openSession($cashier);
        $customer = Customer::factory()->credit()->create();

        $this->sell($cashier, $session, $customer, 10000, [['method_id' => $this->cashId(), 'amount' => 4000], ['method_id' => $this->creditId(), 'amount' => 6000]]);
        $this->assertSame(6000, $customer->fresh()->balance);
    }

    public function test_credit_beyond_the_limit_is_recorded_and_flagged(): void
    {
        $cashier = User::factory()->role('cashier')->create();
        $session = $this->openSession($cashier);
        $limited = Customer::factory()->credit(20000)->create();
        $noCredit = Customer::factory()->create();

        $this->assertSame('credit_limit', $this->sell($cashier, $session, $limited, 25000)['flags'][0]['type']);
        $this->assertSame('credit_limit', $this->sell($cashier, $session, $noCredit, 1000)['flags'][0]['type']);
        $this->assertSame(25000, $limited->fresh()->balance);
    }

    public function test_unknown_customers_are_refused(): void
    {
        $cashier = User::factory()->role('cashier')->create();
        $session = $this->openSession($cashier);
        $product = $this->product(1000);

        $this->actingAs($cashier)->postJson(route('pos.orders.sync'), ['orders' => [
            $this->orderPayload($session, [$this->line($product)], null, ['customer_id' => 999]),
        ]])->assertJsonPath('results.0.reason', 'customer_unknown');
    }

    public function test_paying_a_debt_at_the_register_puts_cash_in_the_drawer_once(): void
    {
        $cashier = User::factory()->role('cashier')->create();
        $session = $this->openSession($cashier, 0);
        $customer = Customer::factory()->credit()->create();
        $this->sell($cashier, $session, $customer, 30000);
        $uuid = (string) Str::uuid();

        $payload = ['amount' => '10000', 'method_id' => $this->cashId(), 'session_id' => $session->id, 'client_uuid' => $uuid];
        $this->actingAs($cashier)->postJson(route('pos.customers.payments', $customer), $payload)->assertCreated()->assertJsonPath('customer.balance', 20000);
        $this->actingAs($cashier)->postJson(route('pos.customers.payments', $customer), $payload)->assertCreated()->assertJsonPath('customer.balance', 20000);

        $report = $this->actingAs($cashier)->getJson(route('pos.sessions.report', $session))->json();
        $this->assertSame(10000, $report['cash']['in']);
        $this->assertSame(10000, $report['cash']['expected']);
        $this->assertSame(20000, app(CustomerLedger::class)->recomputed($customer->id));
    }

    public function test_a_credit_refund_takes_the_debt_off(): void
    {
        $manager = User::factory()->role('manager')->create();
        $session = $this->openSession($manager);
        $customer = Customer::factory()->credit()->create();
        $sale = $this->sell($manager, $session, $customer, 8000);
        $order = Order::with('lines')->find($sale['id']);
        $line = $order->lines->first();

        $this->actingAs($manager)->postJson(route('pos.orders.sync'), ['orders' => [[
            'client_uuid' => (string) Str::uuid(), 'session_id' => $session->id, 'refunded_order_id' => $order->id, 'customer_id' => $customer->id,
            'lines' => [['product_id' => $line->product_id, 'quantity' => '-1', 'unit_price' => 8000, 'refunded_line_id' => $line->id]],
            'payments' => [['method_id' => $this->creditId(), 'amount' => -8000]],
        ]]])->assertJsonPath('results.0.status', 'accepted');

        $this->assertSame(0, $customer->fresh()->balance);
        $this->assertSame(['sale', 'refund'], LedgerEntry::orderBy('id')->pluck('type')->all());
    }

    public function test_back_office_statement_adjustment_and_export(): void
    {
        $manager = User::factory()->role('manager')->create();
        $cashier = User::factory()->role('cashier')->create();
        $customer = Customer::factory()->credit()->create();

        $this->actingAs($cashier)->post(route('admin.customers.adjust', $customer), ['amount' => '5000', 'note' => 'Old debt'])->assertForbidden();
        $this->actingAs($manager)->post(route('admin.customers.adjust', $customer), ['amount' => '5000', 'note' => 'Old debt'])->assertRedirect();
        $this->actingAs($manager)->post(route('admin.customers.payments', $customer), ['amount' => '2000', 'method_id' => $this->cardId()])->assertRedirect();
        $this->assertSame(3000, $customer->fresh()->balance);

        $this->actingAs($manager)->get(route('admin.customers.show', $customer))->assertOk();
        $csv = $this->actingAs($manager)->get(route('admin.customers.export', $customer))->assertOk()->streamedContent();
        $this->assertStringContainsString('5000', $csv);

        $this->actingAs($manager)->delete(route('admin.customers.destroy', $customer))->assertStatus(422);
    }

    public function test_cashiers_can_add_customers_and_load_the_list(): void
    {
        $cashier = User::factory()->role('cashier')->create();
        $this->actingAs($cashier)->postJson(route('pos.customers.store'), ['name' => 'Hassan', 'phone' => '0770'])->assertCreated();
        $this->actingAs($cashier)->getJson(route('pos.customers.index'))->assertOk()->assertJsonPath('customers.0.name', 'Hassan');
    }
}
