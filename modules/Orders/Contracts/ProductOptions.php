<?php

namespace Modules\Orders\Contracts;

/** Options picked on a line (size, extras): what they add to the price. The Restaurant module answers. */
interface ProductOptions
{
    /**
     * @param  list<int>  $optionIds
     * @return array{extra: int, options: list<array{id: int, name: string, price: int}>}|null null when an option does not belong to the product
     */
    public function resolve(int $productId, array $optionIds): ?array;

    /**
     * Every group and which products use it, for menus outside the cashier screen.
     *
     * @return array{groups: array<int, array{id: int, name: string, min: int, max: int, options: list<array{id: int, name: string, price: int}>}>, products: array<int, list<int>>} groups keyed by id
     */
    public function all(): array;
}
