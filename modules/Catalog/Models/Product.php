<?php

namespace Modules\Catalog\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\Storage;
use Modules\Catalog\Data\ProductData;
use Modules\Catalog\Database\Factories\ProductFactory;

class Product extends Model
{
    use HasFactory, SoftDeletes;

    public const TYPES = ['stockable', 'consumable', 'service'];

    public const UOMS = ['unit', 'kg', 'g', 'l', 'm'];

    protected $fillable = ['parent_id', 'variant', 'name', 'name_alt', 'sku', 'category_id', 'type', 'uom', 'price', 'cost', 'image_path', 'color', 'is_active', 'pos_visible', 'available', 'weighable', 'sort'];

    protected function casts(): array
    {
        return [
            'price' => 'integer',
            'cost' => 'integer',
            'is_active' => 'boolean',
            'pos_visible' => 'boolean',
            'available' => 'boolean',
            'weighable' => 'boolean',
            'price_changed_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        // New and repriced products need new shelf labels.
        static::saving(function (Product $product) {
            if (! $product->exists || $product->isDirty('price')) {
                $product->price_changed_at = now();
            }
        });
    }

    protected static function newFactory(): ProductFactory
    {
        return ProductFactory::new();
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    public function variants(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id')->orderBy('sort')->orderBy('id');
    }

    public function barcodes(): HasMany
    {
        return $this->hasMany(ProductBarcode::class);
    }

    public function taxes(): BelongsToMany
    {
        return $this->belongsToMany(Tax::class)->orderBy('sequence');
    }

    public function scopeSellable(Builder $query): void
    {
        $query->where('is_active', true)->where('pos_visible', true);
    }

    public function imageUrl(): ?string
    {
        return $this->image_path ? Storage::disk('public')->url($this->image_path) : null;
    }

    public function toData(): ProductData
    {
        return new ProductData(
            id: $this->id,
            name: $this->name,
            nameAlt: $this->name_alt,
            sku: $this->sku,
            categoryId: $this->category_id,
            type: $this->type,
            uom: $this->uom,
            price: $this->price,
            cost: $this->cost,
            taxes: $this->taxes->where('is_active', true)->map->toData()->values()->all(),
            barcodes: $this->barcodes->map(fn ($b) => ['barcode' => $b->barcode, 'quantity' => (string) $b->quantity])->all(),
            imageUrl: $this->imageUrl(),
            color: $this->color,
            weighable: $this->weighable,
            available: $this->available ?? true,
            parentId: $this->parent_id,
            variant: $this->variant,
        );
    }
}
