<?php

namespace Modules\Restaurant\Actions;

use App\Core\Money\Money;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Restaurant\Models\Ticket;
use Modules\Restaurant\Support\TicketProblem;

/**
 * Some of a bill goes to a new bill on the same table (to pay apart).
 * What the kitchen already has moves with the quantity.
 */
class SplitTicket
{
    /**
     * @param  array<string, string>  $take  line key => quantity to move
     * @param  int  $movedTotal  the moved lines' total as the device priced them
     */
    public function __invoke(Ticket $ticket, array $take, int $movedTotal, User $user): Ticket
    {
        if ($ticket->state !== 'open') {
            throw new TicketProblem('closed', __('This bill is already closed.'), 409);
        }

        return DB::transaction(function () use ($ticket, $take, $movedTotal, $user) {
            $keep = [];
            $moved = [];
            foreach ($ticket->lines as $line) {
                $qty = Money::fromMajor((string) $line['quantity'], 3);
                $out = min($qty, max(0, Money::fromMajor((string) ($take[$line['key']] ?? '0'), 3)));
                $sent = Money::fromMajor((string) ($line['sent'] ?? '0'), 3);
                if ($out > 0) {
                    $sentOut = min($sent, $out);
                    $moved[] = ['key' => (string) Str::uuid(), 'quantity' => $this->qty($out), 'sent' => $this->qty($sentOut)] + $line;
                    $line['quantity'] = $this->qty($qty - $out);
                    $line['sent'] = $this->qty($sent - $sentOut);
                }
                if (Money::fromMajor($line['quantity'], 3) > 0) {
                    $keep[] = $line;
                }
            }
            if (! $moved) {
                throw new TicketProblem('empty', __('Pick what moves to the new bill.'));
            }

            $count = Ticket::where('table_id', $ticket->table_id)->where('pos_config_id', $ticket->pos_config_id)->where('state', 'open')->count();
            $new = Ticket::create([
                'uuid' => (string) Str::uuid(),
                'pos_config_id' => $ticket->pos_config_id,
                'table_id' => $ticket->table_id,
                'label' => (string) ($count + 1),
                'guests' => 0,
                'waiter_id' => $user->id,
                'lines' => $moved,
                'total' => $movedTotal,
                'opened_at' => now(),
            ]);
            $ticket->update(['lines' => $keep, 'total' => max(0, $ticket->total - $movedTotal), 'version' => $ticket->version + 1]);

            return $new;
        });
    }

    private function qty(int $milli): string
    {
        return rtrim(rtrim(number_format($milli / 1000, 3, '.', ''), '0'), '.') ?: '0';
    }
}
