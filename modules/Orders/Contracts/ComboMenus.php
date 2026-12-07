<?php

namespace Modules\Orders\Contracts;

/**
 * Combos ("meal = sandwich + fries + drink"): the cashier picks one item per
 * group and the order records the items as lines sharing the combo's price.
 * The Combos module answers.
 */
interface ComboMenus
{
    /**
     * The items picked for a combo product: which product each is, and what
     * they add to the combo's price. Null when the picks do not make the combo
     * (an item of another combo, a group left out, two picks in one group).
     *
     * @param  list<int>  $itemIds
     * @return array{name: string, extra: int, products: array<int, int>}|null products: item id => product id
     */
    public function resolve(int $comboProductId, array $itemIds): ?array;
}
