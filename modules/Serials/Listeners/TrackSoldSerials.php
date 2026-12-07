<?php

namespace Modules\Serials\Listeners;

use App\Core\Audit\Audit;
use Illuminate\Support\Facades\DB;
use Modules\Orders\Events\OrderPaid;
use Modules\Serials\Models\SerialNumber;
use Modules\Serials\Models\SerialProduct;

/**
 * A sold unit's serial is marked sold, with its order, customer and warranty end; a refund marks it returned
 * (back in stock). A serial the shop never received is added on the spot: many shops type the IMEI only at the sale.
 */
class TrackSoldSerials
{
    public function handle(OrderPaid $event): void
    {
        $order = $event->order;
        $lines = array_filter($order->lines, fn ($l) => ! empty($l['serials']));
        if (! $lines) {
            return;
        }
        $tz = config('pos.timezone', 'UTC');
        $months = SerialProduct::whereIn('product_id', array_column($lines, 'product_id'))->pluck('warranty_months', 'product_id');

        DB::transaction(function () use ($order, $lines, $months, $tz) {
            foreach ($lines as $line) {
                foreach ($line['serials'] as $serial) {
                    $unit = SerialNumber::firstOrNew(['product_id' => $line['product_id'], 'serial' => $serial]);
                    if ($order->isRefund) {
                        $unit->fill(['status' => 'returned', 'warranty_until' => null])->save();
                        Audit::log('serial.returned', $unit, ['serial' => $serial, 'order' => $order->number], $order->userId);

                        continue;
                    }
                    if ($unit->exists && $unit->status === 'sold') {
                        Audit::log('serial.sold_twice', $unit, ['serial' => $serial, 'before' => $unit->order_number, 'now' => $order->number], $order->userId);
                    }
                    $month = (int) ($months[$line['product_id']] ?? 0);
                    $unit->fill([
                        'status' => 'sold', 'order_id' => $order->id, 'order_number' => $order->number, 'customer_id' => $order->customerId,
                        'sold_at' => $order->orderedAt,
                        'warranty_until' => $month > 0 ? $order->orderedAt->setTimezone($tz)->addMonthsNoOverflow($month)->toDateString() : null,
                    ])->save();
                }
            }
        });
    }
}
