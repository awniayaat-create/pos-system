<?php

namespace Modules\Restaurant\Actions;

use App\Models\User;
use Modules\Catalog\Contracts\ProductCatalog;
use Modules\Restaurant\Models\KitchenTicket;
use Modules\Restaurant\Models\Station;
use Modules\Restaurant\Models\Ticket;

/**
 * Sends what the kitchen has not seen yet (and what was taken back) to the
 * stations, by product category: one kitchen ticket per station. Called inside
 * the SaveTicket transaction.
 */
class SendToKitchen
{
    public function __construct(private ProductCatalog $catalog) {}

    /**
     * @param  list<array{product_id: int, name: string, options: array, quantity: float}>  $voids
     * @return list<array> the kitchen tickets made, for printing
     */
    public function __invoke(Ticket $ticket, User $user, array $voids = [], bool $sendNew = true): array
    {
        $lines = $ticket->lines;
        $items = [];
        if ($sendNew) {
            foreach ($lines as $i => $line) {
                $delta = (float) $line['quantity'] - (float) ($line['sent'] ?? 0);
                if ($delta > 0) {
                    $items[] = ['product_id' => $line['product_id'], 'name' => $line['name'], 'quantity' => $delta, 'options' => array_column($line['options'] ?? [], 'name'), 'note' => $line['note'] ?? '', 'course' => $line['course'] ?? 1, 'void' => false, 'done' => false];
                    $lines[$i]['sent'] = (string) $line['quantity'];
                }
            }
        }
        foreach ($voids as $void) {
            $items[] = ['product_id' => $void['product_id'], 'name' => $void['name'], 'quantity' => -$void['quantity'], 'options' => array_column($void['options'] ?? [], 'name'), 'note' => '', 'course' => 1, 'void' => true, 'done' => false];
        }
        if (! $items) {
            return [];
        }
        $ticket->update(['lines' => $lines]);

        $stations = Station::where('is_active', true)->orderBy('id')->get();
        $products = $this->catalog->findMany(array_values(array_unique(array_column($items, 'product_id'))));
        $byStation = [];
        foreach ($items as $item) {
            $category = $products[$item['product_id']]->categoryId ?? null;
            $station = $stations->first(fn (Station $s) => $category && in_array($category, array_map('intval', $s->category_ids ?? []), true))
                ?? $stations->first(fn (Station $s) => empty($s->category_ids));
            unset($item['product_id']);
            $byStation[$station?->id ?? 0][] = $item;
        }

        $number = KitchenTicket::whereDate('created_at', now()->toDateString())->count();
        $made = [];
        foreach ($byStation as $stationId => $stationItems) {
            $made[] = KitchenTicket::create([
                'restaurant_ticket_id' => $ticket->id,
                'station_id' => $stationId ?: null,
                'number' => ++$number,
                'table_name' => $ticket->loadMissing('diningTable')->displayName(),
                'waiter_name' => $user->name,
                'items' => $stationItems,
            ])->load('station', 'ticket')->toKds();
        }

        return $made;
    }
}
