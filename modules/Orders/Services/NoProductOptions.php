<?php

namespace Modules\Orders\Services;

use Modules\Orders\Contracts\ProductOptions;

/** Without a module that defines options, a line has none. */
class NoProductOptions implements ProductOptions
{
    public function resolve(int $productId, array $optionIds): ?array
    {
        return $optionIds === [] ? ['extra' => 0, 'options' => []] : null;
    }

    public function all(): array
    {
        return ['groups' => [], 'products' => []];
    }
}
