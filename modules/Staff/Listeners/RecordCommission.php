<?php

namespace Modules\Staff\Listeners;

use App\Core\Money\Money;
use Illuminate\Support\Facades\DB;
use Modules\Orders\Events\OrderPaid;
use Modules\Staff\Models\StaffProfile;

/** Keeps what the seller earns on a paid order (a refund takes it back), at the percent of that day. */
class RecordCommission
{
    public function handle(OrderPaid $event): void
    {
        $order = $event->order;
        $percent = (string) (StaffProfile::find($order->userId)?->commission_percent ?? '0');
        if ((float) $percent <= 0 || DB::table('staff_commissions')->where('order_id', $order->id)->exists()) {
            return;
        }
        $base = array_sum(array_map(fn ($l) => (int) $l['subtotal'], $order->lines));
        DB::table('staff_commissions')->insert([
            'order_id' => $order->id, 'user_id' => $order->userId,
            'local_date' => $order->orderedAt->setTimezone(config('pos.timezone', 'UTC'))->toDateString(),
            'base' => $base, 'percent' => $percent, 'amount' => Money::percent($base, $percent),
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }
}
