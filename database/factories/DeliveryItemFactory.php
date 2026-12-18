<?php

namespace Database\Factories;

use App\Models\Delivery;
use App\Models\DeliveryItem;
use App\Models\Dish;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<DeliveryItem>
 */
class DeliveryItemFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'delivery_id' => Delivery::factory(),
            'dish_id' => Dish::factory(),
            'dish_name' => 'Dish',
            'unit_price' => 150,
            'quantity' => 1,
            'calories' => 500,
            'protein' => 30,
            'carbs' => 50,
            'fat' => 15,
            'line_total' => 150,
        ];
    }
}
