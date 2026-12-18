<?php

namespace Database\Seeders;

use App\Models\Setting;
use Illuminate\Database\Seeder;

/**
 * Global settings. Everything here is editable in the admin panel; the
 * seeder just provides sensible defaults. The admin panel manages a single
 * business (the three storefronts are style demos), so contact details and
 * delivery configuration are shared across all sites — no per-site rows.
 */
class SettingsSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $settings = [
            // Orders placed after this time cannot start next-day delivery (24h).
            'cutoff_time' => ['17:00'],
            // 0 = Sunday … 6 = Saturday. Weekdays the kitchen is closed.
            'closed_weekdays' => [],
            // Options customers can pick for subscription length.
            'subscription_day_options' => [5, 7, 14, 30],
            // Time windows offered for delivery.
            'delivery_window_options' => ['9:00 AM - 11:00 AM', '11:00 AM - 1:00 PM', '4:00 PM - 6:00 PM', '6:00 PM - 8:00 PM'],
            // Subscriptions with this many (or fewer) delivery days left are "ending soon" on the dashboard.
            'ending_soon_days' => [3],
            // Additional fee when a delivery address is outside the listed areas (e.g. outside Cavite).
            'outside_zone_fee' => [250],
            // Chat widget greeting shown on all sites.
            'chatbot_greeting' => ['Hi! Ask me about our menu, prices, delivery areas or subscriptions.'],

            // Single-business contact details (editable in Admin → Contact Us).
            'contact_phone' => ['+63 917 000 0000'],
            'contact_email' => ['hello@mealprep.example.com'],
            'contact_address' => ['Aguinaldo Highway, Imus, Cavite'],
            'opening_hours' => ['Monday to Saturday, 8:00 AM - 7:00 PM'],
            'social_facebook' => ['https://facebook.com/mealprep.example'],
            'social_messenger' => ['https://m.me/mealprep.example'],
            'map_query' => ['Aguinaldo Highway, Imus, Cavite'],
        ];

        $now = now();
        $rows = [];

        foreach ($settings as $key => $value) {
            $rows[] = [
                'storefront' => null,
                'key' => $key,
                'value' => json_encode($value),
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }

        Setting::insert($rows);
    }
}
