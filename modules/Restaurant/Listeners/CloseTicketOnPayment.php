<?php

namespace Modules\Restaurant\Listeners;

use Illuminate\Support\Facades\DB;
use Modules\Orders\Events\OrderPaid;
use Modules\Restaurant\Models\Ticket;

/** A table's bill was paid (the order carries the ticket's uuid): the table is free again. */
class CloseTicketOnPayment
{
    public function handle(OrderPaid $event): void
    {
        if (! $event->order->clientUuid || $event->order->isRefund) {
            return;
        }
        Ticket::where('uuid', $event->order->clientUuid)->where('state', 'open')->update([
            'state' => 'paid', 'order_id' => $event->order->id, 'closed_at' => now(), 'version' => DB::raw('version + 1'),
        ]);
    }
}
