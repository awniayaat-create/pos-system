<?php

namespace Modules\Inventory\Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Modules\Inventory\Models\StockLocation;
use Tests\Support\PosFixtures;
use Tests\TestCase;

class LotsTest extends TestCase
{
    use PosFixtures, RefreshDatabase;

    private function lots(int $productId): array
    {
        return DB::table('stock_lots')->where('product_id', $productId)->orderBy('location_id')->orderBy('expires_on')
            ->get()->map(fn ($l) => [$l->location_id, $l->code, substr($l->expires_on, 0, 10), (float) $l->quantity])->all();
    }

    public function test_sales_take_the_lot_that_expires_first_and_transfers_carry_lots(): void
    {
        $user = User::factory()->role('manager')->create();
        $yoghurt = $this->product(1500, ['type' => 'stockable', 'cost' => 1000, 'name' => 'Yoghurt']);
        $main = StockLocation::main();
        $soon = now(config('pos.timezone'))->addDays(3)->toDateString();
        $later = now(config('pos.timezone'))->addDays(60)->toDateString();

        $this->actingAs($user)->post(route('admin.pickings.store'), ['type' => 'receipt', 'to_location_id' => $main->id, 'validate' => true, 'lines' => [
            ['product_id' => $yoghurt->id, 'quantity' => '10', 'unit_cost' => '1000', 'lot_code' => 'B', 'expires_on' => $later],
        ]])->assertSessionHasNoErrors();
        $this->post(route('admin.pickings.store'), ['type' => 'receipt', 'to_location_id' => $main->id, 'validate' => true, 'lines' => [
            ['product_id' => $yoghurt->id, 'quantity' => '4', 'unit_cost' => '1000', 'lot_code' => 'A', 'expires_on' => $soon],
        ]])->assertSessionHasNoErrors();

        // 6 sold: the 4 that expire first, then 2 of the later lot.
        $cashier = User::factory()->role('cashier')->create();
        $session = $this->openSession($cashier);
        $this->actingAs($cashier)->postJson(route('pos.orders.sync'), ['orders' => [$this->orderPayload($session, [$this->line($yoghurt, '6')])]])->assertOk();
        $this->assertSame([[$main->id, 'A', $soon, 0.0], [$main->id, 'B', $later, 8.0]], $this->lots($yoghurt->id));

        $this->actingAs($user)->post(route('admin.inventory.locations.store'), ['name' => 'Branch shelf', 'warehouse_name' => 'Branch'])->assertRedirect();
        $branch = StockLocation::where('name', 'Branch shelf')->sole();
        $this->post(route('admin.pickings.store'), ['type' => 'transfer', 'from_location_id' => $main->id, 'to_location_id' => $branch->id, 'validate' => true,
            'lines' => [['product_id' => $yoghurt->id, 'quantity' => '3']]])->assertSessionHasNoErrors();
        $this->assertSame([[$main->id, 'A', $soon, 0.0], [$main->id, 'B', $later, 5.0], [$branch->id, 'B', $later, 3.0]], $this->lots($yoghurt->id));

        $this->get(route('admin.stock.expiry', ['days' => 90]))->assertOk()->assertInertia(fn ($p) => $p->component('Inventory::Expiry', false)->has('lots', 2));
        $lot = DB::table('stock_lots')->where('location_id', $branch->id)->value('id');
        $this->post(route('admin.stock.lots.scrap', $lot))->assertSessionHasNoErrors();
        $this->assertSame(0.0, (float) DB::table('stock_lots')->where('id', $lot)->value('quantity'));
        $this->assertSame(0.0, (float) DB::table('stock_quants')->where('location_id', $branch->id)->value('quantity'));
    }
}
