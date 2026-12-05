<?php

namespace Modules\Inventory\Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Modules\Inventory\Models\Picking;
use Modules\Inventory\Models\StockCount;
use Modules\Inventory\Models\StockLocation;
use Modules\Inventory\Services\AverageCost;
use Modules\Inventory\Services\LowStock;
use Modules\Inventory\Services\StockLedger;
use Tests\Support\PosFixtures;
use Tests\TestCase;

class InventoryDocumentsTest extends TestCase
{
    use PosFixtures, RefreshDatabase;

    private function keeper(): User
    {
        return User::factory()->role('stock_keeper')->create();
    }

    public function test_average_cost_formula(): void
    {
        // 10 at 1000 + 30 at 2000 → 1750
        $this->assertSame(1750, AverageCost::compute(10000, 1000, 30000, 2000));
        // nothing (or less than nothing) on hand: the new cost
        $this->assertSame(2000, AverageCost::compute(0, 1000, 5000, 2000));
        $this->assertSame(2000, AverageCost::compute(-3000, 1000, 5000, 2000));
    }

    public function test_a_receipt_brings_stock_in_and_blends_the_cost(): void
    {
        $user = $this->keeper();
        $product = $this->product(5000, ['cost' => 1000]);
        app(StockLedger::class)->move($product->id, StockLocation::ofType('supplier'), StockLocation::main(), '10');

        $this->actingAs($user)->post(route('admin.pickings.store'), [
            'type' => 'receipt', 'to_location_id' => StockLocation::main()->id, 'reference' => 'INV-77',
            'lines' => [['product_id' => $product->id, 'quantity' => '30', 'unit_cost' => '2000']],
        ])->assertRedirect();
        $picking = Picking::sole();
        $this->assertSame('draft', $picking->state);
        $this->assertSame('R/00001', $picking->number);
        $this->assertSame('10.000', app(StockLedger::class)->onHand($product->id));

        $this->actingAs($user)->post(route('admin.pickings.validate', $picking))->assertRedirect();
        $this->assertSame('40.000', app(StockLedger::class)->onHand($product->id));
        $this->assertSame(1750, $product->fresh()->cost);
        $this->assertSame('done', $picking->fresh()->state);

        // done documents stay as they are
        $this->actingAs($user)->post(route('admin.pickings.validate', $picking))->assertSessionHasErrors('state');
        $this->actingAs($user)->put(route('admin.pickings.update', $picking), ['to_location_id' => StockLocation::main()->id, 'lines' => []])->assertSessionHasErrors('state');
    }

    public function test_a_transfer_moves_stock_between_locations_and_registers_sell_from_their_own(): void
    {
        $user = User::factory()->role('manager')->create();
        $product = $this->product(1000);
        $main = StockLocation::main();
        $this->actingAs($user)->post(route('admin.inventory.locations.store'), ['name' => 'Branch shelf', 'warehouse_name' => 'Branch'])->assertRedirect();
        $branch = StockLocation::where('name', 'Branch shelf')->sole();
        app(StockLedger::class)->move($product->id, StockLocation::ofType('supplier'), $main, '20');

        $this->actingAs($user)->post(route('admin.pickings.store'), [
            'type' => 'transfer', 'from_location_id' => $main->id, 'to_location_id' => $branch->id, 'validate' => true,
            'lines' => [['product_id' => $product->id, 'quantity' => '5']],
        ])->assertRedirect();
        $this->assertSame('15.000', app(StockLedger::class)->onHand($product->id, $main));
        $this->assertSame('5.000', app(StockLedger::class)->onHand($product->id, $branch));

        // The register now sells from the branch shelf.
        $cashier = User::factory()->role('cashier')->create();
        $session = $this->openSession($cashier);
        $this->actingAs($user)->put(route('admin.inventory.registers'), ['registers' => [$session->pos_config_id => $branch->id]])->assertRedirect();
        $this->actingAs($cashier)->postJson(route('pos.orders.sync'), ['orders' => [$this->orderPayload($session, [$this->line($product, '2')])]])->assertOk();
        $this->assertSame('3.000', app(StockLedger::class)->onHand($product->id, $branch));
        $this->assertSame('15.000', app(StockLedger::class)->onHand($product->id, $main));
    }

    public function test_a_count_adjusts_only_what_was_counted(): void
    {
        $user = $this->keeper();
        $a = $this->product(1000, ['cost' => 500]);
        $b = $this->product(1000, ['cost' => 500]);
        $main = StockLocation::main();
        app(StockLedger::class)->move($a->id, StockLocation::ofType('supplier'), $main, '10');
        app(StockLedger::class)->move($b->id, StockLocation::ofType('supplier'), $main, '4');

        $this->actingAs($user)->post(route('admin.counts.store'), ['location_id' => $main->id])->assertRedirect();
        $count = StockCount::with('lines')->sole();
        $lineA = $count->lines->firstWhere('product_id', $a->id);
        $lineB = $count->lines->firstWhere('product_id', $b->id);
        $this->assertEquals(10, (float) $lineA->expected);

        // A sale happens while counting.
        app(StockLedger::class)->move($a->id, $main, StockLocation::ofType('customer'), '1');

        $this->actingAs($user)->put(route('admin.counts.update', $count), ['validate' => true, 'lines' => [
            ['id' => $lineA->id, 'counted' => '8'],   // 2 missing
            ['id' => $lineB->id, 'counted' => null],  // not counted
        ]])->assertRedirect();

        $this->assertSame('7.000', app(StockLedger::class)->onHand($a->id)); // 10 − 1 sold − 2 missing
        $this->assertSame('4.000', app(StockLedger::class)->onHand($b->id));
        $this->assertSame('done', $count->fresh()->state);
    }

    public function test_reorder_levels_and_low_stock(): void
    {
        $user = $this->keeper();
        $product = $this->product(1000);
        $main = StockLocation::main();
        app(StockLedger::class)->move($product->id, StockLocation::ofType('supplier'), $main, '3');

        $this->actingAs($user)->post(route('admin.stock.reorder', $product->id), ['location_id' => $main->id, 'min_quantity' => '5', 'max_quantity' => '20'])->assertRedirect();
        $low = app(LowStock::class)->forLocation($main->id);
        $this->assertSame('17.000', $low[0]['to_order']);

        $this->actingAs($user)->get(route('admin.stock.index', ['low' => 1]))->assertOk();
        $this->actingAs($user)->get(route('dashboard'))->assertOk();
        $this->assertSame(1, DB::table('stock_reorder_rules')->count());
    }

    public function test_quick_receive_uses_a_receipt_document(): void
    {
        $user = $this->keeper();
        $product = $this->product(1000, ['cost' => 0]);
        $this->actingAs($user)->post(route('admin.stock.receive', $product->id), ['quantity' => '6', 'unit_cost' => '400'])->assertRedirect();
        $this->assertSame('6.000', app(StockLedger::class)->onHand($product->id));
        $this->assertSame(400, $product->fresh()->cost);
        $this->assertSame('done', Picking::sole()->state);
    }
}
