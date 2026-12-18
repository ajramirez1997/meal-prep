<?php

namespace Database\Factories;

use App\Models\Promotion;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Promotion>
 */
class PromotionFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'title' => 'Weekend Feast Deal',
            'description' => 'Free delivery on subscription orders this weekend.',
            'banner_path' => null,
            'discount_type' => 'none',
            'discount_value' => null,
            'starts_at' => now()->subDays(2),
            'ends_at' => now()->addDays(5),
            'storefronts' => null,
            'active' => true,
            'email_enabled' => false,
            'email_queued_at' => null,
        ];
    }

    /**
     * A promotion that has not started yet.
     */
    public function scheduled(): static
    {
        return $this->state(fn (array $attributes) => [
            'title' => 'Christmas Bundle',
            'starts_at' => now()->addWeek(),
            'ends_at' => now()->addWeeks(2),
        ]);
    }

    /**
     * A promotion that has already ended.
     */
    public function expired(): static
    {
        return $this->state(fn (array $attributes) => [
            'title' => 'Back-to-School Promo',
            'active' => false,
            'starts_at' => now()->subMonths(2),
            'ends_at' => now()->subMonth(),
        ]);
    }
}
