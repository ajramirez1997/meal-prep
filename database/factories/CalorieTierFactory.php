<?php

namespace Database\Factories;

use App\Models\CalorieTier;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<CalorieTier>
 */
class CalorieTierFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'meals' => 'lunch',
            'label' => '500 kcal',
            'calories' => 500,
            'protein_target' => 30,
            'sort_order' => 0,
            'active' => true,
        ];
    }
}
