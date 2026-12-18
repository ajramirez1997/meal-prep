<?php

namespace Database\Seeders;

use App\Models\Testimonial;
use Illuminate\Database\Seeder;

/**
 * Clearly labeled SAMPLE testimonials, scoped per storefront. They are never
 * presented as real reviews: the frontend shows a small "Sample" label on
 * each one. Each site gets its own voice: Leaf & Measure the original
 * healthy set, Onyx Table a premium professional tone, Sunny Crate a playful
 * family tone.
 */
class TestimonialSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $testimonials = [

            // Leaf & Measure: the original approved set.
            [
                'name' => 'Kristine M.',
                'location' => 'Bacoor, Cavite',
                'quote' => 'The chicken adobo tastes like home, but I did not have to cook it. My lunch breaks are so much calmer now.',
                'rating' => 5,
                'storefront' => 'leaf',
            ],
            [
                'name' => 'Dennis O.',
                'location' => 'Imus, Cavite',
                'quote' => 'I ordered the 7-day plan for my workouts. Hitting my protein target has never been this easy.',
                'rating' => 5,
                'storefront' => 'leaf',
            ],
            [
                'name' => 'Marites S.',
                'location' => 'Dasmariñas, Cavite',
                'quote' => 'Meals arrive still warm and the containers are sealed properly. Delivery is always within the window.',
                'rating' => 5,
                'storefront' => 'leaf',
            ],
            [
                'name' => ' Paolo R.',
                'location' => 'Las Piñas, Metro Manila',
                'quote' => 'The calorie plan builder is genius. I swap dishes when I want and the totals just work.',
                'rating' => 4,
                'storefront' => 'leaf',
            ],
            [
                'name' => 'Aileen V.',
                'location' => 'Molino, Bacoor',
                'quote' => 'Sisig night is now a weekly tradition in our house. Generous servings, fair prices.',
                'rating' => 5,
                'storefront' => 'leaf',
            ],
            [
                'name' => 'Joshua T.',
                'location' => 'General Trias, Cavite',
                'quote' => 'Ordered for my parents for two weeks. They loved the tinola and the halo-halo. Will reorder.',
                'rating' => 5,
                'storefront' => 'leaf',
            ],
            [
                'name' => 'Grace L.',
                'location' => 'Tagaytay, Cavite',
                'quote' => 'Beautiful packaging and the salmon was restaurant quality. Feels like a treat every time.',
                'rating' => 5,
                'storefront' => 'leaf',
            ],
            [
                'name' => 'Miguel C.',
                'location' => 'Parañaque, Metro Manila',
                'quote' => 'Customer service answered my Messenger question in minutes. Reordering last month\'s plan took one tap.',
                'rating' => 4,
                'storefront' => 'leaf',
            ],

            // Onyx Table: premium, professional, fitness-focused.
            [
                'name' => 'Ramon D.',
                'location' => 'BGC, Metro Manila',
                'quote' => 'Restaurant-quality at home. I plated the beef tenderloin for clients and nobody believed it was delivered.',
                'rating' => 5,
                'storefront' => 'onyx',
            ],
            [
                'name' => 'Patricia L.',
                'location' => 'Makati, Metro Manila',
                'quote' => 'Back-to-back meetings used to mean sad desk lunches. Now dinner is the best part of my day.',
                'rating' => 5,
                'storefront' => 'onyx',
            ],
            [
                'name' => 'Enrique S.',
                'location' => 'Bacoor, Cavite',
                'quote' => 'The macros are exact and the plating is polished. Finally meal prep that matches my training discipline.',
                'rating' => 5,
                'storefront' => 'onyx',
            ],
            [
                'name' => 'Isabel R.',
                'location' => 'Las Piñas, Metro Manila',
                'quote' => 'We cancelled our fine-dining subscription. The chef\'s weekly selection is that consistent.',
                'rating' => 4,
                'storefront' => 'onyx',
            ],
            [
                'name' => 'Marco V.',
                'location' => 'Muntinlupa, Metro Manila',
                'quote' => 'Heat, plate, impress is not a slogan. The salmon arrives chilled and cooks off like a restaurant service.',
                'rating' => 5,
                'storefront' => 'onyx',
            ],
            [
                'name' => 'Camille U.',
                'location' => 'Imus, Cavite',
                'quote' => 'Premium without the pretense. The packaging, the timing, the cuts — everything is considered.',
                'rating' => 4,
                'storefront' => 'onyx',
            ],

            // Sunny Crate: playful, family-first.
            [
                'name' => 'Jenny B.',
                'location' => 'Dasmariñas, Cavite',
                'quote' => 'My kids open the box like it\'s a gift. The fruit cup disappears before I even sit down.',
                'rating' => 5,
                'storefront' => 'sunny',
            ],
            [
                'name' => 'Ramil D.',
                'location' => 'General Trias, Cavite',
                'quote' => 'The mango float lasted one afternoon. One. Afternoon. Ordering double next week.',
                'rating' => 5,
                'storefront' => 'sunny',
            ],
            [
                'name' => 'Grace M.',
                'location' => 'Bacoor, Cavite',
                'quote' => 'Lunchbox wins every single day. My grade-schooler finishes everything and asks for the same box tomorrow.',
                'rating' => 5,
                'storefront' => 'sunny',
            ],
            [
                'name' => 'Francis T.',
                'location' => 'Imus, Cavite',
                'quote' => 'I pick dishes on busy weeks and follow the calorie plan when I behave. One app for both moods.',
                'rating' => 4,
                'storefront' => 'sunny',
            ],
            [
                'name' => 'Liza F.',
                'location' => 'Tanza, Cavite',
                'quote' => 'My picky eater ate the whole pasta slot and asked for extra. I nearly cried. Worth every peso.',
                'rating' => 5,
                'storefront' => 'sunny',
            ],
            [
                'name' => 'Armand G.',
                'location' => 'Molino, Bacoor',
                'quote' => 'Our Sunday crate is a family ritual now. The kids build the box and I just approve the checkout.',
                'rating' => 4,
                'storefront' => 'sunny',
            ],
        ];

        // Sort order counts per storefront so each site's list is ordered
        // cleanly from zero within its own set.
        $counters = [];

        foreach ($testimonials as $testimonial) {
            $storefront = $testimonial['storefront'];
            $counters[$storefront] = ($counters[$storefront] ?? -1) + 1;

            Testimonial::create($testimonial + [
                'is_sample' => true,
                'sort_order' => $counters[$storefront],
                'active' => true,
            ]);
        }
    }
}
