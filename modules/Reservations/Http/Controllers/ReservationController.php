<?php

namespace Modules\Reservations\Http\Controllers;

use App\Core\Money\Money;
use App\Http\Controllers\Controller;
use App\Models\Setting;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Reservations\Actions\ChangeReservationStatus;
use Modules\Reservations\Actions\SaveReservation;
use Modules\Reservations\Models\Reservation;
use Modules\Restaurant\Contracts\TableDirectory;

/** The day's bookings by table, and booking from the phone or the cashier screen. */
class ReservationController extends Controller
{
    public function __construct(private TableDirectory $tables) {}

    public function index(Request $request): Response
    {
        $tz = config('pos.timezone', 'UTC');
        $day = CarbonImmutable::parse($request->query('date', now($tz)->toDateString()), $tz)->startOfDay();
        $tables = collect($this->tables->tables())->keyBy('id')->all();
        $list = Reservation::whereBetween('starts_at', [$day->utc(), $day->endOfDay()->utc()])->orderBy('starts_at')->get();

        return Inertia::render('Reservations::Index', [
            'date' => $day->toDateString(),
            'tables' => array_values($tables),
            'reservations' => $list->map->toRow($tables),
            'upcoming' => Reservation::whereIn('status', ['booked', 'confirmed'])->where('starts_at', '>', $day->endOfDay()->utc())
                ->selectRaw('COUNT(*) n, SUM(party_size) guests')->first()?->only(['n', 'guests']),
            'duration' => (int) Setting::get('reservations.duration', 90),
            'bookUrl' => Setting::get('reservations.online', false) ? route('reservations.book') : null,
        ]);
    }

    public function store(Request $request, SaveReservation $save): RedirectResponse|JsonResponse
    {
        $r = $save(null, $this->validated($request), $request->user()->id);

        return $request->wantsJson() ? response()->json(['reservation' => $r->toRow()], 201) : back()->with('success', __('Booking saved.'));
    }

    public function update(Request $request, Reservation $reservation, SaveReservation $save): RedirectResponse
    {
        $save($reservation, $this->validated($request), $request->user()->id);

        return back()->with('success', __('Booking saved.'));
    }

    public function status(Request $request, Reservation $reservation, ChangeReservationStatus $change): RedirectResponse|JsonResponse
    {
        $status = $request->validate(['status' => ['required', Rule::in(['confirmed', 'seated', 'completed', 'cancelled', 'no_show'])]])['status'];
        $link = $change($reservation, $status, $request->user()->id);

        return $request->wantsJson() ? response()->json(['status' => $status, 'whatsapp' => $link])
            : back()->with('success', __('Saved.'))->with('whatsapp', $link);
    }

    private function validated(Request $request): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'phone' => ['nullable', 'string', 'max:30'],
            'party_size' => ['required', 'integer', 'min:1', 'max:500'],
            'date' => ['required', 'date_format:Y-m-d'],
            'time' => ['required', 'date_format:H:i'],
            'duration' => ['nullable', 'integer', 'min:15', 'max:720'],
            'table_id' => ['nullable', 'integer', Rule::in(array_column($this->tables->tables(), 'id'))],
            'source' => ['nullable', Rule::in(['phone', 'walk_in', 'whatsapp'])],
            'occasion' => ['nullable', 'string', 'max:60'],
            'deposit' => ['nullable', 'numeric', 'min:0'],
            'note' => ['nullable', 'string', 'max:300'],
        ]);
        $data['deposit'] = Money::fromMajor((string) ($data['deposit'] ?? '0'));

        return $data;
    }
}
