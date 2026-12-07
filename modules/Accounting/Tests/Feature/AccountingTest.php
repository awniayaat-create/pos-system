<?php

namespace Modules\Accounting\Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Modules\Accounting\Models\Account;
use Modules\Accounting\Models\BankStatementLine;
use Modules\Accounting\Models\JournalEntry;
use Modules\Accounting\Services\Statements;
use Modules\Customers\Actions\ReceivePayment;
use Modules\Customers\Models\Customer;
use Modules\Orders\Models\Order;
use Modules\Purchasing\Models\SupplierBill;
use Modules\Purchasing\Services\PurchaseBook;
use Tests\Support\PosFixtures;
use Tests\TestCase;

class AccountingTest extends TestCase
{
    use PosFixtures, RefreshDatabase;

    private function balance(string $key): int
    {
        $today = now(config('pos.timezone', 'UTC'))->toDateString();

        return (int) app(Statements::class)->balances(null, $today)->firstWhere('key', $key)['balance'];
    }

    public function test_the_unified_chart_is_installed(): void
    {
        $this->assertSame('نقدية في الصندوق', Account::where('code', '181')->value('name'));
        $this->assertSame('261', Account::byKey('payables')->code);
        $this->assertSame('18', Account::byKey('cash')->parent->code);
    }

    public function test_sales_refunds_and_customer_debt_post_balanced_entries(): void
    {
        $cashier = User::factory()->role('cashier')->create();
        $session = $this->openSession($cashier);
        $product = $this->product(10000, ['cost' => 6000]);
        $customer = Customer::factory()->credit()->create();
        $creditId = (int) DB::table('payment_methods')->where('type', 'credit')->value('id');
        DB::table('pos_config_payment_method')->insertOrIgnore(['pos_config_id' => $session->pos_config_id, 'payment_method_id' => $creditId]);

        $cash = $this->orderPayload($session, [$this->line($product, '2')], null, ['tip' => 1000]);
        $cash['payments'][0]['amount'] = 21000;
        $credit = $this->orderPayload($session, [$this->line($product)], [['method_id' => $creditId, 'amount' => 10000]], ['customer_id' => $customer->id]);
        $this->actingAs($cashier)->postJson(route('pos.orders.sync'), ['orders' => [$cash, $credit]])->assertOk();

        $this->assertSame(2, JournalEntry::where('source', 'pos_order')->count());
        $this->assertSame(21000, $this->balance('cash'));
        $this->assertSame(10000, $this->balance('receivable'));
        $this->assertSame(30000, $this->balance('sales'));
        $this->assertSame(1000, $this->balance('tips'));
        $this->assertSame(18000, $this->balance('cogs'));
        $this->assertSame(-18000, $this->balance('inventory'));

        app(ReceivePayment::class)($customer->fresh(), $cashier, 4000, $this->cashId());
        $this->assertSame(6000, $this->balance('receivable'));
        $this->assertSame(25000, $this->balance('cash'));

        // a refund reverses the sale's sides
        $order = Order::where('customer_id', null)->first();
        $manager = User::factory()->role('manager')->create();
        $refund = $this->orderPayload($session, [['product_id' => $product->id, 'quantity' => '-1', 'unit_price' => 10000, 'refunded_line_id' => $order->lines->first()->id]],
            [['method_id' => $this->cashId(), 'amount' => -10000]], ['refunded_order_id' => $order->id]);
        $this->actingAs($manager)->postJson(route('pos.orders.sync'), ['orders' => [$refund]])->assertOk();
        $this->assertSame(20000, $this->balance('sales'));
        $this->assertSame(12000, $this->balance('cogs'));

        foreach (JournalEntry::with('lines')->get() as $entry) {
            $this->assertSame($entry->lines->sum('debit'), $entry->lines->sum('credit'), $entry->memo);
        }
        $sheet = app(Statements::class)->balanceSheet(now()->toDateString());
        $this->assertTrue($sheet['balanced']);
        $pnl = app(Statements::class)->profitAndLoss(now()->startOfYear()->toDateString(), now()->toDateString());
        $this->assertSame(20000 - 12000, $pnl['net']);
    }

