<?php

namespace Modules\StoreMap\Tests\Feature;

use App\Core\Hooks\Hooks;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Modules\Inventory\Contracts\StockOperations;
use Modules\StoreMap\Models\Area;
use Modules\StoreMap\Models\Slot;
use Tests\Support\PosFixtures;
use Tests\TestCase;

class StoreMapTest extends TestCase
{
    use PosFixtures, RefreshDatabase;

    private function shelf(array $extra = []): array
    {
        return $extra + ['code' => 'A1', 'kind' => 'shelf', 'x' => 2, 'y' => 2, 'w' => 6, 'h' => 2, 'rotation' => 0, 'levels' => 4, 'slots' => []];
    }

    public function test_a_manager_draws_an_area_and_puts_products_on_a_shelf(): void
    {
        $manager = User::factory()->role('manager')->create();
        $pepsi = $this->product(750, ['name' => 'Pepsi', 'type' => 'stockable']);
        $water = $this->product(250, ['name' => 'Water', 'type' => 'stockable']);

        $this->actingAs($manager)->post(route('admin.storemap.areas.store'), ['name' => 'Sales floor', 'cols' => 30, 'rows' => 20])->assertSessionHasNoErrors();
        $area = Area::firstOrFail();

        $this->actingAs($manager)->put(route('admin.storemap.areas.layout', $area), ['fixtures' => [
            $this->shelf(['slots' => [
                ['product_id' => $pepsi->id, 'level' => 2, 'position' => 1, 'min_quantity' => 6],
                ['product_id' => $pepsi->id, 'level' => 2, 'position' => 2],
                ['product_id' => $water->id, 'level' => 1, 'position' => 12],
            ]]),
            ['code' => 'C1', 'kind' => 'checkout', 'x' => 0, 'y' => 18, 'w' => 3, 'h' => 2, 'rotation' => 0, 'levels' => 1],
        ]])->assertSessionHasNoErrors();

        $this->assertSame(3, Slot::count());
        $this->actingAs($manager)->get(route('admin.storemap.editor'))->assertOk()
            ->assertInertia(fn ($page) => $page->component('StoreMap::Editor', false)
                ->has('map.areas.0.fixtures', 2)
                ->where('map.areas.0.fixtures.0.bay_count', 12)
                ->where("map.products.{$pepsi->id}.name", 'Pepsi'));

        // Saved again without the checkout: it is removed, and the shelf keeps its id.
        $shelf = $area->fixtures()->where('code', 'A1')->first();
        $this->actingAs($manager)->put(route('admin.storemap.areas.layout', $area), ['fixtures' => [$this->shelf(['id' => $shelf->id, 'x' => 4, 'slots' => [['product_id' => $water->id, 'level' => 1, 'position' => 1]]])]])
            ->assertSessionHasNoErrors();
        $this->assertSame(1, $area->fixtures()->count());
        $this->assertSame(4, $shelf->fresh()->x);
        $this->assertSame(1, Slot::count());
    }

    public function test_places_off_the_fixture_or_taken_twice_are_refused(): void
    {
        $manager = User::factory()->role('manager')->create();
        $area = Area::create(['name' => 'Floor', 'cols' => 20, 'rows' => 10]);
        $p = $this->product(100, ['type' => 'stockable']);
        $put = fn (array $fixture) => $this->actingAs($manager)->put(route('admin.storemap.areas.layout', $area), ['fixtures' => [$fixture]]);

        $put($this->shelf(['x' => 18]))->assertSessionHasErrors('fixtures.0.x'); // past the edge
        $put($this->shelf(['slots' => [['product_id' => $p->id, 'level' => 5, 'position' => 1]]]))->assertSessionHasErrors('fixtures.0.slots.0.level');
        $put($this->shelf(['slots' => [['product_id' => $p->id, 'level' => 1, 'position' => 13]]]))->assertSessionHasErrors('fixtures.0.slots.0.level');
        $put($this->shelf(['slots' => [['product_id' => $p->id, 'level' => 1, 'position' => 1], ['product_id' => $p->id, 'level' => 1, 'position' => 1]]]))->assertSessionHasErrors('fixtures.0.slots.1.position');
        $put($this->shelf(['kind' => 'rocket']))->assertSessionHasErrors('fixtures.0.kind');
        $put($this->shelf(['rotation' => 45]))->assertSessionHasErrors('fixtures.0.rotation');
        $put($this->shelf(['slots' => [['product_id' => 999999, 'level' => 1, 'position' => 1]]]))->assertSessionHasErrors('fixtures.0.slots.0.product_id');
        $this->assertSame(0, $area->fixtures()->count());
    }

