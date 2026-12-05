<?php

namespace Modules\BranchSync\Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as ClientRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Modules\BranchSync\Models\Branch;
use Modules\BranchSync\Models\BranchOrder;
use Modules\BranchSync\Models\OutboxEntry;
use Modules\BranchSync\Services\BranchSyncRunner;
use Modules\BranchSync\Services\BranchTokens;
use Modules\BranchSync\Support\HeadOfficeLink;
use Modules\Catalog\Contracts\CatalogExchange;
use Modules\Catalog\Models\Category;
use Modules\Catalog\Models\Product;
use Modules\Catalog\Models\Tax;
use Tests\Support\PosFixtures;
use Tests\TestCase;

class BranchSyncTest extends TestCase
{
    use PosFixtures, RefreshDatabase;

    /** Head office is this same app: calls to hq.test are answered by the test kernel. */
    private function routeHeadOfficeToThisApp(): void
    {
        Http::fake(function (ClientRequest $request) {
            $path = parse_url($request->url(), PHP_URL_PATH);
            $query = parse_url($request->url(), PHP_URL_QUERY);
            $response = $this->withHeaders(['Authorization' => $request->header('Authorization')[0] ?? ''])
                ->json($request->method(), $path.($query ? '?'.$query : ''), $request->data());

            return Http::response($response->getContent(), $response->getStatusCode(), ['Content-Type' => 'application/json']);
        });
    }

    public function test_head_office_rejects_unknown_tokens_and_takes_each_order_once(): void
    {
        [$branch, $token] = app(BranchTokens::class)->create('bgd2', 'Mansour');
        $this->postJson('/api/v1/hq/hello', [], ['Authorization' => 'Bearer BGD2.wrong'])->assertUnauthorized();
        $this->postJson('/api/v1/hq/hello', [], ['Authorization' => 'Bearer '.$token])->assertOk()->assertJsonPath('branch.code', 'BGD2');

        $order = ['key' => '17', 'number' => 'C01-0017', 'is_refund' => false, 'total' => 12500, 'tax' => 0, 'ordered_at' => now()->toIso8601String(),
            'lines' => [['sku' => 'TEA', 'name' => 'Tea', 'quantity' => '2', 'total' => 12500]], 'payments' => [['name' => 'Cash', 'type' => 'cash', 'amount' => 12500]]];
        foreach ([1, 2] as $_) {
            $this->postJson('/api/v1/hq/orders', ['orders' => [$order]], ['Authorization' => 'Bearer '.$token])
                ->assertOk()->assertJsonPath('results.0.status', 'accepted');
        }
        $this->assertSame(1, BranchOrder::count());
        $this->assertSame(1, DB::table('branch_order_lines')->count());

        $branch->update(['is_active' => false]);
        $this->postJson('/api/v1/hq/hello', [], ['Authorization' => 'Bearer '.$token])->assertUnauthorized();
    }

    public function test_a_branch_sends_its_sales_and_stock_and_takes_the_catalog(): void
    {
        [$branch, $token] = app(BranchTokens::class)->create('B1', 'Karrada');
        HeadOfficeLink::save('https://hq.test', $token, true);
        $this->routeHeadOfficeToThisApp();

        $cashier = User::factory()->role('manager')->create();
        $session = $this->openSession($cashier);
        $product = $this->product(5000, ['sku' => 'KEBAB']);
        $this->actingAs($cashier)->postJson(route('pos.orders.sync'), ['orders' => [
            $this->orderPayload($session, [$this->line($product, '2')]),
        ]])->assertOk()->assertJsonPath('results.0.status', 'accepted');
        $this->assertSame(1, OutboxEntry::whereNull('sent_at')->count());

        $result = app(BranchSyncRunner::class)->run();

        $this->assertTrue($result['ok'], (string) $result['error']);
        $this->assertSame(1, $result['sent']);
        $this->assertSame(0, $result['pending']);
        $this->assertDatabaseHas('branch_orders', ['branch_id' => $branch->id, 'total' => 10000]);
        $this->assertDatabaseHas('branch_order_lines', ['branch_id' => $branch->id, 'sku' => 'KEBAB']);
        $this->assertNotNull($branch->fresh()->last_stock_at);
        $this->assertNotSame(0, HeadOfficeLink::state()['catalog_version']);

        // Nothing new: the next run sends nothing and does not take the catalog again.
        $again = app(BranchSyncRunner::class)->run();
        $this->assertSame(0, $again['sent']);
        $this->assertNull($again['catalog']);
    }

    public function test_a_failed_run_keeps_the_orders_and_says_why(): void
    {
        HeadOfficeLink::save('https://hq.test', 'B1.secret', true);
        Http::fake(['*' => Http::response(['message' => 'down'], 503)]);
        $cashier = User::factory()->role('manager')->create();
        $session = $this->openSession($cashier);
        $this->actingAs($cashier)->postJson(route('pos.orders.sync'), ['orders' => [$this->orderPayload($session, [$this->line($this->product(1000))])]]);

        $result = app(BranchSyncRunner::class)->run();

        $this->assertFalse($result['ok']);
        $this->assertSame(1, $result['pending']);
        $this->assertNotNull(HeadOfficeLink::state()['error']);
    }

