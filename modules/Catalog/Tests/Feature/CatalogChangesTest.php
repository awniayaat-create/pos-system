<?php

namespace Modules\Catalog\Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Modules\Catalog\Contracts\ProductCatalog;
use Modules\Catalog\Models\Product;
use Modules\Catalog\Models\Tax;
use Modules\Catalog\Services\ProductWriter;
use Tests\Support\PosFixtures;
use Tests\TestCase;

class CatalogChangesTest extends TestCase
{
    use PosFixtures, RefreshDatabase;

    public function test_a_device_gets_only_what_changed_since_its_version(): void
    {
        Carbon::setTestNow('2026-12-01 10:00:00');
        $kept = $this->product(1000);
        $renamed = $this->product(2000);
        $hidden = $this->product(3000);
        $deleted = $this->product(4000);
        $catalog = app(ProductCatalog::class);
        $version = $catalog->version();
        $this->assertSame(Carbon::now()->getTimestamp(), $version);

        Carbon::setTestNow('2026-12-01 11:00:00');
        $renamed->update(['name' => 'Renamed']);
        $hidden->update(['pos_visible' => false]);
        $deleted->delete();

        $changes = $catalog->changesSince($version + 1);
        $this->assertFalse($changes['full']);
        $this->assertSame([$renamed->id], array_column($changes['products'], 'id'));
        $this->assertEqualsCanonicalizing([$hidden->id, $deleted->id], $changes['removed']);
        $this->assertNull($changes['taxes']);
        $this->assertGreaterThan($version, $changes['version']);
        $this->assertNotContains($kept->id, array_column($changes['products'], 'id'));
    }

    public function test_a_barcode_change_reaches_the_devices(): void
    {
        Carbon::setTestNow('2026-12-01 10:00:00');
        $product = $this->product(1000);
        $version = app(ProductCatalog::class)->version();

        Carbon::setTestNow('2026-12-01 10:05:00');
        app(ProductWriter::class)->save($product, [], [], [['barcode' => '6260000000017']]);

        $changes = app(ProductCatalog::class)->changesSince($version + 1);
        $this->assertSame([$product->id], array_column($changes['products'], 'id'));
    }

    public function test_a_tax_change_sends_the_whole_catalog(): void
    {
        Carbon::setTestNow('2026-12-01 10:00:00');
        $this->product(1000);
        $tax = Tax::create(['name' => 'VAT', 'type' => 'percent', 'amount' => 10, 'price_include' => false]);
        $version = app(ProductCatalog::class)->version();

        Carbon::setTestNow('2026-12-01 12:00:00');
        $tax->update(['amount' => 15]);

        $this->actingAs(User::factory()->role('cashier')->create())
            ->getJson(route('pos.catalog', ['since' => $version + 1]))
            ->assertOk()
            ->assertJsonPath('full', true)
            ->assertJsonCount(1, 'products')
            ->assertJsonPath('taxes.0.name', 'VAT');
    }

    public function test_nothing_new_returns_an_empty_answer(): void
    {
        $this->product(1000);
        $version = app(ProductCatalog::class)->version();

        $this->actingAs(User::factory()->role('cashier')->create())
            ->getJson(route('pos.catalog', ['since' => $version + 1]))
            ->assertOk()
            ->assertJsonPath('products', [])
            ->assertJsonPath('removed', []);
        $this->assertSame(1, Product::count());
    }
}
