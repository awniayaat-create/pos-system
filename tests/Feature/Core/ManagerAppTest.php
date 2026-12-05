<?php

namespace Tests\Feature\Core;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\PosFixtures;
use Tests\TestCase;

class ManagerAppTest extends TestCase
{
    use PosFixtures, RefreshDatabase;

    public function test_the_manager_sees_today_and_closes_a_register_from_the_phone(): void
    {
        $cashier = User::factory()->role('cashier')->create();
        $session = $this->openSession($cashier, 10000);
        $product = $this->product(5000);
        $this->actingAs($cashier)->postJson(route('pos.orders.sync'), ['orders' => [$this->orderPayload($session, [$this->line($product, '2')])]])->assertOk();

        $manager = User::factory()->role('manager')->create();
        $data = $this->actingAs($manager)->getJson(route('manager.data'))->assertOk()->json();
        $sections = collect($data['sections'])->keyBy('key');
        $this->assertSame(10000, $sections['sales_today']['items'][0]['value']);
        $this->assertSame(1, $sections['sales_today']['items'][1]['value']);
        $this->assertSame($session->id, $sections['open_sessions']['rows'][0]['action']['session_id']);
        $this->assertSame(20000, $sections['open_sessions']['rows'][0]['value']); // 10000 float + 10000 cash
        $this->assertSame(['sales_today', 'sales_hours', 'top_products', 'open_sessions'], array_slice(array_column($data['sections'], 'key'), 0, 4));

        $this->get(route('manager'))->assertOk()->assertInertia(fn ($p) => $p->component('Manager/App'));
        $this->postJson(route('pos.sessions.close', $session->id), ['counted_cash' => '20000', 'force' => true])->assertOk();
        $this->assertSame([], collect($this->getJson(route('manager.data'))->json('sections'))->firstWhere('key', 'open_sessions')['rows']);

        $this->actingAs($cashier)->get(route('manager'))->assertForbidden();
        $token = $manager->createToken('phone')->plainTextToken;
        $this->app['auth']->forgetGuards();
        $this->withToken($token)->getJson('/api/v1/manager')->assertOk()->assertJsonStructure(['cards', 'sections', 'at']);
    }
}
