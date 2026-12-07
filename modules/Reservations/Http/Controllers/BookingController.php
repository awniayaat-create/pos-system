<?php

namespace Modules\Reservations\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Setting;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Reservations\Actions\SaveReservation;
use Modules\Reservations\Models\Reservation;

/** The public booking page (/book): the customer asks, the restaurant confirms. */
class BookingController extends Controller
{
    public function show(): Response
    {
        abort_unless(Setting::get('reservations.online', false), 404);

        return Inertia::render('Reservations::Book', [
            'shop' => Setting::get('company.name') ?: config('app.name'),
            'maxParty' => (int) Setting::get('reservations.max_party', 20),
            'today' => now(config('pos.timezone', 'UTC'))->toDateString(),
        ]);
    }

    public function store(Request $request, SaveReservation $save): RedirectResponse
    {
        abort_unless(Setting::get('reservations.online', false), 404);
        $tz = config('pos.timezone', 'UTC');
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'phone' => ['required', 'string', 'regex:/^[0-9+ ]{7,20}$/'],
            'party_size' => ['required', 'integer', 'min:1', 'max:'.(int) Setting::get('reservations.max_party', 20)],
            'date' => ['required', 'date_format:Y-m-d', 'after_or_equal:'.now($tz)->toDateString(), 'before:'.now($tz)->addDays(60)->toDateString()],
            'time' => ['required', 'date_format:H:i'],
            'occasion' => ['nullable', 'string', 'max:60'],
            'note' => ['nullable', 'string', 'max:300'],
        ]);
        if (CarbonImmutable::parse($data['date'].' '.$data['time'], $tz)->isPast()) {
            return back()->withErrors(['time' => __('Choose a time that has not passed.')]);
        }
        $r = $save(null, $data + ['source' => 'online', 'auto_table' => true], null);

        return redirect()->route('reservations.status', $r->token);
    }

    public function status(string $token): Response
    {
        $r = Reservation::where('token', $token)->firstOrFail();

        return Inertia::render('Reservations::Book', [
            'shop' => Setting::get('company.name') ?: config('app.name'),
            'booking' => $r->toRow() + ['token' => $r->token],
        ]);
    }

    public function cancel(string $token): RedirectResponse
    {
        $r = Reservation::where('token', $token)->whereIn('status', ['booked', 'confirmed'])->firstOrFail();
        $r->update(['status' => 'cancelled']);

        return back();
    }
}
