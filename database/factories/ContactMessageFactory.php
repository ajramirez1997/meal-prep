<?php

namespace Database\Factories;

use App\Enums\Storefront;
use App\Models\ContactMessage;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ContactMessage>
 */
class ContactMessageFactory extends Factory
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
            'email' => fake()->safeEmail(),
            'phone' => fake()->numerify('+63 9## ### ####'),
            'message' => fake()->paragraph(2),
            'storefront' => fake()->randomElement(Storefront::cases()),
            'handled_at' => fake()->boolean(30) ? now() : null,
        ];
    }
}
