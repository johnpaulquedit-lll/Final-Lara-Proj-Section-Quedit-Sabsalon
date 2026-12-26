<?php

namespace Database\Factories;

use App\Models\Brand;
use App\Models\Category;
use App\Models\Product;
use App\Models\Unit;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Product>
 */
class ProductFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'brand_id' => Brand::factory(),
            'category_id' => Category::factory(),
            'unit_id' => Unit::factory(),
            'sku' => strtoupper(fake()->unique()->bothify('???-#####')),
            'name' => fake()->words(3, true),
            'model' => fake()->bothify('??-###'),
            'selling_price' => fake()->randomFloat(2, 1, 5000),
            'reorder_level' => fake()->numberBetween(0, 10),
            'is_active' => true,
        ];
    }
}
