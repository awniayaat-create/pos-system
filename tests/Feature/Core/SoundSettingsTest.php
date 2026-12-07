<?php

namespace Tests\Feature\Core;

use App\Core\Settings\SettingsRegistry;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

class SoundSettingsTest extends TestCase
{
    use RefreshDatabase;

    public function test_every_page_carries_the_shops_sound_defaults(): void
    {
        $owner = User::factory()->owner()->create();

        $this->actingAs($owner)->get(route('admin.settings.index'))->assertInertia(fn (AssertableInertia $page) => $page
            ->where('app.sound.enabled', true)
            ->where('app.sound.volume', 60)
            ->where('app.sound.theme', 'classic')
            ->where('app.sound.keys', false));
    }

    public function test_the_owner_changes_them_in_settings(): void
    {
        $owner = User::factory()->owner()->create();
        $this->assertTrue(app(SettingsRegistry::class)->has('sound.theme'));

        $this->actingAs($owner)->put(route('admin.settings.update'), ['values' => [
            'sound__enabled' => false, 'sound__volume' => 150, 'sound__theme' => 'soft', 'sound__keys' => true,
        ]])->assertSessionHasNoErrors();

        $this->assertSame('soft', Setting::get('sound.theme'));
        $this->actingAs($owner)->get(route('admin.settings.index'))->assertInertia(fn (AssertableInertia $page) => $page
            ->where('app.sound.enabled', false)
            ->where('app.sound.volume', 100) // clamped
            ->where('app.sound.theme', 'soft')
            ->where('app.sound.keys', true));
    }

    public function test_an_unknown_style_is_refused(): void
    {
        $owner = User::factory()->owner()->create();

        $this->actingAs($owner)->put(route('admin.settings.update'), ['values' => ['sound__theme' => 'loud']])
            ->assertSessionHasErrors('values.sound__theme');
    }
}
