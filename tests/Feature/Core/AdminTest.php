<?php

namespace Tests\Feature\Core;

use App\Core\Modules\ModuleRegistry;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminTest extends TestCase
{
    use RefreshDatabase;

    public function test_owner_opens_every_core_page(): void
    {
        $owner = User::factory()->owner()->create();

        foreach (['dashboard', 'ui-kit', 'admin.users.index', 'admin.roles.index', 'admin.modules.index', 'admin.settings.index', 'admin.activity.index'] as $route) {
            $this->actingAs($owner)->get(route($route))->assertOk();
        }
    }

    public function test_users_are_created_with_a_hashed_pin(): void
    {
        $owner = User::factory()->owner()->create();

        $this->actingAs($owner)->post(route('admin.users.store'), [
            'name' => 'Ali', 'email' => 'ali@example.com', 'password' => 'secret123', 'pin' => '4321', 'role' => 'cashier', 'is_active' => true,
        ])->assertSessionHasNoErrors();

        $ali = User::where('email', 'ali@example.com')->first();
        $this->assertTrue($ali->checkPin('4321'));
        $this->assertNotSame('4321', $ali->getRawOriginal('pin'));
    }

    public function test_a_manager_cannot_create_an_owner(): void
    {
        $manager = User::factory()->role('manager')->create();

        $this->actingAs($manager)->post(route('admin.users.store'), [
            'name' => 'X', 'email' => 'x@example.com', 'password' => 'secret123', 'role' => 'owner',
        ])->assertSessionHasErrors('role');
    }

    public function test_users_cannot_change_their_own_role_or_disable_themselves(): void
    {
        $owner = User::factory()->owner()->create();

        $this->actingAs($owner)->put(route('admin.users.update', $owner), [
            'name' => 'Me', 'email' => $owner->email, 'role' => 'cashier', 'is_active' => false,
        ])->assertSessionHasNoErrors();

        $this->assertSame('owner', $owner->fresh()->role);
        $this->assertTrue($owner->fresh()->is_active);
    }

    public function test_settings_are_saved_and_shared(): void
    {
        $owner = User::factory()->owner()->create();

        $this->actingAs($owner)->put(route('admin.settings.update'), [
            'values' => ['company__name' => 'Baghdad Market', 'appearance__primary_color' => '#0f766e'],
        ])->assertSessionHasNoErrors();

        $this->assertSame('Baghdad Market', Setting::get('company.name'));
        $this->actingAs($owner)->get(route('dashboard'))
            ->assertInertia(fn ($page) => $page->where('app.name', 'Baghdad Market')->where('app.primaryColor', '#0f766e'));
    }

    public function test_settings_are_validated_by_type(): void
    {
        $this->actingAs(User::factory()->owner()->create())
            ->put(route('admin.settings.update'), ['values' => ['appearance__primary_color' => 'red']])
            ->assertSessionHasErrors('values.appearance__primary_color');
    }

    public function test_optional_modules_switch_off_only_without_dependents(): void
    {
        $this->app->instance(ModuleRegistry::class, new ModuleRegistry([base_path('tests/Fixtures/modules')]));
        $owner = User::factory()->owner()->create();

        $this->actingAs($owner)->put(route('admin.modules.update', 'Beta'), ['enabled' => false])->assertSessionHas('error');
        $this->actingAs($owner)->put(route('admin.modules.update', 'Gamma'), ['enabled' => false])->assertSessionHas('success');
        $this->actingAs($owner)->put(route('admin.modules.update', 'Alpha'), ['enabled' => false])->assertStatus(422);

        $this->assertSame(['Gamma'], Setting::get('modules.disabled'));
    }

    public function test_arabic_is_the_default_and_right_to_left(): void
    {
        $this->actingAs(User::factory()->owner()->create())->get(route('dashboard'))
            ->assertSee('dir="rtl"', false)
            ->assertInertia(fn ($page) => $page->where('app.dir', 'rtl')->where('translations.Dashboard', 'لوحة التحكم'));
    }

    public function test_language_can_be_switched(): void
    {
        $user = User::factory()->owner()->create();

        $this->actingAs($user)->post(route('locale.update'), ['locale' => 'en']);

        $this->assertSame('en', $user->fresh()->locale);
        $this->actingAs($user->fresh())->get(route('dashboard'))->assertInertia(fn ($page) => $page->where('app.dir', 'ltr'));
    }

    public function test_disabled_users_are_logged_out(): void
    {
        $this->actingAs(User::factory()->create(['is_active' => false]))
            ->get(route('dashboard'))
            ->assertRedirect(route('login'));
    }
}