    public function test_supplier_bills_and_payments_post_to_suppliers(): void
    {
        $owner = User::factory()->owner()->create();
        $supplier = DB::table('suppliers')->insertGetId(['name' => 'Baghdad Dairy', 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
        $book = app(PurchaseBook::class);
        $bill = $book->bill($supplier, 50000, 'INV-1', $owner->id, null, now()->toDateString());
        $book->pay(SupplierBill::find($bill->id), 20000, 'bank', 'TRX', $owner->id);

        $this->assertSame(30000, $this->balance('payables'));
        $this->assertSame(-20000, $this->balance('bank'));
        $this->assertSame(50000, $this->balance('supplies'));
        $this->assertSame('Baghdad Dairy', DB::table('journal_lines')->whereNotNull('partner')->value('partner'));
    }

    public function test_the_accountant_posts_reverses_and_reconciles_the_bank(): void
    {
        $accountant = User::factory()->role('accountant')->create();
        $bank = Account::byKey('bank');
        $capital = Account::byKey('capital');

        $this->actingAs($accountant)->post(route('admin.accounting.journal.store'), ['date' => now()->toDateString(), 'memo' => 'Opening capital', 'lines' => [
            ['account_id' => $bank->id, 'debit' => '5000000'], ['account_id' => $capital->id, 'credit' => '4000000'],
        ]])->assertSessionHasErrors('lines');
        $this->actingAs($accountant)->post(route('admin.accounting.journal.store'), ['date' => now()->toDateString(), 'memo' => 'Opening capital', 'lines' => [
            ['account_id' => $bank->id, 'debit' => '5000000'], ['account_id' => $capital->id, 'credit' => '5000000'],
        ]])->assertSessionHasNoErrors();
        $entry = JournalEntry::sole();

        $this->actingAs($accountant)->post(route('admin.accounting.bank.import'), ['account_id' => $bank->id,
            'csv' => "Date,Description,Amount\n".now()->toDateString().",Deposit,\"5,000,000\"\n".now()->toDateString().',Fee,-2500'])->assertSessionHasNoErrors();
        $this->assertSame(2, BankStatementLine::count());
        $this->assertNotNull(BankStatementLine::where('amount', 5000000)->value('journal_line_id'));
        $this->assertNull(BankStatementLine::where('amount', -2500)->value('journal_line_id'));

        $this->actingAs($accountant)->get(route('admin.accounting.bank', ['account' => $bank->id]))->assertOk()
            ->assertInertia(fn ($page) => $page->component('Accounting::Bank', false)->where('totals.unmatched', 1)->where('totals.book', 5000000));

        $this->actingAs($accountant)->post(route('admin.accounting.journal.reverse', $entry))->assertSessionHasNoErrors();
        $this->actingAs($accountant)->post(route('admin.accounting.journal.reverse', $entry))->assertSessionHasErrors('entry');
        $this->assertSame(0, $this->balance('bank'));

        $this->actingAs($accountant)->get(route('admin.accounting.statements'))->assertOk()->assertInertia(fn ($page) => $page->component('Accounting::Statements', false)->where('balance.balanced', true));
        $this->actingAs($accountant)->get(route('admin.accounting.journal', ['account' => $bank->id]))->assertOk()->assertInertia(fn ($page) => $page->where('ledger.closing', 0));
        $this->actingAs($accountant)->get(route('admin.accounting.accounts'))->assertOk();
        $this->actingAs($accountant)->post(route('admin.accounting.accounts.store'), ['code' => '1831', 'name' => 'مصرف الرافدين', 'type' => 'asset', 'parent_id' => $bank->parent_id])->assertSessionHasNoErrors();
        $this->actingAs(User::factory()->role('cashier')->create())->get(route('admin.accounting.journal'))->assertForbidden();
    }
}
