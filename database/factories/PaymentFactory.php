<?php

namespace Database\Factories;

use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Models\Order;
use App\Models\Payment;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Payment>
 */
class PaymentFactory extends Factory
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
            'method' => fake()->randomElement([PaymentMethod::Cod, PaymentMethod::Gcash, PaymentMethod::BankTransfer]),
            'status' => PaymentStatus::Pending,
            'amount' => 500,
            'reference' => fake()->boolean(60) ? fake()->bothify('REF-########') : null,
            'proof_path' => null,
            'confirmed_at' => null,
            'confirmed_by' => null,
        ];
    }

    /**
     * A confirmed payment, as an admin would record it.
     */
    public function confirmed(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => PaymentStatus::Confirmed,
            'confirmed_at' => now(),
            'confirmed_by' => null,
        ]);
    }
}
