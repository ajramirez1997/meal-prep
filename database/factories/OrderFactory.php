<?php

namespace Database\Factories;

use App\Enums\MealSelection;
use App\Enums\OrderStatus;
use App\Enums\OrderType;
use App\Enums\Storefront;
use App\Models\Order;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * @extends Factory<Order>
 */
class OrderFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $type = fake()->randomElement([OrderType::Single, OrderType::Single, OrderType::Subscription]);
        $meals = fake()->randomElement([MealSelection::Lunch, MealSelection::Dinner, MealSelection::Both]);
        $days = $type === OrderType::Subscription
            ? fake()->randomElement([5, 7, 14, 30])
            : 1;

        $start = Carbon::instance(fake()->dateTimeBetween('-12 months', '-7 days'));

        return [
            'order_number' => $this->nextOrderNumber(),
            'user_id' => User::factory(),
            'storefront' => fake()->randomElement(Storefront::cases()),
            'type' => $type,
            'mode' => null,
            'status' => fake()->randomElement([
                OrderStatus::Completed, OrderStatus::Completed, OrderStatus::Completed,
                OrderStatus::Ongoing, OrderStatus::Unpaid, OrderStatus::Cancelled,
            ]),
            'meals' => $meals,
            'days' => $days,
            'start_date' => $start,
            'end_date' => $start->copy()->addWeekdays($days),
            'contact_name' => fake()->name(),
            'phone' => fake()->numerify('+63 9## ### ####'),
            'address' => fake()->streetAddress().', '.fake()->city(),
            'landmark' => fake()->randomElement(['Beside the chapel', 'Across the barangay hall', 'Blue gate, 2nd house', null]),
            'delivery_window' => fake()->randomElement(['10:00 AM - 12:00 PM', '4:00 PM - 6:00 PM']),
            'notes' => fake()->boolean(30) ? 'Please ring the doorbell twice.' : null,
            'allergies' => fake()->boolean(15) ? 'Peanut allergy' : null,
            'subtotal' => 0,
            'delivery_fee' => 0,
            'discount' => 0,
            'total' => 0,
        ];
    }

    /**
     * Generate a unique, readable order number.
     */
    public function nextOrderNumber(): string
    {
        $prefix = 'MP-'.now()->format('Ymd');
        $sequence = str_pad((string) random_int(1, 9999), 4, '0', STR_PAD_LEFT);
        $number = "{$prefix}-{$sequence}";

        // Extremely unlikely, but keep numbers unique under parallel seeding.
        return Order::where('order_number', $number)->exists()
            ? $number.'-'.Str::random(2)
            : $number;
    }

    /**
     * An order for a specific storefront.
     */
    public function forStorefront(Storefront $storefront): static
    {
        return $this->state(fn (array $attributes) => [
            'storefront' => $storefront,
        ]);
    }

    /**
     * An unpaid order awaiting payment.
     */
    public function unpaid(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => OrderStatus::Unpaid,
        ]);
    }

    /**
     * A cancelled order.
     */
    public function cancelled(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => OrderStatus::Cancelled,
        ]);
    }
}
