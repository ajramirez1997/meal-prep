<?php

namespace Database\Factories;

use App\Models\Promotion;
use App\Models\PromotionEmailSend;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<PromotionEmailSend>
 */
class PromotionEmailSendFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'promotion_id' => Promotion::factory(),
            'user_id' => User::factory(),
            'status' => 'sent',
            'sent_at' => now(),
            'failure_reason' => null,
        ];
    }
}
