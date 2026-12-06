<?php

namespace Tests\Feature\Core;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class CreateOwnerTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_new_server_gets_its_owner_once(): void
    {
        $this->artisan('pos:owner', ['email' => 'Boss@Shop.iq', '--password' => 'secret-123', '--if-none' => true])->assertSuccessful();
        $owner = User::sole();
        $this->assertSame(['boss@shop.iq', 'owner'], [$owner->email, $owner->role]);
        $this->assertTrue(Hash::check('secret-123', $owner->password));

        $this->artisan('pos:owner', ['email' => 'other@shop.iq', '--if-none' => true])->expectsOutput('Users exist: nothing to do.')->assertSuccessful();
        $this->assertSame(1, User::count());
        $this->artisan('pos:owner', ['email' => 'not-an-email'])->assertExitCode(2);
    }
}
