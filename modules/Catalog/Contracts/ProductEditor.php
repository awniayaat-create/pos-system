<?php

namespace Modules\Catalog\Contracts;

/** Other modules put products in the catalog through this (sellers' menus, once the management approved them). */
interface ProductEditor
{
    /** @return int the category's id */
    public function saveCategory(?int $id, string $name, ?int $parentId = null): int;

    /**
     * Creates a product or changes one. With sizes each is a product of its own under it, matched by name;
     * sizes left out are deleted. "image_path" (public disk) replaces the photo; without the key it stays.
     *
     * @param  array{name: string, price: int, category_id: int, sizes?: list<array{name: string, price: int}>, image_path?: ?string}  $data
     */
    public function saveProduct(?int $id, array $data): int;

    /** Off every menu; past orders keep it. */
    public function deleteProduct(int $id): void;
}
