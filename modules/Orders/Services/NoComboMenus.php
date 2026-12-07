<?php

namespace Modules\Orders\Services;

use Modules\Orders\Contracts\ComboMenus;

/** Without the Combos module no product is a combo. */
class NoComboMenus implements ComboMenus
{
    public function resolve(int $comboProductId, array $itemIds): ?array
    {
        return null;
    }
}
