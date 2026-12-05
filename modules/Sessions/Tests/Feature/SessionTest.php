<?php

namespace Modules\Sessions\Tests\Feature;

use App\Core\Permissions\Approvals;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Sessions\Models\PosSession;
use Tests\Support\PosFixtures;
use Tests\TestCase;

class SessionTest extends TestCase
{
    use PosFixtures, RefreshDatabase;

    public function test_a_register_has_one_open_session_at_a_time(): void
    {
        $cashier = User::factory()->create();
        $config = $this->register();

        $this->actingAs($cashier)->postJson(route('pos.sessions.open', $config), ['opening_cash' => '50000'])->assertCreated()->assertJsonPath('session.name', 'C01-0001');
        $this->actingAs($cashier)->postJson(route('pos.sessions.open', $config), ['opening_cash' => '0'])->assertCreated()->assertJsonPath('session.name', 'C01-0001');

        $this->assertSame(1, PosSession::count());
        $this->assertSame(50000, PosSession::first()->opening_cash);
    }

    public function test_closing_counts_the_drawer_and_keeps_the_z_report(): void
    {
        $cashier = User::factory()->create();
        $manager = User::factory()->role('manager')->withPin('1111')->create();
        $session = $this->openSession($cashier, 10000);
        $product = $this->product(1500);

        $this->actingAs($cashier)->postJson(route('pos.orders.sync'), ['orders' => [
            $this->orderPayload($session, [$this->line($product, '2')]),
            $this->orderPayload($session, [$this->line($product, '1')], [['method_id' => $this->cardId(), 'amount' => 1500]]),
        ]])->assertOk();

        // A cashier needs a manager to take cash out.
        $this->actingAs($cashier)->postJson(route('pos.sessions.cash-moves', $session), ['type' => 'out', 'amount' => '2000', 'reason' => 'Ice'])->assertForbidden();
        $token = app(Approvals::class)->issueToken($manager, 'pos.cash_move');
        $this->actingAs($cashier)->postJson(route('pos.sessions.cash-moves', $session), ['type' => 'out', 'amount' => '2000', 'reason' => 'Ice', 'approval' => $token])->assertCreated();

        $report = $this->actingAs($cashier)->getJson(route('pos.sessions.report', $session))->assertOk()->json();
        $this->assertSame(4500, $report['sales']['total']);
        $this->assertSame(10000 + 3000 - 2000, $report['cash']['expected']);

        // A difference needs a reason.
        $this->actingAs($cashier)->postJson(route('pos.sessions.close', $session), ['counted_cash' => '10500'])->assertUnprocessable()->assertJsonValidationErrors('reason');
        $this->actingAs($cashier)->postJson(route('pos.sessions.close', $session), ['counted_cash' => '10500', 'reason' => 'Short change'])
            ->assertOk()
            ->assertJsonPath('report.cash.difference', -500)
            ->assertJsonPath('report.cash.counted', 10500);

        $session->refresh();
        $this->assertSame('closed', $session->state);
        $this->assertSame(-500, $session->difference);
        $this->actingAs($manager)->get(route('admin.sessions.show', $session))->assertOk();
    }

    public function test_pin_approval_endpoint(): void
    {
        $cashier = User::factory()->create();
        User::factory()->role('manager')->withPin('4321')->create();

        $this->actingAs($cashier)->postJson(route('pos.pin.approve'), ['pin' => '0000', 'permission' => 'pos.refund'])->assertUnprocessable();
        $this->actingAs($cashier)->postJson(route('pos.pin.approve'), ['pin' => '4321', 'permission' => 'pos.refund'])->assertOk()->assertJsonStructure(['token', 'approver' => ['id', 'name']]);
    }

    public function test_wrong_pins_lock_pin_entry(): void
    {
        $cashier = User::factory()->create();
        User::factory()->role('manager')->withPin('4321')->create();

        foreach (range(1, 5) as $_) {
            $this->actingAs($cashier)->postJson(route('pos.pin.approve'), ['pin' => '9999', 'permission' => 'pos.refund']);
        }
        $this->actingAs($cashier)->postJson(route('pos.pin.approve'), ['pin' => '4321', 'permission' => 'pos.refund'])
            ->assertUnprocessable()->assertJsonValidationErrors('pin');
    }
}
