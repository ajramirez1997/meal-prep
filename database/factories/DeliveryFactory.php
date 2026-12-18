<?php

namespace Database\Factories;

use App\Enums\DeliveryStatus;
use App\Enums\MealSlot;
use App\Models\Delivery;
use App\Models\Order;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Carbon;

/**
 * @extends Factory<Delivery>
 */
class DeliveryFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'order_id' => Order::factory(),
            'delivery_date' => Carbon::instance(fake()->dateTimeBetween('-1 month', '+1 month')),
            'meal' => fake()->randomElement([MealSlot::Lunch, MealSlot::Dinner]),
            'status' => fake()->randomElement([
                DeliveryStatus::Delivered, DeliveryStatus::Delivered, DeliveryStatus::Delivered,
                DeliveryStatus::Pending, DeliveryStatus::Preparing, DeliveryStatus::OutForDelivery,
            ]),
            'tracking_link' => null,
            'delivered_at' => null,
            'notes' => null,
        ];
    }

    /**
     * A delivery scheduled for today.
     */
    public function today(): static
    {
        return $this->state(fn (array $attributes) => [
            'delivery_date' => now('Asia/Manila')->toDateString(),
        ]);
    }
}
