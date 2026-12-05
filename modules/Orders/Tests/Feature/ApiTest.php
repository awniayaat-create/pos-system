<?php

namespace Modules\Orders\Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Orders\Models\Order;
use Modules\Sessions\Models\PosSession;
use Tests\Support\PosFixtures;
use Tests\TestCase;

/** The same selling flow as the web screen, for apps that hold a token. */
class ApiTest extends TestCase
{
    use PosFixtures, RefreshDatabase;

    public function test_an_app_pairs_opens_a_session_and_sells(): void
    {
        User::factory()->role('cashier')->create(['email' => 'cashier@shop.test', 'password' => 'secret123']);
        $config = $this->register();
        $product = $this->product(1500);

        $token = $this->postJson(route('api.v1.auth.token'), ['email' => 'cashier@shop.test', 'password' => 'secret123', 'device_name' => 'Tablet'])
            ->assertCreated()->json('token');
        $auth = ['Authorization' => 'Bearer '.$token];

        $this->getJson(route('api.v1.pos.registers'), $auth)->assertOk()->assertJsonPath('registers.0.id', $config->id);
        $this->getJson(route('api.v1.pos.bootstrap', $config->id), $auth)->assertOk()
            ->assertJsonPath('session', null)
            ->assertJsonPath('catalog.products.0.id', $product->id)
            ->assertJsonStructure(['config', 'paymentMethods', 'settings' => ['receipt', 'bridge_url'], 'cashier', 'served_at']);

        $session = $this->postJson(route('api.v1.pos.sessions.open', $config->id), ['opening_cash' => '0'], $auth)->assertCreated()->json('session');
        $sessionModel = PosSession::find($session['id']);

        $payload = $this->orderPayload($sessionModel, [$this->line($product, '2')]);
        $this->postJson(route('api.v1.pos.orders.sync'), ['orders' => [$payload]], $auth)->assertOk()->assertJsonPath('results.0.status', 'accepted');
        $this->postJson(route('api.v1.pos.orders.sync'), ['orders' => [$payload]], $auth)->assertOk()->assertJsonPath('results.0.status', 'duplicate');
        $this->assertSame(3000, (int) Order::sole()->total);

        $this->deleteJson(route('api.v1.auth.logout'), [], $auth)->assertOk();
        $this->assertDatabaseCount('personal_access_tokens', 0);
    }

    public function test_wrong_password_and_disabled_accounts_are_refused(): void
    {
        $user = User::factory()->role('cashier')->create(['email' => 'cashier@shop.test', 'password' => 'secret123']);
        $this->postJson(route('api.v1.auth.token'), ['email' => 'cashier@shop.test', 'password' => 'nope', 'device_name' => 'T'])->assertUnprocessable();

        $token = $user->createToken('T')->plainTextToken;
        $user->update(['is_active' => false]);
        $this->getJson(route('api.v1.pos.registers'), ['Authorization' => 'Bearer '.$token])->assertForbidden();
        $this->assertDatabaseCount('personal_access_tokens', 0);
    }

    public function test_a_user_without_the_sell_permission_cannot_use_the_cashier_api(): void
    {
        $user = User::factory()->role('stock_keeper')->create();
        $this->getJson(route('api.v1.pos.registers'), ['Authorization' => 'Bearer '.$user->createToken('T')->plainTextToken])->assertForbidden();
    }
}