    public function test_staff_find_a_product_and_see_shelves_that_need_filling(): void
    {
        $pepsi = $this->product(750, ['name' => 'Pepsi 330', 'type' => 'stockable', 'sku' => 'PEP330']);
        $water = $this->product(250, ['name' => 'Water', 'type' => 'stockable']);
        DB::table('product_barcodes')->insert(['product_id' => $pepsi->id, 'barcode' => '6281100000017', 'quantity' => 1, 'created_at' => now(), 'updated_at' => now()]);
        $shelf = (int) DB::table('stock_locations')->where('type', 'internal')->value('id');
        app(StockOperations::class)->receive([['product_id' => $pepsi->id, 'quantity' => '4', 'unit_cost' => 500]], $shelf, null, 'test', User::factory()->create()->id);

        $area = Area::create(['name' => 'Floor', 'cols' => 20, 'rows' => 10]);
        $fixture = $area->fixtures()->create(['code' => 'A1', 'kind' => 'shelf', 'x' => 0, 'y' => 0, 'w' => 6, 'h' => 2, 'levels' => 3]);
        $fixture->slots()->create(['product_id' => $pepsi->id, 'level' => 2, 'position' => 3, 'min_quantity' => 6]); // 4 left, refill under 6
        $fixture->slots()->create(['product_id' => $water->id, 'level' => 1, 'position' => 1]); // none left

        $cashier = User::factory()->role('cashier')->create();
        $this->actingAs($cashier)->get(route('storemap.show', ['product' => $pepsi->id]))->assertOk()
            ->assertInertia(fn ($page) => $page->component('StoreMap::Viewer', false)->where('focus', $pepsi->id)->where('canManage', false));

        $map = $this->actingAs($cashier)->getJson(route('storemap.data'))->assertOk()->json();
        $this->assertEquals(4, $map['products'][$pepsi->id]['on_hand']);
        $this->assertTrue($map['areas'][0]['fixtures'][0]['slots'][0]['low']);
        $this->assertTrue($map['areas'][0]['fixtures'][0]['slots'][1]['low']);

        $this->actingAs($cashier)->getJson(route('storemap.find', ['q' => '6281100000017']))->assertJsonPath('products.0.id', $pepsi->id);
        $this->actingAs($cashier)->getJson(route('storemap.find', ['q' => 'wat']))->assertJsonPath('products.0.name', 'Water');

        // Cashiers look but do not draw.
        $this->actingAs($cashier)->get(route('admin.storemap.editor'))->assertForbidden();
    }

    public function test_the_cashier_screen_and_the_warehouse_app_get_the_map_once_there_is_one(): void
    {
        $cashier = User::factory()->role('cashier')->create();
        $hooks = app(Hooks::class);
        $this->actingAs($cashier);
        $props = ['config' => ['id' => $this->register()->id]];

        $this->assertArrayNotHasKey('storemap', $hooks->filter('pos.bootstrap', $props, $cashier));
        Area::create(['name' => 'Floor']);
        $this->assertSame(route('storemap.find'), $hooks->filter('pos.bootstrap', $props, $cashier)['storemap']['find']);

        $modes = $hooks->filter('stock_app.modes', [], $cashier);
        $this->assertSame('storemap', collect($modes)->last()['key']);
        $this->assertSame('product', collect($modes)->last()['product_param']);
    }

    public function test_deleting_an_area_removes_its_fixtures_and_places(): void
    {
        $manager = User::factory()->role('manager')->create();
        $area = Area::create(['name' => 'Back store']);
        $area->fixtures()->create(['code' => 'P1', 'kind' => 'pallet', 'x' => 0, 'y' => 0, 'w' => 2, 'h' => 2, 'levels' => 2])
            ->slots()->create(['product_id' => $this->product()->id, 'level' => 1, 'position' => 1]);

        $this->actingAs($manager)->delete(route('admin.storemap.areas.destroy', $area))->assertRedirect();
        $this->assertSame(0, Slot::count());
    }
}
