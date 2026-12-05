<?php

namespace Modules\Restaurant\Actions;

use App\Models\User;
use Modules\Restaurant\Models\Ticket;

/** A bill nobody will pay: its lines are taken back (sent ones need the same approval as a void). */
class CancelTicket
{
    public function __construct(private SaveTicket $save) {}

    /** @return list<array> kitchen void tickets */
    public function __invoke(Ticket $ticket, User $user, ?string $approvalToken = null): array
    {
        $result = ($this->save)($ticket->uuid, ['config_id' => $ticket->pos_config_id, 'lines' => [], 'total' => 0, 'approval_token' => $approvalToken], $user);
        $result['ticket']->update(['state' => 'cancelled', 'closed_at' => now()]);

        return $result['kitchen'];
    }
}
