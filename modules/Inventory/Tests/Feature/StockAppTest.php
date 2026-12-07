<?php

namespace Modules\Inventory\Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Modules\Inventory\Models\StockQuant;
use Tests\Support\PosFixtures;
use Tests\TestCase;

class StockAppTest extends TestCase
{
    use PosFixtures, RefreshDatabase;

    public function test_a_stock_keeper_looks_up_counts_and_receives_by_scanning(): void
    {
        $keeper = User::factory()->role('stock_keeper')->create();
        $water = $this->product(250, ['type' => 'stockable', 'cost' => 150, 'name' => 'Water', 'sku' => 'W-500']);
        DB::table('product_barcodes')->insert(['product_id' => $water->id, 'barcode' => '6260000000017', 'quantity' => 1]);
        DB::table('product_barcodes')->insert(['product_id' => $water->id, 'barcode' => '6260000000024', 'quantity' => 12]); // a box of 12
        $shelf = (int) DB::table('stock_locations')->where('type', 'internal')->value('id');
        DB::table('stock_quants')->insert(['product_id' => $water->id, 'location_id' => $shelf, 'quantity' => '30', 'created_at' => now(), 'updated_at' => now()]);

        $this->actingAs($keeper)->get(route('stock-app.show'))->assertOk()->assertInertia(fn ($page) => $page->component('Inventory::StockApp', false)->where('canAdjust', true));
        $this->getJson(route('stock-app.lookup', ['code' => '6260000000017']))->assertOk()->assertJsonPath('product.name', 'Water')->assertJsonPath('on_hand.0.quantity', '30');
        $this->getJson(route('stock-app.lookup', ['code' => 'W-500']))->assertOk()->assertJsonPath('product.id', $water->id);
        $this->getJson(route('stock-app.lookup', ['code' => '999']))->assertNotFound();

        // count: a box (12) plus two singles, then fix by hand
        $count = $this->postJson(route('stock-app.counts.store'), ['location_id' => $shelf])->assertCreated()->json('count');
        $this->postJson(route('stock-app.counts.scan', $count['id']), ['product_id' => $water->id, 'quantity' => '12', 'mode' => 'add'])->assertOk();
        $this->postJson(route('stock-app.counts.scan', $count['id']), ['product_id' => $water->id, 'quantity' => '1', 'mode' => 'add']);
        $this->postJson(route('stock-app.counts.scan', $count['id']), ['product_id' => $water->id, 'quantity' => '1', 'mode' => 'add'])->assertJsonPath('line.counted', '14')->assertJsonPath('line.expected', '30');
        $this->postJson(route('stock-app.counts.scan', $count['id']), ['product_id' => $water->id, 'quantity' => '24', 'mode' => 'set'])->assertJsonPath('line.counted', '24');
        $this->getJson(route('stock-app.counts.show', $count['id']))->assertJsonCount(1, 'lines');
        $this->postJson(route('stock-app.counts.validate', $count['id']))->assertOk();
        $this->assertSame(24.0, (float) StockQuant::where('product_id', $water->id)->where('location_id', $shelf)->value('quantity'));

        $this->postJson(route('stock-app.receive'), ['location_id' => $shelf, 'reference' => 'INV-9', 'lines' => [['product_id' => $water->id, 'quantity' => '48']]])
            ->assertCreated()->assertJsonPath('value', 48 * 150);
        $this->assertSame(72.0, (float) StockQuant::where('product_id', $water->id)->where('location_id', $shelf)->value('quantity'));

        $this->actingAs(User::factory()->role('cashier')->create())->postJson(route('stock-app.receive'), ['location_id' => $shelf, 'lines' => [['product_id' => $water->id, 'quantity' => '1']]])->assertForbidden();
    }

    public function test_purchase_orders_are_received_from_the_app(): void
    {
        $manager = User::factory()->role('manager')->create();
        $milk = $this->product(1500, ['type' => 'stockable', 'cost' => 1000, 'name' => 'Milk']);
        $shelf = (int) DB::table('stock_locations')->where('type', 'internal')->value('id');
        $supplier = DB::table('suppliers')->insertGetId(['name' => 'Baghdad Dairy', 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
        $this->actingAs($manager)->post(route('admin.purchases.store'), ['supplier_id' => $supplier, 'location_id' => $shelf, 'lines' => [['product_id' => $milk->id, 'quantity' => '40', 'unit_cost' => '1250']]])->assertSessionHasNoErrors();

        $this->get(route('stock-app.show'))->assertInertia(fn ($page) => $page->where('modes.0.key', 'purchases'));
        $orders = $this->getJson(route('stock-app.purchases'))->assertOk()->json('orders');
        $this->assertSame('Baghdad Dairy', $orders[0]['supplier']);
        $line = $orders[0]['lines'][0]['id'];
        $this->postJson(route('stock-app.purchases.receive', $orders[0]['id']), ['received' => [$line => '36'], 'supplier_reference' => 'INV-1'])->assertOk()->assertJsonPath('total', 36 * 1250);
        $this->assertSame(36.0, (float) StockQuant::where('product_id', $milk->id)->where('location_id', $shelf)->value('quantity'));
    }
}
