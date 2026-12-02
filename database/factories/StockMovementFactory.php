<?php

namespace Database\Factories;

use App\Models\Menu;
use App\Models\StockMovement;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<StockMovement>
 */
class StockMovementFactory extends Factory
{
    public function definition(): array
    {
        $quantity = fake()->numberBetween(1, 10);

        return [
            'menu_id' => Menu::factory(),
            'type' => StockMovement::TYPE_RESTOCK,
            'quantity' => $quantity,
            'balance_after' => $quantity,
            'transaction_id' => null,
            'user_id' => User::factory(),
            'note' => null,
        ];
    }
}
