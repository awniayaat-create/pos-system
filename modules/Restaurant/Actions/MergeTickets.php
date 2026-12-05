<?php

namespace Modules\Restaurant\Actions;

use App\Core\Audit\Audit;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Modules\Restaurant\Models\Ticket;
use Modules\Restaurant\Support\TicketProblem;

/** Two bills become one: the lines (and what the kitchen has) move to the target. */
class MergeTickets
{
    public function __invoke(Ticket $source, Ticket $target, User $user): Ticket
    {
        if ($source->state !== 'open' || $target->state !== 'open' || $source->is($target)) {
            throw new TicketProblem('closed', __('Only two different open bills can be merged.'), 409);
        }

        return DB::transaction(function () use ($source, $target, $user) {
            $target->update([
                'lines' => array_merge($target->lines ?? [], $source->lines ?? []),
                'total' => $target->total + $source->total,
                'guests' => $target->guests + $source->guests,
                'version' => $target->version + 1,
            ]);
            $source->kitchenTickets()->update(['restaurant_ticket_id' => $target->id]);
            $source->update(['state' => 'cancelled', 'lines' => [], 'total' => 0, 'closed_at' => now(), 'version' => $source->version + 1]);
            Audit::log('restaurant.merged', $target, ['from' => $source->uuid], $user->id);

            return $target;
        });
    }
}
