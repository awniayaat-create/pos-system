<?php

namespace Tests\Feature\Core;

use App\Core\Permissions\PermissionRegistry;
use App\Models\RolePermission;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PermissionsTest extends TestCase
{
    use RefreshDatabase;

    public function test_owner_may_do_everything_registered(): void
    {
        $owner = User::factory()->owner()->create();

        $this->assertTrue($owner->hasPermission('roles.manage'));
        $this->assertTrue($owner->can('settings.manage'));
        $this->assertFalse($owner->hasPermission('not.registered'));
    }

    public function test_defaults_apply_until_an_admin_changes_the_matrix(): void
    {
        $manager = User::factory()->role('manager')->create();
        $cashier = User::factory()->role('cashier')->create();

        $this->assertTrue($manager->hasPermission('users.manage'));
        $this->assertFalse($cashier->hasPermission('users.manage'));

        RolePermission::create(['role' => 'manager', 'permission' => 'users.manage', 'allowed' => false]);
        RolePermission::create(['role' => 'cashier', 'permission' => 'activity.view', 'allowed' => true]);

        $this->assertFalse($manager->hasPermission('users.manage'));
        $this->assertTrue($cashier->hasPermission('activity.view'));
    }

    public function test_disabled_users_have_no_permissions(): void
    {
        $user = User::factory()->owner()->create(['is_active' => false]);

        $this->assertFalse($user->hasPermission('settings.manage'));
    }

    public function test_routes_check_the_permission(): void
    {
        $cashier = User::factory()->create();

        $this->actingAs($cashier)->get(route('admin.users.index'))->assertForbidden();
        $this->actingAs($cashier)->get(route('admin.roles.index'))->assertForbidden();
        $this->actingAs($cashier)->get(route('admin.settings.index'))->assertForbidden();
    }

    public function test_role_matrix_can_be_saved(): void
    {
        $owner = User::factory()->owner()->create();

        $this->actingAs($owner)
            ->put(route('admin.roles.update'), ['matrix' => ['cashier' => ['activity.view' => true]]])
            ->assertRedirect();

        $this->assertTrue(app(PermissionRegistry::class)->allows('cashier', 'activity.view'));
        $this->assertDatabaseHas('activity_logs', ['action' => 'roles.updated', 'user_id' => $owner->id]);
    }

    public function test_menu_hides_items_the_user_cannot_open(): void
    {
        $this->actingAs(User::factory()->create())
            ->get(route('dashboard'))
            ->assertInertia(fn ($page) => $page->where('menu', fn ($menu) => collect($menu)->pluck('key')->contains('dashboard')
                && collect($menu)->pluck('key')->intersect(['users', 'roles', 'settings', 'modules', 'activity'])->isEmpty()));

        $this->actingAs(User::factory()->owner()->create())
            ->get(route('dashboard'))
            ->assertInertia(fn ($page) => $page->where('menu', fn ($menu) => collect($menu)->pluck('key')->contains('roles')));
    }
}
