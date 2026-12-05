<?php

namespace Modules\Restaurant\Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Modules\Restaurant\Models\Floor;
use Modules\Restaurant\Models\KitchenTicket;
use Modules\Restaurant\Models\OptionGroup;
use Modules\Restaurant\Models\Table;
use Tests\Support\PosFixtures;
use Tests\TestCase;

class RestaurantScreensTest extends TestCase
{
    use PosFixtures, RefreshDatabase;

    public function test_manager_draws_a_floor_plan_and_removed_tables_are_switched_off(): void
    {
        $manager = User::factory()->role('manager')->create();
        $this->actingAs($manager)->post(route('admin.restaurant.floors.store'), ['name' => 'Hall'])->assertRedirect();
        $floor = Floor::firstOrFail();

        $table = ['name' => 'T1', 'seats' => 4, 'shape' => 'square', 'x' => 0, 'y' => 0, 'w' => 3, 'h' => 3];
        $this->actingAs($manager)->put(route('admin.restaurant.floors.layout', $floor), ['tables' => [$table, ['name' => 'T2'] + $table]])->assertSessionHasNoErrors();
        $this->assertSame(2, $floor->tables()->count());

        $keep = $floor->tables()->where('name', 'T1')->first();
        $this->actingAs($manager)->put(route('admin.restaurant.floors.layout', $floor), ['tables' => [['id' => $keep->id, 'x' => 5] + $table]])->assertSessionHasNoErrors();
        $this->assertSame(5, $keep->fresh()->x);
        $this->assertFalse((bool) Table::where('name', 'T2')->first()->is_active);

        $this->actingAs($manager)->put(route('admin.restaurant.floors.layout', $floor), ['tables' => [['x' => 30] + $table]])->assertSessionHasErrors('tables.0.x');

        $this->actingAs($manager)->get(route('admin.restaurant.floors'))
            ->assertInertia(fn (Assert $page) => $page->component('Restaurant::Floors', false)->has('floors.0.tables', 2));
    }

    public function test_option_groups_are_saved_with_their_products(): void
    {
        $manager = User::factory()->role('manager')->create();
        $burger = $this->product(6000);
        $this->actingAs($manager)->post(route('admin.restaurant.options.store'), [
            'name' => 'Extras', 'min_choices' => 0, 'max_choices' => 0,
            'options' => [['name' => 'Cheese', 'price' => 1000], ['name' => 'Egg', 'price' => 500]],
            'product_ids' => [$burger->id],
        ])->assertSessionHasNoErrors();

        $group = OptionGroup::firstOrFail();
        $this->assertSame([$burger->id], $group->productIds());
        $this->assertSame(2, $group->options()->count());

        $this->actingAs($manager)->post(route('admin.restaurant.options.store'), [
            'name' => 'Bad', 'min_choices' => 3, 'max_choices' => 1, 'options' => [['name' => 'x', 'price' => 0]],
        ])->assertSessionHasErrors('min_choices');

        $this->actingAs($manager)->get(route('admin.restaurant.options'))
            ->assertInertia(fn (Assert $page) => $page->component('Restaurant::Options', false)->has('groups', 1)->where('groups.0.products.0.id', $burger->id));
    }

    public function test_kitchen_screen_bumps_tickets_and_waiters_cannot_manage_setup(): void
    {
        $waiter = User::factory()->role('waiter')->create();
        $config = $this->register();
        $floor = Floor::create(['name' => 'Hall', 'pos_config_id' => $config->id]);
        $table = Table::create(['floor_id' => $floor->id, 'name' => 'T1', 'seats' => 4]);
        $kebab = $this->product(9000);

        $this->actingAs($waiter)->putJson(route('pos.restaurant.tickets.save', (string) Str::uuid()), [
            'config_id' => $config->id, 'table_id' => $table->id, 'send' => true, 'total' => 9000,
            'lines' => [['key' => 'k1', 'product_id' => $kebab->id, 'name' => $kebab->name, 'quantity' => '1', 'unit_price' => 9000]],
        ])->assertOk();

        $kt = KitchenTicket::firstOrFail();
        $this->actingAs($waiter)->getJson(route('kitchen.tickets'))->assertOk()->assertJsonPath('tickets.0.table', 'T1');
        $this->actingAs($waiter)->postJson(route('kitchen.item', [$kt->id, 0]))->assertJsonPath('ticket.items.0.done', true);
        $this->actingAs($waiter)->postJson(route('kitchen.state', $kt->id), ['state' => 'ready'])->assertJsonPath('ticket.state', 'ready');

        // The floor plan shows the food is ready.
        $this->actingAs($waiter)->getJson(route('pos.restaurant.floor', $config->id))->assertJsonPath('tickets.0.ready', true);

        $this->actingAs($waiter)->postJson(route('kitchen.state', $kt->id), ['state' => 'served'])->assertJsonPath('ticket.state', 'served');
        $this->assertNotNull($kt->fresh()->served_at);

        $this->actingAs($waiter)->get(route('waiter.index'))->assertInertia(fn (Assert $page) => $page->component('Restaurant::Waiter', false));
        $this->actingAs($waiter)->get(route('admin.restaurant.floors'))->assertForbidden();
    }
}
