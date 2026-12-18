<?php

namespace Database\Factories;

use App\Models\PromoCode;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<PromoCode>
 */
class PromoCodeFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'code' => strtoupper(fake()->unique()->lexify('??????')),
            'description' => 'Save on your first order.',
            'discount_type' => 'percent',
            'discount_value' => 10,
            'min_order_total' => 0,
            'starts_at' => null,
            'ends_at' => now()->addMonth(),
            'max_uses' => null,
            'max_uses_per_user' => 1,
            'storefronts' => null,
            'active' => true,
            'used_count' => 0,
        ];
    }

    /**
     * A fixed-peso discount code.
     */
    public function fixed(float $amount = 100): static
    {
        return $this->state(fn (array $attributes) => [
            'discount_type' => 'fixed',
            'discount_value' => $amount,
        ]);
    }

    /**
     * A code that has expired.
     */
    public function expired(): static
    {
        return $this->state(fn (array $attributes) => [
            'ends_at' => now()->subWeek(),
        ]);
    }
}
