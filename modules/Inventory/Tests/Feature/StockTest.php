<?php

namespace Modules\Inventory\Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Inventory\Models\StockLocation;
use Modules\Inventory\Models\StockMove;
use Modules\Inventory\Models\StockQuant;
use Modules\Inventory\Services\StockLedger;
use Modules\Orders\Models\Order;
use Tests\Support\PosFixtures;
use Tests\TestCase;

class StockTest extends TestCase
{
    use PosFixtures, RefreshDatabase;

    private function onHand(int $productId): string
    {
        return app(StockLedger::class)->onHand($productId);
    }

    public function test_sales_take_stock_and_refunds_bring_it_back(): void
    {
        $manager = User::factory()->role('manager')->create();
        $session = $this->openSession($manager);
        $soap = $this->product(1250);
        $service = $this->product(5000, ['type' => 'service']);

        $this->actingAs($manager)->post(route('admin.stock.receive', $soap->id), ['quantity' => '10']);
        $this->assertSame('10.000', $this->onHand($soap->id));

        $this->actingAs($manager)->postJson(route('pos.orders.sync'), ['orders' => [
            $this->orderPayload($session, [$this->line($soap, '3'), $this->line($service)]),
        ]])->assertJsonPath('results.0.status', 'accepted');
        $this->assertSame('7.000', $this->onHand($soap->id));
        $this->assertSame(0, StockMove::where('product_id', $service->id)->count(), 'services have no stock');

        $sale = Order::with('lines')->first();
        $this->actingAs($manager)->postJson(route('pos.orders.sync'), ['orders' => [
            $this->orderPayload($session, [$this->line($soap, '-1', ['refunded_line_id' => $sale->lines->firstWhere('product_id', $soap->id)->id])],
                [['method_id' => $this->cashId(), 'amount' => -1250]], ['refunded_order_id' => $sale->id]),
        ]])->assertJsonPath('results.0.status', 'accepted');
        $this->assertSame('8.000', $this->onHand($soap->id));
    }

    public function test_selling_without_stock_goes_negative_and_shows(): void
    {
        $cashier = User::factory()->create();
        $session = $this->openSession($cashier);
        $product = $this->product(1000);

        $this->actingAs($cashier)->postJson(route('pos.orders.sync'), ['orders' => [$this->orderPayload($session, [$this->line($product, '2')])]]);

        $this->assertSame('-2.000', $this->onHand($product->id));
    }

    public function test_counting_moves_the_difference_to_adjustment(): void
    {
        $keeper = User::factory()->role('stock_keeper')->create();
        $product = $this->product(1000);

        $this->actingAs($keeper)->post(route('admin.stock.adjust', $product->id), ['counted' => '12.5', 'reason' => 'Opening count'])->assertSessionHasNoErrors();
        $this->actingAs($keeper)->post(route('admin.stock.adjust', $product->id), ['counted' => '10', 'reason' => 'Broken'])->assertSessionHasNoErrors();

        $this->assertSame('10.000', $this->onHand($product->id));
        $adjustment = StockLocation::ofType('adjustment');
        $this->assertSame(1, StockMove::where('to_location_id', $adjustment->id)->count());
        $this->assertDatabaseHas('activity_logs', ['action' => 'stock.adjusted']);
        $this->actingAs($keeper)->get(route('admin.stock.index'))->assertOk();
        $this->actingAs($keeper)->get(route('admin.stock.moves', ['product' => $product->id]))->assertOk();
    }

    public function test_quantities_on_hand_always_equal_the_ledger(): void
    {
        $manager = User::factory()->role('manager')->create();
        $session = $this->openSession($manager);
        $a = $this->product(500);
        $b = $this->product(700);
        $this->actingAs($manager)->post(route('admin.stock.receive', $a->id), ['quantity' => '20']);
        $this->actingAs($manager)->post(route('admin.stock.receive', $b->id), ['quantity' => '5.5']);
        $this->actingAs($manager)->postJson(route('pos.orders.sync'), ['orders' => [
            $this->orderPayload($session, [$this->line($a, '3'), $this->line($b, '1.25')]),
            $this->orderPayload($session, [$this->line($a, '7')]),
        ]]);
        $this->actingAs($manager)->post(route('admin.stock.adjust', $b->id), ['counted' => '4']);

        foreach (StockQuant::all() as $quant) {
            $in = (float) StockMove::where('product_id', $quant->product_id)->where('to_location_id', $quant->location_id)->sum('quantity');
            $out = (float) StockMove::where('product_id', $quant->product_id)->where('from_location_id', $quant->location_id)->sum('quantity');
            $this->assertEqualsWithDelta($in - $out, (float) $quant->quantity, 0.0001);
        }
    }
}
