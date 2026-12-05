<?php

namespace Modules\Sessions\Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Modules\Sessions\Models\Device;
use Tests\Support\PosFixtures;
use Tests\TestCase;

class DeviceTest extends TestCase
{
    use PosFixtures, RefreshDatabase;

    public function test_a_heartbeat_registers_the_device(): void
    {
        $cashier = User::factory()->role('cashier')->create();
        $session = $this->openSession($cashier);
        $uuid = (string) Str::uuid();

        $this->actingAs($cashier)->postJson(route('pos.heartbeat'), [
            'device_id' => $uuid, 'name' => 'Front desk', 'config_id' => $session->pos_config_id, 'session_id' => $session->id, 'pending' => 3,
        ])->assertOk()->assertJsonPath('session_state', 'opened');

        $this->actingAs($cashier)->postJson(route('pos.heartbeat'), ['device_id' => $uuid, 'session_id' => $session->id, 'pending' => 1])->assertOk();

        $device = Device::sole();
        $this->assertSame('Front desk', $device->name);
        $this->assertSame(1, $device->pending);
        $this->assertSame($cashier->id, $device->user_id);
    }

    public function test_closing_waits_for_other_devices_that_hold_orders(): void
    {
        $cashier = User::factory()->role('cashier')->create();
        $manager = User::factory()->role('manager')->create();
        $session = $this->openSession($cashier);
        $mine = (string) Str::uuid();
        $other = (string) Str::uuid();

        $this->actingAs($cashier)->postJson(route('pos.heartbeat'), ['device_id' => $mine, 'session_id' => $session->id, 'pending' => 2])->assertOk();
        $this->actingAs($cashier)->postJson(route('pos.heartbeat'), ['device_id' => $other, 'name' => 'Tablet', 'session_id' => $session->id, 'pending' => 1])->assertOk();

        // The closing device's own count does not block it (it has just sent its orders).
        $this->actingAs($cashier)->postJson(route('pos.sessions.close', $session), ['counted_cash' => '0', 'device_id' => $mine])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('devices');

        // A cashier cannot force it.
        $this->actingAs($cashier)->postJson(route('pos.sessions.close', $session), ['counted_cash' => '0', 'device_id' => $mine, 'force' => true])
            ->assertUnprocessable();

        // A manager can.
        $this->actingAs($manager)->postJson(route('pos.sessions.close', $session), ['counted_cash' => '0', 'device_id' => $mine, 'force' => true])
            ->assertOk()
            ->assertJsonPath('report.devices.0.pending', fn ($v) => is_int($v));
        $this->assertDatabaseHas('activity_logs', ['action' => 'session.force_closed']);
    }

    public function test_closing_goes_ahead_once_the_other_device_has_synced(): void
    {
        $cashier = User::factory()->role('cashier')->create();
        $session = $this->openSession($cashier);
        $other = (string) Str::uuid();
        $this->actingAs($cashier)->postJson(route('pos.heartbeat'), ['device_id' => $other, 'session_id' => $session->id, 'pending' => 1]);
        $this->actingAs($cashier)->postJson(route('pos.heartbeat'), ['device_id' => $other, 'session_id' => $session->id, 'pending' => 0]);

        $this->actingAs($cashier)->postJson(route('pos.sessions.close', $session), ['counted_cash' => '0'])->assertOk();
    }

    public function test_managers_see_devices_and_revoke_app_access(): void
    {
        $manager = User::factory()->role('manager')->create();
        $cashier = User::factory()->role('cashier')->create();
        $token = $cashier->createToken('Tablet 1');
        Device::create(['uuid' => (string) Str::uuid(), 'name' => 'Front desk', 'last_seen_at' => now()]);

        $this->actingAs($cashier)->get(route('admin.devices.index'))->assertForbidden();
        $this->actingAs($manager)->get(route('admin.devices.index'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page->component('Sessions::Devices/Index', false)->has('devices', 1)->has('tokens', 1));

        $this->actingAs($manager)->delete(route('admin.api-tokens.destroy', $token->accessToken->id))->assertRedirect();
        $this->assertDatabaseCount('personal_access_tokens', 0);
    }
}
