<?php

namespace Modules\Purchasing\Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Support\PosFixtures;
use Tests\TestCase;

class PurchasingTest extends TestCase
{
    use PosFixtures, RefreshDatabase;

    private function supplier(string $phone = '07701234567'): int
    {
        return DB::table('suppliers')->insertGetId(['name' => 'Baghdad Dairy', 'phone' => $phone, 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
    }

    public function test_an_order_suggested_from_low_stock_is_sent_received_billed_and_paid(): void
    {
        $manager = User::factory()->role('manager')->create();
        $milk = $this->product(1500, ['type' => 'stockable', 'cost' => 1000, 'name' => 'Milk']);
        $cheese = $this->product(5000, ['type' => 'stockable', 'cost' => 3000, 'name' => 'Cheese']);
        $shelf = DB::table('stock_locations')->where('type', 'internal')->value('id');
        DB::table('stock_quants')->insert(['product_id' => $milk->id, 'location_id' => $shelf, 'quantity' => '10', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('stock_reorder_rules')->insert(['product_id' => $milk->id, 'location_id' => $shelf, 'min_quantity' => '12', 'max_quantity' => '50', 'created_at' => now(), 'updated_at' => now()]);
        $supplier = $this->supplier();

        $this->actingAs($manager)->get(route('admin.purchases.create', ['suggest' => 1]))->assertOk()
            ->assertInertia(fn ($page) => $page->component('Purchasing::Orders/Form', false)->where('lines.0.product_id', $milk->id)->where('lines.0.quantity', '40.000'));

        $this->post(route('admin.purchases.store'), ['supplier_id' => $supplier, 'location_id' => $shelf, 'lines' => [
            ['product_id' => $milk->id, 'quantity' => '40', 'unit_cost' => '1250'],
            ['product_id' => $cheese->id, 'quantity' => '5', 'unit_cost' => '3000'],
        ]])->assertSessionHasNoErrors();
        $order = DB::table('purchase_orders')->first();
        $this->assertSame(65000, (int) $order->total); // 40 × 1250 + 5 × 3000

        $this->post(route('admin.purchases.send', $order->id))->assertSessionHas('whatsapp', fn ($link) => str_starts_with($link, 'https://wa.me/9647701234567'));
        $this->assertSame('sent', DB::table('purchase_orders')->value('state'));

        // Only 3 cheeses came.
        $cheeseLine = DB::table('purchase_order_lines')->where('product_id', $cheese->id)->value('id');
        $this->post(route('admin.purchases.receive', $order->id), ['received' => [$cheeseLine => '3'], 'supplier_reference' => 'INV-88'])->assertSessionHasNoErrors();

        $this->assertSame(50.0, (float) DB::table('stock_quants')->where('product_id', $milk->id)->sum('quantity'));
        $this->assertSame(3.0, (float) DB::table('stock_quants')->where('product_id', $cheese->id)->sum('quantity'));
        $this->assertSame(1200, (int) DB::table('products')->where('id', $milk->id)->value('cost')); // (10×1000 + 40×1250) / 50
        $this->assertSame('received', DB::table('purchase_orders')->value('state'));
        $this->assertSame('done', DB::table('stock_pickings')->value('state'));

        $bill = DB::table('supplier_bills')->first();
        $this->assertSame(59000, (int) $bill->total); // 50000 + 3 × 3000
        $this->assertSame('INV-88', $bill->supplier_reference);
        $this->post(route('admin.purchases.receive', $order->id))->assertSessionHasErrors('state');

        $this->post(route('admin.bills.pay', $bill->id), ['amount' => '60000', 'method' => 'cash'])->assertSessionHasErrors('amount');
        $this->post(route('admin.bills.pay', $bill->id), ['amount' => '20000', 'method' => 'cash'])->assertSessionHasNoErrors();
        $this->post(route('admin.bills.pay', $bill->id), ['amount' => '39000', 'method' => 'bank', 'reference' => 'TRX-1'])->assertSessionHasNoErrors();
        $this->assertSame('paid', DB::table('supplier_bills')->value('state'));
        $this->get(route('admin.bills.index'))->assertOk()->assertInertia(fn ($page) => $page->where('totals.owed', 0));
    }

    public function test_cashiers_cannot_order_and_stock_keepers_cannot_pay(): void
    {
        $supplier = $this->supplier();
        $this->actingAs(User::factory()->role('cashier')->create())->get(route('admin.purchases.index'))->assertForbidden();

        $keeper = User::factory()->role('stock_keeper')->create();
        $this->actingAs($keeper)->post(route('admin.bills.store'), ['supplier_id' => $supplier, 'total' => '100', 'bill_date' => '2026-12-01', 'due_on' => '2026-12-10'])->assertSessionHasNoErrors();
        $bill = DB::table('supplier_bills')->first();
        $this->assertSame(100, (int) $bill->total);
        $this->post(route('admin.bills.pay', $bill->id), ['amount' => '10', 'method' => 'cash'])->assertForbidden();
    }
}
