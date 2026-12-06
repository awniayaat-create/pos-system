<?php

namespace Modules\Restaurant\Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Modules\Catalog\Models\Category;
use Modules\Catalog\Models\Product;
use Modules\Orders\Models\Order;
use Modules\Restaurant\Models\Floor;
use Modules\Restaurant\Models\KitchenTicket;
use Modules\Restaurant\Models\Option;
use Modules\Restaurant\Models\OptionGroup;
use Modules\Restaurant\Models\Station;
use Modules\Restaurant\Models\Table;
use Modules\Restaurant\Models\Ticket;
use Tests\Support\PosFixtures;
use Tests\TestCase;

class RestaurantTicketTest extends TestCase
{
    use PosFixtures, RefreshDatabase;

    private function table(): Table
    {
        $floor = Floor::create(['name' => 'Hall']);

        return Table::create(['floor_id' => $floor->id, 'name' => 'T1', 'seats' => 4]);
    }

    private function line(Product $p, string $qty, array $extra = []): array
    {
        return ['key' => $extra['key'] ?? (string) Str::uuid(), 'product_id' => $p->id, 'name' => $p->name, 'quantity' => $qty, 'unit_price' => $p->price] + $extra;
    }

    private function save(User $user, string $uuid, array $body)
    {
        return $this->actingAs($user)->putJson(route('pos.restaurant.tickets.save', $uuid), $body);
    }

    public function test_sending_splits_new_items_by_station_and_sends_only_what_is_new(): void
    {
        $waiter = User::factory()->role('waiter')->create();
        $config = $this->register();
        $table = $this->table();
        $grillCat = Category::create(['name' => 'Grill']);
        $drinksCat = Category::create(['name' => 'Drinks']);
        $grill = Station::create(['name' => 'Grill', 'category_ids' => [$grillCat->id], 'printer' => 'grill']);
        $bar = Station::create(['name' => 'Bar', 'category_ids' => []]);
        $kebab = $this->product(9000, ['category_id' => $grillCat->id]);
        $tea = $this->product(500, ['category_id' => $drinksCat->id]);

        $uuid = (string) Str::uuid();
        $kebabLine = $this->line($kebab, '2', ['key' => 'k1', 'note' => 'well done']);
        $res = $this->save($waiter, $uuid, ['config_id' => $config->id, 'table_id' => $table->id, 'guests' => 3, 'total' => 18500, 'send' => true, 'lines' => [$kebabLine, $this->line($tea, '1', ['key' => 't1'])]])
            ->assertOk()->json();

        $this->assertCount(2, $res['kitchen']);
        $this->assertSame('grill', collect($res['kitchen'])->firstWhere('station_id', $grill->id)['printer']);
        $this->assertSame($tea->name, collect($res['kitchen'])->firstWhere('station_id', $bar->id)['items'][0]['name']);
        $this->assertSame('2', $res['ticket']['lines'][0]['sent']);
        $this->assertSame(1, $res['ticket']['version']);

        // One more kebab: only that one goes to the grill.
        $kebabLine['quantity'] = '3';
        $res = $this->save($waiter, $uuid, ['config_id' => $config->id, 'version' => 1, 'send' => true, 'total' => 27500, 'lines' => [$kebabLine, $this->line($tea, '1', ['key' => 't1'])]])
            ->assertOk()->json();
        $this->assertCount(1, $res['kitchen']);
        $this->assertEquals(1, $res['kitchen'][0]['items'][0]['quantity']);
        $this->assertSame(3, KitchenTicket::count());

        // The floor shows the table as taken.
        $this->actingAs($waiter)->getJson(route('pos.restaurant.floor', $config->id))
            ->assertJsonPath('tickets.0.table_id', $table->id)->assertJsonPath('tickets.0.total', 27500)->assertJsonPath('tickets.0.unsent', false);
    }

    public function test_the_phone_app_gets_its_data_and_the_server_prices_the_bill(): void
    {
        $waiter = User::factory()->role('waiter')->create();
        $config = $this->register();
        $table = $this->table();
        $kebab = $this->product(9000);
        Sanctum::actingAs($waiter);

        $this->getJson('/api/v1/pos/restaurant/waiter?config='.$config->id)->assertOk()
            ->assertJsonPath('configId', $config->id)
            ->assertJsonPath('waiter.id', $waiter->id)
            ->assertJsonPath('currency', config('pos.currency'))
            ->assertJsonStructure(['registers', 'catalog' => ['products', 'categories'], 'floors', 'options' => ['groups']]);

        // No total from the app: the server works it out.
        $uuid = (string) Str::uuid();
        $this->putJson('/api/v1/pos/restaurant/tickets/'.$uuid, ['config_id' => $config->id, 'table_id' => $table->id, 'send' => true, 'lines' => [$this->line($kebab, '2')]])
            ->assertOk()->assertJsonPath('ticket.total', 18000);
    }

