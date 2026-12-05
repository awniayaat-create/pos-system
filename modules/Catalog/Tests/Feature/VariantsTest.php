<?php

namespace Modules\Catalog\Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Catalog\Contracts\ProductCatalog;
use Modules\Catalog\Models\Product;
use Tests\Support\PosFixtures;
use Tests\TestCase;

class VariantsTest extends TestCase
{
    use PosFixtures, RefreshDatabase;

    public function test_variants_are_products_under_their_parent_with_their_own_barcode_and_price(): void
    {
        $manager = User::factory()->role('manager')->create();
        $shirt = $this->product(15000, ['name' => 'Shirt', 'type' => 'stockable', 'cost' => 7000]);

        $this->actingAs($manager)->post(route('admin.products.variants.store', $shirt), ['variant' => 'Red / M', 'sku' => 'SH-RM', 'barcode' => '6260001'])->assertSessionHasNoErrors();
        $this->post(route('admin.products.variants.store', $shirt), ['variant' => 'Red / XL', 'price' => '17000'])->assertSessionHasNoErrors();
        $this->post(route('admin.products.variants.store', $shirt), ['variant' => 'Red / M'])->assertSessionHasErrors('variant');
        $this->post(route('admin.products.variants.store', $shirt), ['variant' => 'Blue', 'barcode' => '6260001'])->assertSessionHasErrors('barcode');

        $variants = Product::where('parent_id', $shirt->id)->orderBy('id')->get();
        $this->assertSame(['Shirt - Red / M', 'Shirt - Red / XL'], $variants->pluck('name')->all());
        $this->assertSame([15000, 17000], $variants->pluck('price')->all());
        $this->assertSame(7000, $variants[0]->cost);
        $this->post(route('admin.products.variants.store', $variants[0]), ['variant' => 'Deeper'])->assertStatus(422);

        $catalog = app(ProductCatalog::class);
        $this->assertSame($variants[0]->id, $catalog->lookupBarcode('6260001')['product']->id);
        $pos = collect($catalog->posCatalog()['products'])->keyBy('id');
        $this->assertSame($shirt->id, $pos[$variants[1]->id]['parent_id']);
        $this->assertSame('Red / XL', $pos[$variants[1]->id]['variant']);

        $this->get(route('admin.products.edit', $shirt))->assertOk()->assertInertia(fn ($p) => $p->has('product.variants', 2));
    }
}
