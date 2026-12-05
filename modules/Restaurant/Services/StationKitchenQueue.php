<?php

namespace Modules\Restaurant\Services;

use Modules\Orders\Contracts\KitchenQueue;
use Modules\Restaurant\Actions\SendToKitchen;

/** Orders without a table (delivery, phone) go to the same stations and kitchen display. */
class StationKitchenQueue implements KitchenQueue
{
    public function __construct(private SendToKitchen $send) {}

    public function send(string $label, array $items, string $reference, ?string $by = null): array
    {
        $items = array_values(array_filter(array_map(fn (array $i) => [
            'product_id' => (int) $i['product_id'],
            'name' => (string) $i['name'],
            'quantity' => (float) $i['quantity'],
            'options' => array_values($i['options'] ?? []),
            'note' => (string) ($i['note'] ?? ''),
            'course' => 1,
            'void' => (float) $i['quantity'] < 0,
            'done' => false,
        ], $items), fn ($i) => $i['quantity'] != 0));

        return $items ? $this->send->toStations($items, $label, $by, null, $reference) : [];
    }
}
