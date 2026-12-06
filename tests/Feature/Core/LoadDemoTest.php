<?php

namespace Tests\Feature\Core;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class LoadDemoTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_live_server_gets_the_demo_shop_without_the_default_password(): void
    {
        User::factory()->create(['email' => 'boss@shop.iq', 'role' => 'owner']);
        $this->artisan('pos:demo')->assertSuccessful();

        $cashier = User::where('email', 'cashier@nuqta.test')->sole();
        $this->assertSame('cashier', $cashier->role);
        $this->assertFalse(Hash::check('password', $cashier->password));
        $this->assertGreaterThan(20, DB::table('products')->count());
        $this->assertTrue(User::where('email', 'boss@shop.iq')->exists());
    }
}
