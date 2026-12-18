<?php

namespace Database\Factories;

use App\Models\DeliveryArea;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<DeliveryArea>
 */
class DeliveryAreaFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'storefront' => null,
            'name' => fake()->unique()->city(),
            'province' => 'Cavite',
            'fee' => fake()->randomFloat(2, 50, 150),
            'sort_order' => 0,
            'active' => true,
        ];
    }
}
