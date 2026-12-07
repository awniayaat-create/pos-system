<?php

namespace Modules\Reservations\Tests\Feature;

use App\Models\Setting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Modules\Reservations\Models\Reservation;
use Tests\TestCase;

class ReservationsTest extends TestCase
{
    use RefreshDatabase;

    private function tables(): array
    {
        $floor = DB::table('restaurant_floors')->insertGetId(['name' => 'الصالة', 'created_at' => now(), 'updated_at' => now()]);
        $small = DB::table('restaurant_tables')->insertGetId(['floor_id' => $floor, 'name' => 'T1', 'seats' => 2, 'created_at' => now(), 'updated_at' => now()]);
        $big = DB::table('restaurant_tables')->insertGetId(['floor_id' => $floor, 'name' => 'T2', 'seats' => 8, 'created_at' => now(), 'updated_at' => now()]);

        return [$small, $big];
    }

    public function test_the_host_books_tables_without_double_booking(): void
    {
        config(['pos.timezone' => 'Asia/Baghdad']);
        [$small, $big] = $this->tables();
        $waiter = User::factory()->role('waiter')->create();
        $day = now('Asia/Baghdad')->addDay()->toDateString();

        $this->actingAs($waiter)->post(route('admin.reservations.store'), ['name' => 'أبو علي', 'phone' => '07701234567', 'party_size' => 6, 'date' => $day, 'time' => '20:00', 'table_id' => $big, 'occasion' => 'عيد ميلاد', 'deposit' => '25000'])
            ->assertSessionHasNoErrors();
        $r = Reservation::sole();
        $this->assertSame('17:00', $r->starts_at->utc()->format('H:i'));
        $this->assertSame(25000, $r->deposit);

        // 21:00 overlaps the 90-minute booking; 21:30 does not
        $this->actingAs($waiter)->post(route('admin.reservations.store'), ['name' => 'X', 'party_size' => 4, 'date' => $day, 'time' => '21:00', 'table_id' => $big])->assertSessionHasErrors('table_id');
        $this->actingAs($waiter)->post(route('admin.reservations.store'), ['name' => 'Y', 'party_size' => 4, 'date' => $day, 'time' => '21:30', 'table_id' => $big])->assertSessionHasNoErrors();

        $this->actingAs($waiter)->get(route('admin.reservations.index', ['date' => $day]))->assertOk()
            ->assertInertia(fn ($page) => $page->component('Reservations::Index', false)->has('reservations', 2)->has('tables', 2)->where('reservations.0.table', 'T2'));

        $res = $this->actingAs($waiter)->postJson(route('admin.reservations.status', $r), ['status' => 'confirmed'])->assertOk()->json();
        $this->assertStringStartsWith('https://wa.me/9647701234567', $res['whatsapp']);
        $this->actingAs($waiter)->postJson(route('admin.reservations.status', $r), ['status' => 'seated'])->assertOk();
        $this->actingAs($waiter)->postJson(route('admin.reservations.status', $r), ['status' => 'cancelled'])->assertStatus(422);
        $this->assertSame('seated', $r->refresh()->status);
    }

    public function test_customers_book_online_and_get_a_free_table_that_fits(): void
    {
        [$small, $big] = $this->tables();
        $day = now(config('pos.timezone'))->addDays(2)->toDateString();
        $this->get(route('reservations.book'))->assertNotFound();
        Setting::put('reservations.online', true);
        $this->get(route('reservations.book'))->assertOk();

        $this->post(route('reservations.book.store'), ['name' => 'Sara', 'phone' => '0780 111 2222', 'party_size' => 2, 'date' => $day, 'time' => '19:00'])->assertRedirect();
        $first = Reservation::sole();
        $this->assertSame([$small, 'online', 'booked'], [$first->table_id, $first->source, $first->status]);
        $this->post(route('reservations.book.store'), ['name' => 'Omar', 'phone' => '0780 333 4444', 'party_size' => 2, 'date' => $day, 'time' => '19:30']);
        $this->assertSame($big, Reservation::where('name', 'Omar')->value('table_id'));

        $this->get(route('reservations.status', $first->token))->assertOk()->assertInertia(fn ($page) => $page->where('booking.status', 'booked'));
        $this->post(route('reservations.cancel', $first->token));
        $this->assertSame('cancelled', $first->refresh()->status);
        $this->post(route('reservations.book.store'), ['name' => 'Big', 'phone' => '0780 555 6666', 'party_size' => 50, 'date' => $day, 'time' => '19:00'])->assertSessionHasErrors('party_size');
    }
}
