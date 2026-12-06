<?php

namespace Modules\Reports\Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Modules\Catalog\Models\Product;
use Modules\Catalog\Models\Tax;
use Modules\Orders\Models\Order;
use Modules\Sessions\Models\PosSession;
use Tests\Support\PosFixtures;
use Tests\TestCase;

class SalesReportTest extends TestCase
{
    use PosFixtures, RefreshDatabase;

    private function sell(User $user, PosSession $session, Product $product, string $qty, string $at, array $extra = []): void
    {
        $payload = $this->orderPayload($session, [$this->line($product, $qty)], null, ['ordered_at' => $at] + $extra);
        $this->actingAs($user)->postJson(route('pos.orders.sync'), ['orders' => [$payload]])
            ->assertOk()->assertJsonPath('results.0.status', 'accepted');
    }

    private function manager(): User
    {
        return User::factory()->role('manager')->create();
    }

    public function test_sales_are_recorded_by_local_day_and_hour(): void
    {
        config(['pos.timezone' => 'Asia/Baghdad']);
        $user = $this->manager();
        $session = $this->openSession($user);
        $product = $this->product(1000, ['cost' => 600]);
        // 22:30 UTC on the 1st is 01:30 on the 2nd in Baghdad.
        $this->sell($user, $session, $product, '2', '2026-11-01T22:30:00Z');
        $this->sell($user, $session, $product, '1', '2026-11-02T09:00:00Z');

        $rows = DB::table('report_orders')->orderBy('id')->get();
        $this->assertCount(2, $rows);
        $this->assertSame('2026-11-02', substr((string) $rows[0]->local_date, 0, 10));
        $this->assertSame(1, (int) $rows[0]->local_hour);
        $this->assertSame(12, (int) $rows[1]->local_hour);
        $this->assertSame(2000, (int) $rows[0]->net);
        $this->assertSame(1200, (int) $rows[0]->cost);
        $this->assertSame(2, DB::table('report_sales_lines')->count());
        $this->assertSame(2, DB::table('report_sales_payments')->count());
    }

    public function test_sales_page_sums_sales_refunds_and_profit(): void
    {
        $user = $this->manager();
        $session = $this->openSession($user);
        $product = $this->product(1000, ['cost' => 600]);
        $now = now()->toIso8601String();
        $this->sell($user, $session, $product, '3', $now);
        $sale = Order::first();
        $this->sell($user, $session, $product, '-1', $now, [
            'refunded_order_id' => $sale->id,
            'lines' => [$this->line($product, '-1', ['refunded_line_id' => $sale->lines()->value('id')])],
            'payments' => [['method_id' => $this->cashId(), 'amount' => -1000]],
        ]);

        $today = now(config('pos.timezone'))->toDateString();
        $this->actingAs($user)->get(route('admin.reports.sales', ['from' => $today, 'to' => $today]))
            ->assertOk()
            ->assertInertia(fn ($page) => $page->component('Reports::Reports/Sales', false)
                ->where('summary.orders', 1)
                ->where('summary.refunds', 1)
                ->where('summary.total', 2000)
                ->where('summary.refunded', 1000)
                ->where('summary.profit', 2000 - 1200)
                ->has('byDay', 1)
                ->has('byHour', 24)
                ->where('byPayment.0.amount', 2000));
    }

    public function test_products_report_groups_by_product_and_hides_profit_without_permission(): void
    {
        $user = $this->manager();
        $session = $this->openSession($user);
        $product = $this->product(500, ['cost' => 200]);
        $this->sell($user, $session, $product, '1', now()->toIso8601String());
        $this->sell($user, $session, $product, '2', now()->toIso8601String());

        $this->actingAs($user)->get(route('admin.reports.products'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page->component('Reports::Reports/Products', false)
                ->has('rows', 1)
                ->where('rows.0.quantity', '3')
                ->where('rows.0.net', 1500)
                ->where('rows.0.profit', 900));

        $accountant = User::factory()->role('accountant')->create();
        DB::table('role_permissions')->insert(['role' => 'accountant', 'permission' => 'reports.profit', 'allowed' => false, 'created_at' => now(), 'updated_at' => now()]);
        cache()->flush();
        $this->actingAs($accountant)->get(route('admin.reports.products'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page->missing('rows.0.profit')->where('canProfit', false));
    }

    public function test_csv_export_and_rebuild(): void
    {
        $user = $this->manager();
        $session = $this->openSession($user);
        $product = $this->product(700);
        $this->sell($user, $session, $product, '1', now()->toIso8601String());

        $csv = $this->actingAs($user)->get(route('admin.reports.products.csv'))->assertOk()->streamedContent();
        $this->assertStringContainsString($product->name, $csv);

        DB::table('report_orders')->delete();
        DB::table('report_sales_lines')->delete();
        $this->artisan('reports:rebuild')->assertSuccessful();
        $this->assertSame(1, DB::table('report_orders')->count());
        $this->assertSame(1, DB::table('report_sales_lines')->count());
    }

    public function test_tax_report_splits_by_rate_and_the_accountant_gets_an_excel_workbook(): void
    {
        $user = User::factory()->role('accountant')->create();
        $seller = $this->manager();
        $session = $this->openSession($seller);
        $vat = Tax::create(['name' => 'VAT 10%', 'type' => 'percent', 'amount' => '10', 'price_include' => true, 'is_active' => true]);
        $taxed = $this->product(1100, [], $vat);
        $plain = $this->product(500);
        $now = now()->toIso8601String();
        $this->sell($seller, $session, $taxed, '2', $now);
        $this->sell($seller, $session, $plain, '1', $now);

        $today = now(config('pos.timezone'))->toDateString();
        $this->actingAs($user)->get(route('admin.reports.taxes', ['from' => $today, 'to' => $today]))
            ->assertOk()
            ->assertInertia(fn ($page) => $page->component('Reports::Reports/Taxes', false)
                ->where('taxes.0.name', 'VAT 10%')
                ->where('taxes.0.sales_base', 2000)
                ->where('taxes.0.tax', 200)
                ->where('taxes.1.id', null)
                ->where('taxes.1.sales_base', 500)
                ->where('months.0.tax', 200)
                ->where('months.0.total', 2700));

        $res = $this->actingAs($user)->get(route('admin.reports.accounting', ['from' => $today, 'to' => $today]))->assertOk();
        $this->assertStringContainsString('spreadsheetml', $res->headers->get('Content-Type'));
        $path = $res->getFile()->getPathname();
        $zip = new \ZipArchive;
        $this->assertTrue($zip->open($path));
        $this->assertSame(6, substr_count($zip->getFromName('xl/workbook.xml'), '<sheet '));
        $this->assertStringContainsString('VAT 10%', $zip->getFromName('xl/worksheets/sheet4.xml'));
        $this->assertStringContainsString('<v>200</v>', $zip->getFromName('xl/worksheets/sheet4.xml'));
        $zip->close();

        // Rebuilding keeps the tax rows.
        $this->artisan('reports:rebuild')->assertSuccessful();
        $this->assertSame(200, (int) DB::table('report_sales_taxes')->sum('amount'));
    }

    public function test_cashier_cannot_open_reports(): void
    {
        $this->actingAs(User::factory()->role('cashier')->create())->get(route('admin.reports.sales'))->assertForbidden();
    }
}
