<?php

namespace Modules\Orders\Services;

use Modules\Orders\Contracts\KitchenQueue;

class NoKitchenQueue implements KitchenQueue
{
    public function send(string $label, array $items, string $reference, ?string $by = null): array
    {
        return [];
    }
}
