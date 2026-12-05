<?php

namespace Modules\Catalog\Contracts;

/**
 * The catalog as a portable snapshot, so a head office can hand it to its branches.
 * Products are matched by SKU, categories and taxes by name, never by local ids.
 */
interface CatalogExchange
{
    /**
     * Every product that has a SKU (switched-off and deleted ones too, as inactive),
     * with its category, taxes and barcodes, plus all categories and taxes.
     *
     * @return array{version: int, categories: list<array>, taxes: list<array>, products: list<array>}
     */
    public function export(): array;

    /**
     * Creates or updates categories, taxes and products from a snapshot.
     * With $prices false, products that exist already keep their local price.
     *
     * @return array{categories: int, taxes: int, created: int, updated: int}
     */
    public function import(array $snapshot, bool $prices = true): array;
}
