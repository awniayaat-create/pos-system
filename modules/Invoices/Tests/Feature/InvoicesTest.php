<?php

namespace Modules\Invoices\Tests\Feature;

use App\Models\Setting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Accounting\Models\JournalEntry;
use Modules\Accounting\Services\Statements;
use Modules\Customers\Models\Customer;
use Modules\Invoices\Models\SalesDocument;
use Tests\Support\PosFixtures;
use Tests\TestCase;

class InvoicesTest extends TestCase
{
    use PosFixtures, RefreshDatabase;

    public function test_a_quotation_becomes_a_posted_paid_invoice(): void
    {
        $owner = User::factory()->owner()->create();
        $customer = Customer::factory()->create(['name' => 'شركة النهرين']);
        $cement = $this->product(8000, ['name' => 'Cement', 'cost' => 6000]);

        $this->actingAs($owner)->get(route('admin.invoices.create', ['kind' => 'quote']))->assertOk()->assertInertia(fn ($page) => $page->component('Invoices::Form', false));
        $this->actingAs($owner)->post(route('admin.invoices.store'), [
            'kind' => 'quote', 'customer_id' => $customer->id, 'issue_date' => '2026-12-07', 'due_date' => '2026-12-21',
            'lines' => [
                ['product_id' => $cement->id, 'description' => 'Cement 50kg', 'quantity' => '100', 'unit_price' => '8000', 'discount_percent' => '5'],
                ['description' => 'Delivery', 'quantity' => '1', 'unit_price' => '25000', 'tax_percent' => '10'],
            ],
        ])->assertSessionHasNoErrors();
        $quote = SalesDocument::sole();
        $this->assertSame(760000 + 25000 + 2500, $quote->total);
        $this->assertSame(2500, $quote->tax);

        $this->post(route('admin.invoices.status', $quote), ['status' => 'sent'])->assertSessionHasNoErrors();
        $this->assertSame('QUO-000001', $quote->refresh()->number);
        $this->post(route('admin.invoices.convert', $quote))->assertSessionHasNoErrors();
        $invoice = SalesDocument::where('kind', 'invoice')->sole();
        $this->assertSame('invoiced', $quote->refresh()->status);
        $this->assertSame($quote->total, $invoice->total);
        $this->assertCount(2, $invoice->lines);

        $this->post(route('admin.invoices.post', $invoice))->assertSessionHasNoErrors();
        $invoice->refresh();
        $this->assertSame(['INV-000001', 'posted', 600000], [$invoice->number, $invoice->status, $invoice->cost]);
        $this->assertSame($invoice->total, $customer->refresh()->balance);
        $this->assertNotNull(JournalEntry::where('source', 'invoice')->first());

        $this->post(route('admin.invoices.pay', $invoice), ['amount' => '900000', 'payment_method_id' => $this->cashId()])->assertSessionHasErrors('amount');
        $this->post(route('admin.invoices.pay', $invoice), ['amount' => '500000', 'payment_method_id' => $this->cashId()])->assertSessionHasNoErrors();
        $this->post(route('admin.invoices.pay', $invoice), ['amount' => '287500', 'payment_method_id' => $this->cardId(), 'reference' => 'POS-77'])->assertSessionHasNoErrors();
        $this->assertSame('paid', $invoice->refresh()->status);
        $this->assertSame(0, $customer->refresh()->balance);

        $rows = app(Statements::class)->balances(null, '2026-12-31');
        $this->assertSame(0, $rows->firstWhere('key', 'receivable')['balance']);
        $this->assertSame(500000, $rows->firstWhere('key', 'cash')['balance']);
        $this->assertSame(760000 + 25000, $rows->firstWhere('key', 'sales')['balance']);
        $this->assertSame(600000, $rows->firstWhere('key', 'cogs')['balance']);
        $this->assertTrue(app(Statements::class)->balanceSheet('2026-12-31')['balanced']);

        $this->post(route('admin.invoices.post', $invoice))->assertSessionHasErrors('status');
        $this->get(route('admin.invoices.edit', $invoice))->assertForbidden();
        $this->get(route('admin.invoices.index'))->assertOk()->assertInertia(fn ($page) => $page->has('docs.data', 1));
        $this->get(route('admin.invoices.show', $invoice))->assertOk()->assertInertia(fn ($page) => $page->where('doc.customer.name', 'شركة النهرين')->has('doc.payments', 2));
    }

    public function test_the_a4_print_carries_the_zatca_qr_when_enabled(): void
    {
        $owner = User::factory()->owner()->create();
        Setting::put('company.name', 'Riyadh Store');
        Setting::put('company.tax_id', '310122393500003');
        Setting::put('receipts.zatca_qr', true);
        $customer = Customer::factory()->create();
        $this->actingAs($owner)->post(route('admin.invoices.store'), ['customer_id' => $customer->id, 'issue_date' => '2026-12-07',
            'lines' => [['description' => 'Service', 'quantity' => '1', 'unit_price' => '1000', 'tax_percent' => '15']]]);
        $invoice = SalesDocument::sole();
        $this->get(route('admin.invoices.print', $invoice))->assertInertia(fn ($page) => $page->where('zatca', null));
        $this->post(route('admin.invoices.post', $invoice))->assertSessionHasNoErrors();
        $this->get(route('admin.invoices.print', $invoice))->assertOk()->assertInertia(fn ($page) => $page->component('Invoices::Print', false)
            ->where('zatca', fn ($qr) => str_contains(base64_decode($qr), 'Riyadh Store') && str_contains(base64_decode($qr), '1150.00')));

        $this->actingAs(User::factory()->role('cashier')->create())->get(route('admin.invoices.index'))->assertForbidden();
    }
}
