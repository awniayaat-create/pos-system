<?php

namespace Modules\Restaurant\Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Modules\Restaurant\Models\Floor;
use Tests\Support\PosFixtures;
use Tests\TestCase;

/** Points of interest on a floor (entrance, kitchen…), shown as markers in the 3D view. */
class FloorMarkersTest extends TestCase
{
    use PosFixtures, RefreshDatabase;

    private array $table = ['name' => 'T1', 'seats' => 4, 'shape' => 'round', 'x' => 0, 'y' => 0, 'w' => 3, 'h' => 3];

    public function test_the_plan_saves_points_of_interest_with_the_tables(): void
    {
        $manager = User::factory()->role('manager')->create();
        $floor = Floor::create(['name' => 'Hall']);

        $this->actingAs($manager)->put(route('admin.restaurant.floors.layout', $floor), [
            'tables' => [$this->table],
            'markers' => [
                ['type' => 'kitchen', 'label' => 'Grill', 'x' => 20, 'y' => 0, 'w' => 4, 'h' => 2],
                ['type' => 'entrance', 'x' => 10, 'y' => 15, 'w' => 3, 'h' => 1],
            ],
        ])->assertSessionHasNoErrors();

        $this->assertSame([
            ['type' => 'kitchen', 'label' => 'Grill', 'x' => 20, 'y' => 0, 'w' => 4, 'h' => 2],
            ['type' => 'entrance', 'label' => null, 'x' => 10, 'y' => 15, 'w' => 3, 'h' => 1],
        ], $floor->fresh()->markers);

        $this->actingAs($manager)->get(route('admin.restaurant.floors'))
            ->assertInertia(fn ($page) => $page->where('floors.0.markers.0.type', 'kitchen')->where('floors.0.markers.1.label', null));
    }

    public function test_a_plan_without_markers_keeps_the_ones_it_had(): void
    {
        $manager = User::factory()->role('manager')->create();
        $floor = Floor::create(['name' => 'Hall', 'markers' => [['type' => 'plant', 'label' => null, 'x' => 1, 'y' => 1, 'w' => 1, 'h' => 1]]]);

        // Older screens (and the API) send only the tables.
        $this->actingAs($manager)->put(route('admin.restaurant.floors.layout', $floor), ['tables' => [$this->table]])->assertSessionHasNoErrors();
        $this->assertCount(1, $floor->fresh()->markers);

        $this->actingAs($manager)->put(route('admin.restaurant.floors.layout', $floor), ['tables' => [$this->table], 'markers' => []])->assertSessionHasNoErrors();
        $this->assertSame([], $floor->fresh()->markers);
    }

    public function test_unknown_or_misplaced_markers_are_refused(): void
    {
        $manager = User::factory()->role('manager')->create();
        $floor = Floor::create(['name' => 'Hall']);

        $this->actingAs($manager)->put(route('admin.restaurant.floors.layout', $floor), [
            'tables' => [$this->table],
            'markers' => [['type' => 'helipad', 'x' => 0, 'y' => 0, 'w' => 1, 'h' => 1], ['type' => 'bar', 'x' => 40, 'y' => 0, 'w' => 1, 'h' => 1]],
        ])->assertSessionHasErrors(['markers.0.type', 'markers.1.x']);
    }

    public function test_cashiers_and_waiters_receive_the_markers(): void
    {
        $config = $this->register();
        $floor = Floor::create(['name' => 'Hall', 'pos_config_id' => $config->id, 'markers' => [['type' => 'bar', 'label' => 'Juice', 'x' => 2, 'y' => 2, 'w' => 4, 'h' => 1]]]);
        $floor->tables()->create($this->table);

        Sanctum::actingAs(User::factory()->role('waiter')->create());
        $this->getJson('/api/v1/pos/restaurant/waiter?config='.$config->id)->assertOk()
            ->assertJsonPath('floors.0.markers.0.label', 'Juice')
            ->assertJsonPath('floors.0.tables.0.shape', 'round')
            ->assertJsonPath('sound.enabled', true)
            ->assertJsonPath('sound.theme', 'classic');
    }
}
