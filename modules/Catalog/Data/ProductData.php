<?php

namespace Modules\Catalog\Data;

/** A product as other modules see it (they never touch the Product model). */
final class ProductData
{
    /**
     * @param  list<TaxData>  $taxes
     * @param  list<array{barcode: string, quantity: string}>  $barcodes
     */
    public function __construct(
        public readonly int $id,
        public readonly string $name,
        public readonly ?string $nameAlt,
        public readonly ?string $sku,
        public readonly ?int $categoryId,
        public readonly string $type,
        public readonly string $uom,
        public readonly int $price,
        public readonly int $cost,
        public readonly array $taxes,
        public readonly array $barcodes = [],
        public readonly ?string $imageUrl = null,
        public readonly ?string $color = null,
        public readonly bool $weighable = false,
        public readonly bool $available = true,
        public readonly ?int $parentId = null,
        public readonly ?string $variant = null,
    ) {}

    public function tracksStock(): bool
    {
        return $this->type === 'stockable';
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'name_alt' => $this->nameAlt,
            'sku' => $this->sku,
            'category_id' => $this->categoryId,
            'type' => $this->type,
            'uom' => $this->uom,
            'price' => $this->price,
            'taxes' => array_map(fn (TaxData $t) => $t->toArray(), $this->taxes),
            'barcodes' => $this->barcodes,
            'image' => $this->imageUrl,
            'color' => $this->color,
            'weighable' => $this->weighable,
            'available' => $this->available,
            'parent_id' => $this->parentId,
            'variant' => $this->variant,
        ];
    }
}
