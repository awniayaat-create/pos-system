<?php

namespace Modules\Restaurant\Actions;

use App\Core\Audit\Audit;
use App\Core\Permissions\Approvals;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Modules\Restaurant\Models\Table;
use Modules\Restaurant\Models\Ticket;
use Modules\Restaurant\Support\TicketProblem;

/**
 * Creates or updates a table's ticket. The server keeps what was sent to the
 * kitchen: taking back a line the kitchen already has needs restaurant.void_sent
 * (or a manager's PIN), and is sent to the kitchen as a void.
 */
class SaveTicket
{
    public function __construct(private Approvals $approvals, private SendToKitchen $send) {}

    /**
     * @param  array{config_id: int, table_id?: ?int, label?: ?string, guests?: int, lines: list<array>, total?: int, version?: ?int, approval_token?: ?string}  $data
     * @return array{ticket: Ticket, kitchen: list<array>}
     */
    public function __invoke(string $uuid, array $data, User $user, bool $sendToKitchen = false): array
    {
        return DB::transaction(function () use ($uuid, $data, $user, $sendToKitchen) {
            $ticket = Ticket::where('uuid', $uuid)->lockForUpdate()->first();
            if ($ticket && $ticket->state !== 'open') {
                throw new TicketProblem('closed', __('This bill is already closed.'), 409, $ticket->toPos());
            }
            if ($ticket && isset($data['version']) && (int) $data['version'] !== $ticket->version) {
                throw new TicketProblem('conflict', __('Someone else changed this bill. It was reloaded.'), 409, $ticket->toPos());
            }
            if (! $ticket && ! empty($data['table_id']) && ! Table::whereKey($data['table_id'])->exists()) {
                throw new TicketProblem('table', __('Unknown table.'));
            }

            $sent = [];
            foreach ($ticket?->lines ?? [] as $line) {
                $sent[$line['key']] = (string) ($line['sent'] ?? '0');
            }
            $lines = [];
            $voids = [];
            foreach ($data['lines'] as $line) {
                $wasSent = $sent[$line['key']] ?? '0';
                unset($sent[$line['key']]);
                if ((float) $line['quantity'] < (float) $wasSent) {
                    $voids[] = ['product_id' => (int) $line['product_id'], 'name' => $line['name'], 'options' => $line['options'] ?? [], 'quantity' => (float) $wasSent - (float) $line['quantity']];
                }
                $lines[] = [
                    'key' => (string) $line['key'],
                    'product_id' => (int) $line['product_id'],
                    'name' => (string) $line['name'],
                    'quantity' => (string) $line['quantity'],
                    'unit_price' => (int) $line['unit_price'],
                    'options' => array_values(array_map(fn ($o) => ['id' => (int) $o['id'], 'name' => (string) $o['name'], 'price' => (int) $o['price']], $line['options'] ?? [])),
                    'note' => (string) ($line['note'] ?? ''),
                    'discount_percent' => (string) ($line['discount_percent'] ?? '0'),
                    'sent' => $wasSent,
                    'course' => (int) ($line['course'] ?? 1),
                ];
            }
            foreach ($sent as $key => $qty) {
                if ((float) $qty > 0) {
                    $old = collect($ticket->lines)->firstWhere('key', $key);
                    $voids[] = ['product_id' => (int) ($old['product_id'] ?? 0), 'name' => $old['name'] ?? '?', 'options' => $old['options'] ?? [], 'quantity' => (float) $qty];
                }
            }

            $approver = null;
            if ($voids && ! $user->hasPermission('restaurant.void_sent')) {
                $approver = $this->approvals->approverFromToken($data['approval_token'] ?? null, 'restaurant.void_sent')
                    ?? throw new TicketProblem('void_not_allowed', __('The kitchen already has these items: a manager must approve.'), 403);
            }

            $ticket ??= new Ticket([
                'uuid' => $uuid,
                'pos_config_id' => (int) $data['config_id'],
                'table_id' => $data['table_id'] ?? null,
                'waiter_id' => $user->id,
                'opened_at' => now(),
                'version' => 0,
            ]);
            $ticket->fill([
                'label' => $data['label'] ?? $ticket->label,
                'guests' => (int) ($data['guests'] ?? $ticket->guests),
                'lines' => $lines,
                'total' => (int) ($data['total'] ?? 0),
                'version' => $ticket->version + 1,
            ])->save();

            if ($voids) {
                Audit::log('restaurant.voided_sent', $ticket, ['items' => $voids], $user->id, $approver?->id);
            }

            $kitchen = [];
            if ($sendToKitchen || $voids) {
                $kitchen = ($this->send)($ticket, $user, $voids, $sendToKitchen);
            }

            return ['ticket' => $ticket->refresh(), 'kitchen' => $kitchen];
        });
    }
}
