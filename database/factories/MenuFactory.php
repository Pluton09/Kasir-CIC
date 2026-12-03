<?php

namespace Database\Factories;

use App\Models\Category;
use App\Models\Menu;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Menu>
 */
class MenuFactory extends Factory
{
    public function definition(): array
    {
        return [
            'category_id' => Category::factory(),
            'name' => ucfirst(fake()->unique()->words(2, true)),
            'price' => fake()->numberBetween(1, 40) * 500,
            'tenant_price' => null,
            'is_active' => true,
            'track_stock' => false,
            'stock' => 0,
        ];
    }
}