    public function test_an_old_version_is_a_conflict(): void
    {
        $waiter = User::factory()->role('waiter')->create();
        $config = $this->register();
        $p = $this->product(1000);
        $uuid = (string) Str::uuid();
        $this->save($waiter, $uuid, ['config_id' => $config->id, 'lines' => [$this->line($p, '1')]])->assertOk();
        $this->save($waiter, $uuid, ['config_id' => $config->id, 'version' => 1, 'lines' => [$this->line($p, '1')]])->assertOk();
        $this->save($waiter, $uuid, ['config_id' => $config->id, 'version' => 1, 'lines' => []])
            ->assertStatus(409)->assertJsonPath('reason', 'conflict')->assertJsonPath('ticket.version', 2);
    }

    public function test_taking_back_a_sent_item_needs_a_manager_and_tells_the_kitchen(): void
    {
        $waiter = User::factory()->role('waiter')->create();
        $manager = User::factory()->role('manager')->create();
        $config = $this->register();
        $p = $this->product(1000);
        $uuid = (string) Str::uuid();
        $line = $this->line($p, '2', ['key' => 'a']);
        $this->save($waiter, $uuid, ['config_id' => $config->id, 'send' => true, 'lines' => [$line]])->assertOk();

        $line['quantity'] = '1';
        $this->save($waiter, $uuid, ['config_id' => $config->id, 'lines' => [$line]])->assertStatus(403)->assertJsonPath('reason', 'void_not_allowed');

        $res = $this->save($manager, $uuid, ['config_id' => $config->id, 'lines' => [$line]])->assertOk()->json();
        $this->assertTrue($res['kitchen'][0]['items'][0]['void']);
        $this->assertEquals(-1, $res['kitchen'][0]['items'][0]['quantity']);
        $this->assertDatabaseHas('activity_logs', ['action' => 'restaurant.voided_sent']);
    }

    public function test_paying_the_bill_closes_the_ticket(): void
    {
        $cashier = User::factory()->role('cashier')->create();
        $session = $this->openSession($cashier);
        $table = $this->table();
        $p = $this->product(4000);
        $uuid = (string) Str::uuid();
        $this->save($cashier, $uuid, ['config_id' => $session->pos_config_id, 'table_id' => $table->id, 'send' => true, 'lines' => [$this->line($p, '2')]])->assertOk();

        $payload = $this->orderPayload($session, [$this->line($p, '2')], null, ['client_uuid' => $uuid]);
        $payload['lines'] = [['product_id' => $p->id, 'quantity' => '2', 'unit_price' => 4000]];
        $this->actingAs($cashier)->postJson(route('pos.orders.sync'), ['orders' => [$payload]])->assertJsonPath('results.0.status', 'accepted');

        $ticket = Ticket::where('uuid', $uuid)->first();
        $this->assertSame('paid', $ticket->state);
        $this->assertSame(Order::first()->id, $ticket->order_id);
        $this->actingAs($cashier)->getJson(route('pos.restaurant.floor', $session->pos_config_id))->assertJsonCount(0, 'tickets');
    }

    public function test_split_moves_quantities_and_merge_joins_them_back(): void
    {
        $cashier = User::factory()->role('cashier')->create();
        $config = $this->register();
        $table = $this->table();
        $p = $this->product(1000);
        $uuid = (string) Str::uuid();
        $this->save($cashier, $uuid, ['config_id' => $config->id, 'table_id' => $table->id, 'total' => 4000, 'send' => true, 'lines' => [$this->line($p, '4', ['key' => 'a'])]])->assertOk();

        $res = $this->actingAs($cashier)->postJson(route('pos.restaurant.tickets.split', $uuid), ['take' => ['a' => '1'], 'moved_total' => 1000])->assertOk()->json();
        $this->assertSame('3', $res['ticket']['lines'][0]['quantity']);
        $this->assertSame('1', $res['new']['lines'][0]['quantity']);
        $this->assertSame('1', $res['new']['lines'][0]['sent']);
        $this->assertSame(3000, $res['ticket']['total']);
        $this->assertSame('T1 · 2', $res['new']['name']);

        $this->actingAs($cashier)->postJson(route('pos.restaurant.tickets.merge', $res['new']['uuid']), ['into' => $uuid])
            ->assertOk()->assertJsonCount(2, 'ticket.lines')->assertJsonPath('ticket.total', 4000);
        $this->assertSame('cancelled', Ticket::where('uuid', $res['new']['uuid'])->value('state'));
    }

