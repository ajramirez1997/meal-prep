<?php

namespace Database\Seeders;

use App\Models\PromoCode;
use App\Models\Promotion;
use Illuminate\Database\Seeder;

/**
 * One active, one scheduled and one expired promotion, as the spec requires.
 * The active one drives the top bar and hero promo block.
 */
class PromotionSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        Promotion::create([
            'title' => 'Subscription Launch Special',
            'description' => 'Subscribe to any 7-day plan this week and delivery is on us for the whole plan. Valid for lunch, dinner or both.',
            'discount_type' => 'percent',
            'discount_value' => 0, // the promotion itself is free delivery; keep discount zero so totals stay predictable
            'starts_at' => now()->subDays(2)->setTime(0, 0),
            'ends_at' => now()->addDays(5)->endOfDay(),
            'storefronts' => null, // all storefronts
            'active' => true,
            'email_enabled' => true,
            'email_queued_at' => null,
        ]);

        Promotion::create([
            'title' => 'Christmas Feast Bundles',
            'description' => 'Pre-order our holiday bundles for your Noche Buena. Bundles go live in December.',
            'discount_type' => 'fixed',
            'discount_value' => 100,
            'starts_at' => now()->addDays(14)->setTime(0, 0),
            'ends_at' => now()->addDays(28)->endOfDay(),
            'storefronts' => ['onyx', 'sunny'],
            'active' => true,
            'email_enabled' => false,
            'email_queued_at' => null,
        ]);

        Promotion::create([
            'title' => 'Back-to-School Meal Deal',
            'description' => 'Thanks for a great school season! This promo has ended — watch this space for the next one.',
            'discount_type' => 'percent',
            'discount_value' => 10,
            'starts_at' => now()->subMonths(3)->setTime(0, 0),
            'ends_at' => now()->subMonths(2)->endOfDay(),
            'storefronts' => null,
            'active' => false,
            'email_enabled' => false,
            'email_queued_at' => null,
        ]);

        $this->seedPromoCodes();
    }

    /**
     * Customer-facing promo codes (entered at checkout).
     */
    private function seedPromoCodes(): void
    {
        PromoCode::create([
            'code' => 'WELCOME50',
            'description' => '₱50 off your first order, any storefront.',
            'discount_type' => 'fixed',
            'discount_value' => 50,
            'min_order_total' => 300,
            'starts_at' => now()->subMonths(6),
            'ends_at' => now()->addMonths(6),
            'max_uses' => null,
            'max_uses_per_user' => 1,
            'storefronts' => null,
            'active' => true,
            'used_count' => 18,
        ]);

        PromoCode::create([
            'code' => 'PLAN15',
            'description' => '15% off any 7-day subscription plan.',
            'discount_type' => 'percent',
            'discount_value' => 15,
            'min_order_total' => 1000,
            'starts_at' => now()->subMonth(),
            'ends_at' => now()->addMonth(),
            'max_uses' => 200,
            'max_uses_per_user' => 1,
            'storefronts' => null,
            'active' => true,
            'used_count' => 9,
        ]);

        PromoCode::create([
            'code' => 'SUNNY10',
            'description' => 'Expired Sunny Crate launch discount.',
            'discount_type' => 'percent',
            'discount_value' => 10,
            'min_order_total' => 0,
            'starts_at' => now()->subMonths(8),
            'ends_at' => now()->subMonths(4),
            'max_uses' => null,
            'max_uses_per_user' => 1,
            'storefronts' => ['sunny'],
            'active' => true,
            'used_count' => 41,
        ]);
    }
}
