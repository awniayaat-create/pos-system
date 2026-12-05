<?php

namespace Modules\Catalog\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\Catalog\Models\Product;

/** @extends Factory<Product> */
class ProductFactory extends Factory
{
    protected $model = Product::class;

    public function definition(): array
    {
        return [
            'name' => ucfirst(fake()->unique()->words(2, true)),
            'type' => 'stockable',
            'uom' => 'unit',
            'price' => fake()->numberBetween(1, 200) * 250,
            'cost' => 0,
            'is_active' => true,
            'pos_visible' => true,
        ];
    }

    public function service(): static
    {
        return $this->state(['type' => 'service']);
    }
}