    public function test_options_add_to_the_price_and_are_kept_on_the_order_line(): void
    {
        $cashier = User::factory()->role('cashier')->create();
        $session = $this->openSession($cashier);
        $burger = $this->product(6000);
        $group = OptionGroup::create(['name' => 'Extras', 'min_choices' => 0, 'max_choices' => 0]);
        $cheese = Option::create(['option_group_id' => $group->id, 'name' => 'Cheese', 'price' => 500]);
        $other = OptionGroup::create(['name' => 'Size']);
        $large = Option::create(['option_group_id' => $other->id, 'name' => 'Large', 'price' => 1000]);
        $group->syncProducts([$burger->id]);

        $ok = $this->orderPayload($session, [$this->line($burger, '1', ['unit_price' => 6500, 'option_ids' => [$cheese->id]])]);
        $ok['lines'][0] = ['product_id' => $burger->id, 'quantity' => '1', 'unit_price' => 6500, 'option_ids' => [$cheese->id]];
        $ok['payments'][0]['amount'] = 6500;
        $this->actingAs($cashier)->postJson(route('pos.orders.sync'), ['orders' => [$ok]])->assertJsonPath('results.0.status', 'accepted');
        $order = Order::with('lines')->first();
        $this->assertNull($order->flags);
        $this->assertSame([['id' => $cheese->id, 'name' => 'Cheese', 'price' => 500]], $order->lines[0]->options);
        $this->assertFalse($order->lines[0]->price_overridden);

        // An option of a group the product does not have is flagged, the sale is kept.
        $bad = $this->orderPayload($session, []);
        $bad['lines'] = [['product_id' => $burger->id, 'quantity' => '1', 'unit_price' => 7000, 'option_ids' => [$large->id]]];
        $bad['payments'][0]['amount'] = 7000;
        $this->actingAs($cashier)->postJson(route('pos.orders.sync'), ['orders' => [$bad]])->assertJsonPath('results.0.status', 'accepted');
        $flags = collect(Order::latest('id')->first()->flags)->pluck('type');
        $this->assertContains('option_unknown', $flags->all());
    }

    public function test_the_kitchen_display_lists_and_bumps_tickets(): void
    {
        $waiter = User::factory()->role('waiter')->create();
        $config = $this->register();
        $p = $this->product(1000);
        $this->save($waiter, (string) Str::uuid(), ['config_id' => $config->id, 'send' => true, 'lines' => [$this->line($p, '1')]])->assertOk();

        $kt = KitchenTicket::first();
        $this->actingAs($waiter)->getJson(route('kitchen.tickets'))->assertJsonCount(1, 'tickets')->assertJsonPath('tickets.0.state', 'new');
        $this->actingAs($waiter)->postJson(route('kitchen.item', [$kt->id, 0]))->assertJsonPath('ticket.items.0.done', true);
        $this->actingAs($waiter)->postJson(route('kitchen.state', $kt->id), ['state' => 'ready'])->assertJsonPath('ticket.state', 'ready');
        $this->actingAs($waiter)->getJson(route('pos.restaurant.floor', $config->id))->assertJsonPath('tickets.0.ready', true);
        $this->actingAs(User::factory()->role('stock_keeper')->create())->getJson(route('kitchen.tickets'))->assertForbidden();
    }

    public function test_setup_pages_and_layout(): void
    {
        $manager = User::factory()->role('manager')->create();
        $this->actingAs($manager)->post(route('admin.restaurant.floors.store'), ['name' => 'Terrace'])->assertRedirect();
        $floor = Floor::first();
        $this->actingAs($manager)->put(route('admin.restaurant.floors.layout', $floor), ['tables' => [
            ['name' => 'A1', 'seats' => 2, 'shape' => 'round', 'x' => 1, 'y' => 1, 'w' => 2, 'h' => 2],
            ['name' => 'A2', 'seats' => 6, 'shape' => 'square', 'x' => 5, 'y' => 1, 'w' => 4, 'h' => 2],
        ]])->assertRedirect();
        $this->assertSame(2, $floor->tables()->count());

        $this->actingAs($manager)->get(route('admin.restaurant.floors'))->assertOk()->assertInertia(fn ($page) => $page->component('Restaurant::Floors', false)->has('floors.0.tables', 2));
        $this->actingAs($manager)->get(route('admin.restaurant.options'))->assertOk();
        $this->actingAs($manager)->get(route('admin.restaurant.stations'))->assertOk();
        $this->actingAs($manager)->get(route('waiter.index'))->assertOk()->assertInertia(fn ($page) => $page->component('Restaurant::Waiter', false));
        $this->actingAs($manager)->get(route('kitchen.index'))->assertOk();
    }
}
