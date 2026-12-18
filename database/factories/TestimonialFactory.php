<?php

namespace Database\Factories;

use App\Models\Testimonial;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Testimonial>
 */
class TestimonialFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->name(),
            'location' => fake()->city().', Cavite',
            'quote' => fake()->paragraph(1),
            'rating' => 5,
            'storefront' => null,
            'is_sample' => true,
            'sort_order' => 0,
            'active' => true,
        ];
    }
}
