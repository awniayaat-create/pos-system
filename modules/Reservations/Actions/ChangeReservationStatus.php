<?php

namespace Modules\Reservations\Actions;

use App\Core\Audit\Audit;
use Illuminate\Validation\ValidationException;
use Modules\Messaging\Contracts\MessageSender;
use Modules\Reservations\Models\Reservation;

/** Confirm (and tell the customer on WhatsApp), seat, finish, cancel or mark a no-show. */
class ChangeReservationStatus
{
    private const FROM = [
        'confirmed' => ['booked'],
        'seated' => ['booked', 'confirmed'],
        'completed' => ['seated'],
        'cancelled' => ['booked', 'confirmed'],
        'no_show' => ['booked', 'confirmed'],
    ];

    public function __construct(private MessageSender $sender) {}

    /** @return ?string a wa.me link when the message could not go by itself */
    public function __invoke(Reservation $reservation, string $status, ?int $userId): ?string
    {
        if (! in_array($reservation->status, self::FROM[$status] ?? [], true)) {
            throw ValidationException::withMessages(['status' => __('This booking cannot move to that state.')]);
        }
        $reservation->update(['status' => $status]);
        Audit::log('reservation.'.$status, $reservation, ['name' => $reservation->name], $userId);

        if (in_array($status, ['confirmed', 'cancelled'], true) && $reservation->phone) {
            $local = $reservation->starts_at->setTimezone(config('pos.timezone', 'UTC'));
            $text = $status === 'confirmed'
                ? __(':shop: your table for :n is confirmed on :date at :time. Welcome!', ['shop' => $this->sender->shop(), 'n' => $reservation->party_size, 'date' => $local->toDateString(), 'time' => $local->format('H:i')])
                : __(':shop: your booking on :date at :time is cancelled.', ['shop' => $this->sender->shop(), 'date' => $local->toDateString(), 'time' => $local->format('H:i')]);
            $sent = $this->sender->send($reservation->phone, $text, 'reservation', null, $userId);

            return $sent['ok'] && $sent['channel'] !== 'link' ? null : $sent['link'];
        }

        return null;
    }
}
