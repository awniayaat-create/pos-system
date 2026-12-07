<?php

namespace Modules\Catalog\Contracts;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Modules\Catalog\Data\ProductData;

/** How other modules read products. */
interface ProductCatalog
{
    public function find(int $id): ?ProductData;

    /**
     * @param  list<int>  $ids
     * @return array<int, ProductData> keyed by id (deleted products included, for history)
     */
    public function findMany(array $ids): array;

    /** Everything the cashier screen needs: sellable products, categories, taxes. */
    public function posCatalog(): array;

    /** A number that grows whenever anything the cashier screen shows changes. */
    public function version(): int;

    /**
     * What changed since a version: products to add or replace, ids to drop,
     * and the full categories and taxes when those changed.
     *
     * @return array{version: int, full: bool, products: list<array>, removed: list<int>, categories: ?list<array>, taxes: ?list<array>}
     */
    public function changesSince(int $version): array;

    /**
     * Active products matching a search (name, SKU or barcode), one page.
     *
     * @return LengthAwarePaginator<int, ProductData>
     */
    public function paginate(?string $search = null, ?int $categoryId = null, int $perPage = 30, bool $stockableOnly = false);

    /** A new selling price set by another module (prices kept in dollars follow the day's rate). */
    public function setPrice(int $productId, int $price, string $reason): void;

    /**
     * @param  list<string>  $skus
     * @return array<string, ProductData> active products keyed by SKU
     */
    public function findBySkus(array $skus): array;

    /** Sold out ("86") or back in, everywhere the product is sold. */
    public function setAvailable(int $productId, bool $available, ?int $userId = null): void;

    /** Inventory keeps the average cost up to date (AVCO). */
    public function setCost(int $productId, int $cost): void;

    /** @return array<int, string> every category's name by id (reports, filters). */
    public function categoryNames(): array;

    /** A product (and quantity) for a scanned barcode, including scale barcodes. */
    public function lookupBarcode(string $barcode): ?array;

    /**
     * Active products whose selling price changed (or that were added) since a moment: shelf labels to reprint.
     *
     * @return list<ProductData>
     */
    public function priceChangedSince(\DateTimeInterface $since): array;

    /** Gives a product one more barcode. False when another product already has it. */
    public function addBarcode(int $productId, string $barcode): bool;
}
