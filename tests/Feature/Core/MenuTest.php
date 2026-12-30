<?php

namespace Tests\Feature\Core;

use App\Core\Menu\MenuRegistry;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MenuTest extends TestCase
{
    use RefreshDatabase;

    public function test_every_module_item_belongs_to_a_known_space(): void
    {
        foreach (glob(base_path('modules/*/module.json')) as $file) {
            foreach (json_decode(file_get_contents($file), true)['menu'] ?? [] as $item) {
                $this->assertContains($item['group'] ?? 'main', MenuRegistry::GROUPS, "{$item['key']} in $file");
            }
        }
    }

    public function test_every_space_has_a_name_and_a_drawing(): void
    {
        $spaces = file_get_contents(resource_path('js/ui/spaces.js'));
        foreach (MenuRegistry::GROUPS as $group) {
            $this->assertSame(1, preg_match("/^    $group: \{ label: '[^']+', art: '(\w+)'/m", $spaces, $found), $group);
            $this->assertFileExists(resource_path("js/ui/art/{$found[1]}.svg"));
        }
    }

    public function test_sections_stay_together_with_setup_after_the_daily_work(): void
    {
        $menu = collect(app(MenuRegistry::class)->for(User::factory()->owner()->create()))->groupBy('group');

        $this->assertGreaterThan(5, $menu->count());
        foreach ($menu as $group => $items) {
            // Each section appears once, in one run, and items without one come first.
            $runs = $items->pluck('section')->chunkWhile(fn ($value, $key, $chunk) => $value === $chunk->last())->map->first()->values();
            $this->assertSame($runs->unique()->values()->all(), $runs->all(), $group);
            $this->assertNull($runs->first(), $group);
            if ($runs->contains(__('Setup'))) {
                $this->assertSame(__('Setup'), $runs->last(), $group);
            }
        }
    }

    public function test_the_old_default_colour_moves_and_a_chosen_one_stays(): void
    {
        $migration = require database_path('migrations/2026_12_31_120000_move_default_brand_colour_to_wameed.php');

        Setting::put('appearance.primary_color', '#4f46e5');
        $migration->up();
        $this->assertSame('#2340d9', Setting::get('appearance.primary_color'));

        Setting::put('appearance.primary_color', '#0f766e');
        $migration->up();
        $this->assertSame('#0f766e', Setting::get('appearance.primary_color'));
    }
}
