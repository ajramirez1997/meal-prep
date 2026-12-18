<?php

namespace Database\Factories;

use App\Models\BusinessClosure;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<BusinessClosure>
 */
class BusinessClosureFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'date' => fake()->dateTimeBetween('+1 week', '+2 months')->format('Y-m-d'),
            'reason' => fake()->randomElement(['Holiday', 'Kitchen maintenance', 'Staff training']),
            'storefront' => null,
        ];
    }
}
