<?php

namespace Modules\Staff\Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Modules\Staff\Models\AttendanceEntry;
use Modules\Staff\Models\StaffProfile;
use Tests\Support\PosFixtures;
use Tests\TestCase;

class StaffTest extends TestCase
{
    use PosFixtures, RefreshDatabase;

    public function test_staff_clock_in_and_out_with_their_pin_at_the_register(): void
    {
        $cashier = User::factory()->role('cashier')->create();
        $waiter = User::factory()->role('waiter')->withPin('4321')->create();

        $this->travelTo(now()->setTime(8, 0));
        $this->actingAs($cashier)->postJson(route('pos.attendance.clock'), ['pin' => '4321'])
            ->assertOk()->assertJsonPath('state', 'in')->assertJsonPath('user.id', $waiter->id);

        $this->travelTo(now()->setTime(16, 30));
        $this->actingAs($cashier)->postJson(route('pos.attendance.clock'), ['pin' => '4321'])
            ->assertOk()->assertJsonPath('state', 'out');

        $entry = AttendanceEntry::sole();
        $this->assertSame($waiter->id, $entry->user_id);
        $this->assertSame(510, $entry->workedMinutes());

        $this->actingAs($cashier)->postJson(route('pos.attendance.clock'), ['pin' => '0000'])->assertStatus(422);
    }

    public function test_the_seller_earns_the_commission_percent_on_paid_orders(): void
    {
        $cashier = User::factory()->role('cashier')->create();
        StaffProfile::create(['user_id' => $cashier->id, 'commission_percent' => '2.5', 'monthly_salary' => 0]);
        $session = $this->openSession($cashier);
        $product = $this->product(10000);

        $sale = $this->orderPayload($session, [$this->line($product, '2')]);
        $this->actingAs($cashier)->postJson(route('pos.orders.sync'), ['orders' => [$sale, $sale]])->assertOk();

        $row = DB::table('staff_commissions')->sole();
        $this->assertSame(20000, (int) $row->base);
        $this->assertSame(500, (int) $row->amount);
        $this->assertSame($cashier->id, (int) $row->user_id);

        $owner = User::factory()->owner()->create();
        $this->actingAs($owner)->get(route('admin.staff.index'))->assertOk()
            ->assertInertia(fn ($page) => $page->component('Staff::Index', false)
                ->where('staff', fn ($staff) => collect($staff)->firstWhere('id', $cashier->id)['commission'] === 500));
    }

    public function test_managers_set_profiles_and_correct_attendance(): void
    {
        $owner = User::factory()->owner()->create();
        $waiter = User::factory()->role('waiter')->create();

        $this->actingAs($owner)->put(route('admin.staff.update', $waiter), ['commission_percent' => '3', 'monthly_salary' => '750000', 'phone' => '07701234567'])
            ->assertSessionHasNoErrors();
        $profile = StaffProfile::find($waiter->id);
        $this->assertSame(3.0, (float) $profile->commission_percent);
        $this->assertSame(750000, (int) $profile->monthly_salary); // IQD has no minor unit

        $day = now()->toDateString();
        $this->actingAs($owner)->post(route('admin.staff.attendance.store'), [
            'user_id' => $waiter->id, 'clock_in_at' => "$day 09:00", 'clock_out_at' => "$day 17:00", 'note' => 'forgot to clock',
        ])->assertSessionHasNoErrors();
        $entry = AttendanceEntry::sole();
        $this->assertSame(480, $entry->workedMinutes());

        $this->actingAs($owner)->get(route('admin.staff.attendance'))->assertOk()
            ->assertInertia(fn ($page) => $page->component('Staff::Attendance', false)->has('entries', 1)->where('totals.0.minutes', 480));

        $this->actingAs($owner)->delete(route('admin.staff.attendance.destroy', $entry))->assertSessionHasNoErrors();
        $this->assertSame(0, AttendanceEntry::count());

        $this->actingAs(User::factory()->role('cashier')->create())->get(route('admin.staff.index'))->assertForbidden();
    }
}
