<?php

namespace Tests\Feature\Core;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class AppScreensTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_app_lists_only_the_screens_the_user_may_open(): void
    {
        Sanctum::actingAs(User::factory()->role('waiter')->create());
        $keys = collect($this->getJson('/api/v1/app/screens')->assertOk()->json('screens'))->pluck('key');
        $this->assertContains('waiter', $keys);
        $this->assertContains('dashboard', $keys);
        $this->assertNotContains('manager', $keys);

        Sanctum::actingAs(User::factory()->role('owner')->create());
        $screens = collect($this->getJson('/api/v1/app/screens')->json('screens'));
        $this->assertTrue($screens->firstWhere('key', 'waiter')['native']);
        $this->assertFalse($screens->firstWhere('key', 'cashier')['native']);
        $this->assertContains('kitchen', $screens->pluck('key'));
    }

    public function test_a_signed_link_signs_the_web_view_in_once(): void
    {
        $user = User::factory()->role('owner')->create();
        Sanctum::actingAs($user);
        $path = $this->postJson('/api/v1/app/link', ['screen' => 'cashier'])->assertOk()->json('path');
        $this->assertStringStartsWith('/app/open?', $path);

        $this->app['auth']->forgetGuards();
        $this->get($path)->assertRedirect(route('pos.index'));
        $this->assertAuthenticatedAs($user, 'web');
        $this->assertTrue(session('in_app'));

        // The same link does not work twice, and a changed link never works.
        auth('web')->logout();
        $this->get($path)->assertForbidden();
        $this->get(str_replace('screen=cashier', 'screen=manager', $path))->assertForbidden();
        $this->assertGuest('web');
    }

    public function test_a_screen_beyond_the_users_role_is_refused(): void
    {
        Sanctum::actingAs(User::factory()->role('waiter')->create());
        $this->postJson('/api/v1/app/link', ['screen' => 'manager'])->assertForbidden();
        $this->postJson('/api/v1/app/link', ['screen' => 'nope'])->assertUnprocessable();
    }
}