    public function test_the_catalog_snapshot_matches_by_sku_and_can_keep_local_prices(): void
    {
        $exchange = app(CatalogExchange::class);
        $local = Product::factory()->create(['sku' => 'TEA', 'name' => 'Tea', 'price' => 1000]);
        $local->barcodes()->create(['barcode' => '111']);
        $other = Product::factory()->create(['sku' => 'OLD', 'name' => 'Old']);
        $other->barcodes()->create(['barcode' => '222']);

        $snapshot = [
            'version' => 99,
            'categories' => [['name' => 'Drinks', 'name_alt' => null, 'color' => null, 'sort' => 1, 'pos_visible' => true, 'parent' => null],
                ['name' => 'Hot', 'name_alt' => null, 'color' => null, 'sort' => 2, 'pos_visible' => true, 'parent' => 'Drinks']],
            'taxes' => [['name' => 'VAT', 'type' => 'percent', 'amount' => '15', 'price_include' => true, 'sequence' => 0, 'is_active' => true]],
            'products' => [
                ['sku' => 'TEA', 'name' => 'Iraqi tea', 'name_alt' => null, 'category' => 'Hot', 'type' => 'consumable', 'uom' => 'unit', 'price' => 1500,
                    'color' => null, 'is_active' => true, 'pos_visible' => true, 'weighable' => false, 'sort' => 0, 'taxes' => ['VAT'], 'barcodes' => [['barcode' => '222', 'quantity' => '1']]],
                ['sku' => 'COFFEE', 'name' => 'Coffee', 'name_alt' => null, 'category' => 'Hot', 'type' => 'consumable', 'uom' => 'unit', 'price' => 3000,
                    'color' => null, 'is_active' => true, 'pos_visible' => true, 'weighable' => false, 'sort' => 0, 'taxes' => [], 'barcodes' => []],
            ],
        ];

        $first = $exchange->import($snapshot, prices: false);
        $this->assertSame(['categories' => 2, 'taxes' => 1, 'created' => 1, 'updated' => 1], $first);
        $tea = $local->fresh(['taxes', 'barcodes', 'category']);
        $this->assertSame('Iraqi tea', $tea->name);
        $this->assertSame(1000, $tea->price);                     // kept the local price
        $this->assertSame('Hot', $tea->category->name);
        $this->assertSame('Drinks', Category::find($tea->category->parent_id)->name);
        $this->assertSame(['VAT'], $tea->taxes->pluck('name')->all());
        $this->assertSame(['222'], $tea->barcodes->pluck('barcode')->all()); // moved from the other product
        $this->assertSame(3000, Product::where('sku', 'COFFEE')->value('price'));

        // The same snapshot again changes nothing; with prices on, the price follows head office.
        $this->assertSame(['categories' => 0, 'taxes' => 0, 'created' => 0, 'updated' => 0], $exchange->import($snapshot, prices: false));
        $exchange->import($snapshot, prices: true);
        $this->assertSame(1500, $tea->fresh()->price);
        $this->assertSame(1, Tax::where('name', 'VAT')->count());

        // Export carries the same keys back.
        $export = $exchange->export();
        $this->assertContains('TEA', array_column($export['products'], 'sku'));
        $this->assertSame('Drinks', collect($export['categories'])->firstWhere('name', 'Hot')['parent']);
    }

    public function test_admin_screens(): void
    {
        $manager = User::factory()->role('manager')->create();
        $this->actingAs($manager)->get(route('admin.branches.index'))->assertOk()
            ->assertInertia(fn ($page) => $page->component('BranchSync::Branches', false));
        $token = $this->actingAs($manager)->postJson(route('admin.branches.store'), ['code' => 'B9', 'name' => 'Adhamiya'])->assertOk()->json('token');
        $this->assertNotNull(app(BranchTokens::class)->resolve($token));
        $this->actingAs($manager)->getJson(route('admin.branches.show', Branch::first()))->assertOk()->assertJsonStructure(['orders', 'top', 'stock']);

        $this->actingAs($manager)->get(route('admin.branch-sync.show'))->assertOk()
            ->assertInertia(fn ($page) => $page->component('BranchSync::Connection', false)->where('link.has_token', false));
        $this->actingAs($manager)->put(route('admin.branch-sync.update'), ['url' => 'https://hq.test', 'token' => $token, 'pull_prices' => false])->assertRedirect();
        $link = HeadOfficeLink::current();
        $this->assertSame($token, $link->token);
        $this->assertFalse($link->pullPrices);

        $cashier = User::factory()->role('cashier')->create();
        $this->actingAs($cashier)->get(route('admin.branches.index'))->assertForbidden();
    }
}
