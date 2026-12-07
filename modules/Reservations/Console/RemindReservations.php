<?php

namespace Modules\Reservations\Console;

use App\Models\Setting;
use Illuminate\Console\Command;
use Modules\Messaging\Contracts\MessageSender;
use Modules\Reservations\Models\Reservation;

/** A WhatsApp reminder a few hours before each booking (only when messages can go by themselves). */
class RemindReservations extends Command
{
    protected $signature = 'reservations:remind';

    protected $description = 'Send WhatsApp reminders for upcoming table bookings';

    public function handle(MessageSender $sender): int
    {
        $hours = (int) Setting::get('reservations.remind_hours', 3);
        if ($hours <= 0 || ! $sender->automatic()) {
            return self::SUCCESS;
        }
        $sent = 0;
        $due = Reservation::whereIn('status', ['booked', 'confirmed'])->whereNull('reminded_at')->whereNotNull('phone')
            ->whereBetween('starts_at', [now(), now()->addHours($hours)])->get();
        foreach ($due as $r) {
            $local = $r->starts_at->setTimezone(config('pos.timezone', 'UTC'));
            $result = $sender->send($r->phone, __(':shop: a reminder of your table for :n today at :time. See you soon!', [
                'shop' => $sender->shop(), 'n' => $r->party_size, 'time' => $local->format('H:i'),
            ]), 'reservation_reminder');
            if ($result['ok'] && $result['channel'] !== 'link') { // a wa.me link is not a sent message
                $r->update(['reminded_at' => now()]);
                $sent++;
            }
        }
        $this->info("Reminded {$sent}");

        return self::SUCCESS;
    }
}
