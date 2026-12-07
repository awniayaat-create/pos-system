<?php

namespace Modules\CustomerDisplay\Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\URL;
use Tests\Support\PosFixtures;
use Tests\TestCase;

class CustomerDisplayTest extends TestCase
{
    use PosFixtures, RefreshDatabase;

    public function test_the_cashier_pushes_the_order_and_a_signed_tablet_reads_it(): void
    {
        $cashier = User::factory()->role('cashier')->create();
        $session = $this->openSession($cashier);
        $id = $session->pos_config_id;

        $this->actingAs($cashier)->get(route('pos.screen', $id))->assertOk()
            ->assertInertia(fn ($page) => $page->has('customerDisplay.remote_url')->where('customerDisplay.push_url', route('pos.display.push', $id)));

        $this->actingAs($cashier)->postJson(route('pos.display.push', $id), ['state' => [
            'status' => 'order', 'lines' => [['name' => 'شاي', 'quantity' => '2', 'total' => 1000]], 'total' => 1000,
        ]])->assertOk();

        auth()->logout();
        $this->get(route('display.state', $id))->assertForbidden(); // unsigned
        $this->getJson(URL::signedRoute('display.state', ['posConfig' => $id]))->assertOk()
            ->assertJsonPath('state.status', 'order')->assertJsonPath('state.lines.0.name', 'شاي');
        $this->get(URL::signedRoute('display.public', ['posConfig' => $id]))->assertOk()
            ->assertInertia(fn ($page) => $page->component('CustomerDisplay::Screen', false)->has('pollUrl'));
    }

    public function test_bad_states_are_refused_and_other_registers_are_unknown(): void
    {
        $cashier = User::factory()->role('cashier')->create();
        $session = $this->openSession($cashier);

        $this->actingAs($cashier)->postJson(route('pos.display.push', $session->pos_config_id), ['state' => ['status' => 'hacked']])->assertUnprocessable();
        $this->actingAs($cashier)->get(route('pos.display.show', 999))->assertNotFound();
        $this->actingAs($cashier)->get(route('pos.display.show', $session->pos_config_id))->assertOk();
    }
}
