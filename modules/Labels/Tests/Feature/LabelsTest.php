<?php

namespace Modules\Labels\Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia;
use Modules\Catalog\Models\Product;
use Modules\Labels\Models\LabelTemplate;
use Modules\Labels\Support\Ean;
use Tests\TestCase;

class LabelsTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_print_page_starts_with_ready_templates_and_the_products_asked_for(): void
    {
        $pepsi = Product::factory()->create(['name' => 'بيبسي', 'price' => 750]);
        $pepsi->barcodes()->create(['barcode' => '5901234123457', 'quantity' => 1]);
        $pepsi->barcodes()->create(['barcode' => '5901234123464', 'quantity' => 24]); // carton
        $meat = Product::factory()->create(['name' => 'لحم', 'uom' => 'kg', 'weighable' => true, 'price' => 18000]);
        $meat->barcodes()->create(['barcode' => '2100042', 'quantity' => 1]);
        $service = Product::factory()->service()->create();

        $this->actingAs(User::factory()->role('stock_keeper')->create())
            ->get(route('admin.labels.index', ['products' => "{$pepsi->id}:3,{$meat->id},{$service->id}:2"]))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page->component('Labels::Index', false)
                ->has('templates', 8)
                ->where('templates.0.is_default', true)
                ->where('templates.0.design.layout', 'standard')
                ->has('initial', 2) // services get no label
                ->where('initial.0.quantity', 3)
                ->where('initial.0.product.barcode', '5901234123457')
                ->where('initial.1.product.scale_code', '2100042')
                ->where('initial.1.product.barcode', null));
    }

    public function test_a_received_purchase_order_brings_its_quantities(): void
    {
        [$a, $b] = Product::factory()->count(2)->create();
        $order = DB::table('purchase_orders')->insertGetId(['number' => 'PO-1', 'supplier_id' => 1, 'state' => 'received', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('purchase_order_lines')->insert([
            ['purchase_order_id' => $order, 'product_id' => $a->id, 'quantity' => 12, 'received_quantity' => 10, 'unit_cost' => 0],
            ['purchase_order_id' => $order, 'product_id' => $b->id, 'quantity' => 2.5, 'received_quantity' => 0, 'unit_cost' => 0],
        ]);

        $this->actingAs(User::factory()->role('manager')->create())
            ->get(route('admin.labels.index', ['source' => 'purchase', 'id' => $order]))
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('initial.0.quantity', 10)
                ->where('initial.1.quantity', 3));

        $this->actingAs(User::factory()->role('manager')->create())->get(route('admin.purchases.show', $order))
            ->assertInertia(fn (AssertableInertia $page) => $page->where('labelsUrl', route('admin.labels.index', ['source' => 'purchase', 'id' => $order])));
    }

    public function test_products_by_search_category_and_price_change(): void
    {
        $this->travelTo(now()->subDays(10));
        $old = Product::factory()->create(['name' => 'Old price']);
        $same = Product::factory()->create(['name' => 'Unchanged']);
        $this->travelBack();
        $old->update(['price' => $old->price + 250]);
        $same->update(['name' => 'Unchanged (renamed)']); // a new name is not a new price

        $user = User::factory()->role('cashier')->create();
        $this->actingAs($user)->getJson(route('admin.labels.products', ['changed_since' => now()->subDay()->toDateString()]))
            ->assertOk()->assertJsonCount(1, 'products')->assertJsonPath('products.0.id', $old->id);
        $this->actingAs($user)->getJson(route('admin.labels.products', ['search' => 'Unchanged']))
            ->assertJsonPath('products.0.id', $same->id);
    }

    public function test_products_without_a_barcode_get_a_valid_in_store_ean13(): void
    {
        $bare = Product::factory()->create();
        $has = Product::factory()->create();
        $has->barcodes()->create(['barcode' => '6291041500213', 'quantity' => 1]);

        $res = $this->actingAs(User::factory()->role('manager')->create())
            ->postJson(route('admin.labels.barcodes'), ['ids' => [$bare->id, $has->id]])
            ->assertOk();
        $code = $res->json('barcodes.'.$bare->id);
        $this->assertSame(13, strlen($code));
        $this->assertStringStartsWith('299', $code);
        $this->assertSame(Ean::checkDigit(substr($code, 0, 12)), (int) $code[12]);
        $this->assertNull($res->json('barcodes.'.$has->id));
        $this->assertSame([$code], $bare->fresh()->barcodes->pluck('barcode')->all());

        // A cashier may print but not change products
        $this->actingAs(User::factory()->role('cashier')->create())->postJson(route('admin.labels.barcodes'), ['ids' => [$bare->id]])->assertForbidden();
    }

    public function test_managers_design_templates_that_fit_the_paper(): void
    {
        $manager = User::factory()->role('manager')->create();
        $design = ['layout' => 'shelf', 'fields' => ['usd' => true, 'bogus' => true], 'font' => 9, 'symbology' => 'qr'];

        $res = $this->actingAs($manager)->postJson(route('admin.labels.templates.store'), [
            'name' => 'رف 70×30', 'media' => 'roll', 'width_mm' => 70, 'height_mm' => 30, 'gap_mm' => 3, 'printer' => 'labels', 'is_default' => true, 'design' => $design,
        ])->assertCreated();
        $this->assertSame(1.6, $res->json('template.design.font'));
        $this->assertTrue($res->json('template.design.fields.usd'));
        $this->assertArrayNotHasKey('bogus', $res->json('template.design.fields'));
        $this->assertSame('qr', $res->json('template.design.symbology'));
        $this->assertSame(1, LabelTemplate::where('is_default', true)->count());

        // 4 × 60 mm does not fit across A4
        $this->actingAs($manager)->postJson(route('admin.labels.templates.store'), [
            'name' => 'Too wide', 'media' => 'sheet', 'width_mm' => 60, 'height_mm' => 30, 'columns' => 4, 'rows' => 9, 'design' => ['layout' => 'standard'],
        ])->assertUnprocessable()->assertJsonValidationErrors('columns');

        $id = $res->json('template.id');
        $this->actingAs($manager)->putJson(route('admin.labels.templates.update', $id), [
            'name' => 'رف', 'media' => 'roll', 'width_mm' => 70, 'height_mm' => 30, 'printer' => 'bad name!', 'design' => $design,
        ])->assertJsonValidationErrors('printer');
        $this->actingAs($manager)->deleteJson(route('admin.labels.templates.destroy', $id))->assertOk();
        $this->assertSame(1, LabelTemplate::where('is_default', true)->count());

        $this->actingAs(User::factory()->role('cashier')->create())
            ->postJson(route('admin.labels.templates.store'), ['name' => 'x', 'media' => 'roll', 'width_mm' => 40, 'height_mm' => 30, 'design' => ['layout' => 'small']])
            ->assertForbidden();
    }

    public function test_print_runs_are_written_to_the_audit_log(): void
    {
        $user = User::factory()->role('cashier')->create();
        $this->actingAs($user)->postJson(route('admin.labels.printed'), ['template_id' => 1, 'labels' => 40, 'products' => 3])->assertOk();
        $this->assertDatabaseHas('activity_logs', ['action' => 'labels.printed', 'user_id' => $user->id]);
    }
}
