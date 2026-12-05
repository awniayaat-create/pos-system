<?php

namespace Modules\Restaurant\Actions;

use App\Core\Audit\Audit;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Modules\Restaurant\Models\Table;
use Modules\Restaurant\Models\Ticket;
use Modules\Restaurant\Support\TicketProblem;

/** Guests change tables: the bill goes with them. */
class MoveTicket
{
    public function __invoke(Ticket $ticket, ?int $tableId, User $user): Ticket
    {
        if ($ticket->state !== 'open') {
            throw new TicketProblem('closed', __('This bill is already closed.'), 409);
        }
        if ($tableId && ! Table::whereKey($tableId)->exists()) {
            throw new TicketProblem('table', __('Unknown table.'));
        }

        return DB::transaction(function () use ($ticket, $tableId, $user) {
            $from = $ticket->table_id;
            $ticket->update(['table_id' => $tableId, 'version' => $ticket->version + 1]);
            $ticket->kitchenTickets()->whereIn('state', ['new', 'ready'])->update(['table_name' => $ticket->load('diningTable')->displayName()]);
            Audit::log('restaurant.moved', $ticket, ['from' => $from, 'to' => $tableId], $user->id);

            return $ticket;
        });
    }
}
