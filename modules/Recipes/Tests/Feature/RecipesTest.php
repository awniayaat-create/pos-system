<?php

namespace Modules\Recipes\Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Modules\Catalog\Models\Product;
use Modules\Inventory\Events\StockCostsChanged;
use Tests\Support\PosFixtures;
use Tests\TestCase;

class RecipesTest extends TestCase
{
    use PosFixtures, RefreshDatabase;

    private function onHand(Product $p): float
    {
        return (float) DB::table('stock_quants')->where('product_id', $p->id)->sum('quantity');
    }

    private function stock(Product $p, string $qty): void
    {
        $shelf = DB::table('stock_locations')->where('type', 'internal')->value('id');
        DB::table('stock_quants')->insert(['product_id' => $p->id, 'location_id' => $shelf, 'quantity' => $qty, 'created_at' => now(), 'updated_at' => now()]);
    }

    public function test_selling_a_burger_takes_its_ingredients_and_its_cost_follows_them(): void
    {
        $manager = User::factory()->role('manager')->create();
        $bun = $this->product(0, ['type' => 'stockable', 'cost' => 250, 'name' => 'Bun']);
        $meat = $this->product(0, ['type' => 'stockable', 'uom' => 'kg', 'cost' => 16000, 'name' => 'Minced meat']);
        // A house sauce made on the spot: no stock of its own, opened up into mayo.
        $mayo = $this->product(0, ['type' => 'stockable', 'uom' => 'kg', 'cost' => 6000, 'name' => 'Mayo']);
        $sauce = $this->product(0, ['type' => 'consumable', 'uom' => 'kg', 'name' => 'House sauce']);
        $burger = $this->product(6000, ['type' => 'consumable', 'name' => 'Burger']);
        foreach ([[$bun, '100'], [$meat, '10'], [$mayo, '5']] as [$p, $q]) {
            $this->stock($p, $q);
        }

        $this->actingAs($manager)->put(route('admin.recipes.store', $sauce->id), ['yield' => 1, 'lines' => [['component_id' => $mayo->id, 'quantity' => '1']]])->assertSessionHasNoErrors();
        $this->put(route('admin.recipes.store', $burger->id), ['yield' => 1, 'lines' => [
            ['component_id' => $bun->id, 'quantity' => '1'],
            ['component_id' => $meat->id, 'quantity' => '0.150', 'waste_percent' => '10'], // 165 g bought for 150 g served
            ['component_id' => $sauce->id, 'quantity' => '0.020'],
        ]])->assertSessionHasNoErrors();

        // 250 + 0.165 × 16000 + 0.02 × 6000 = 250 + 2640 + 120
        $this->assertSame(3010, $burger->fresh()->cost);
        $this->put(route('admin.recipes.store', $mayo->id), ['yield' => 1, 'lines' => [['component_id' => $burger->id, 'quantity' => '1']]])
            ->assertSessionHasErrors('lines'); // a loop

        $cashier = User::factory()->role('cashier')->create();
        $session = $this->openSession($cashier);
        $this->actingAs($cashier)->postJson(route('pos.orders.sync'), ['orders' => [
            $this->orderPayload($session, [$this->line($burger, '2')]),
        ]])->assertOk();

        $this->assertSame(98.0, $this->onHand($bun));
        $this->assertSame(9.67, $this->onHand($meat));
        $this->assertSame(4.96, $this->onHand($mayo));
        $this->assertSame(3010, (int) DB::table('pos_order_lines')->where('product_id', $burger->id)->value('unit_cost'));

        // Meat gets dearer at the next receipt: the burger follows.
        $meat->update(['cost' => 20000]);
        event(new StockCostsChanged([$meat->id]));
        $this->assertSame(3670, $burger->fresh()->cost);

        $this->actingAs($manager)->get(route('admin.recipes.index'))->assertOk()
            ->assertInertia(fn ($p) => $p->component('Recipes::Index', false)->where('rows.0.name', 'Burger')->where('rows.0.food_cost', 61.2)->where('rows.0.over', true));
    }

    public function test_the_central_kitchen_makes_dough_at_cost_and_records_waste(): void
    {
        $manager = User::factory()->role('manager')->create();
        $flour = $this->product(0, ['type' => 'stockable', 'uom' => 'kg', 'cost' => 1200, 'name' => 'Flour']);
        $yeast = $this->product(0, ['type' => 'stockable', 'uom' => 'kg', 'cost' => 8000, 'name' => 'Yeast']);
        $dough = $this->product(0, ['type' => 'stockable', 'uom' => 'kg', 'cost' => 0, 'name' => 'Pizza dough']);
        $this->stock($flour, '50');
        $this->stock($yeast, '2');

        // 10 kg of flour and 0.2 kg of yeast make 10 kg of dough.
        $this->actingAs($manager)->put(route('admin.recipes.store', $dough->id), ['yield' => 10, 'lines' => [
            ['component_id' => $flour->id, 'quantity' => '10'], ['component_id' => $yeast->id, 'quantity' => '0.2'],
        ]])->assertSessionHasNoErrors();

        $this->post(route('admin.production.store'), ['product_id' => $dough->id, 'quantity' => '20'])->assertSessionHasNoErrors();
        $this->assertSame(30.0, $this->onHand($flour));
        $this->assertSame(1.6, $this->onHand($yeast));
        $this->assertSame(20.0, $this->onHand($dough));
        $this->assertSame(1360, $dough->fresh()->cost); // (12000 + 1600) / 10 per kg
        $this->assertDatabaseHas('kitchen_batches', ['kind' => 'production', 'cost' => 27200]);

        $this->post(route('admin.production.waste'), ['product_id' => $dough->id, 'quantity' => '1.5', 'reason' => 'Left out overnight'])->assertSessionHasNoErrors();
        $this->assertSame(18.5, $this->onHand($dough));
        $this->assertDatabaseHas('kitchen_batches', ['kind' => 'waste', 'cost' => 2040]);
        $this->assertDatabaseHas('stock_moves', ['product_id' => $dough->id, 'reason' => 'Left out overnight']);

        $this->get(route('admin.production.index'))->assertOk()
            ->assertInertia(fn ($p) => $p->component('Recipes::Production', false)->where('waste30', 2040)->where('made30', 27200)->where('producible.0.name', 'Pizza dough'));
    }
}
