<?php

namespace Database\Seeders;

use App\Models\Faq;
use Illuminate\Database\Seeder;

/**
 * Chatbot FAQs — one shared list powering the on-site chat widget and the
 * Messenger webhook. Editable in the admin panel (Contact Us section).
 */
class FaqSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $faqs = [
            [
                'question' => 'What is on your menu?',
                'answer' => 'We rotate 30+ Filipino and international dishes across breakfast, chicken, beef, pork, seafood, vegetarian and snacks. Open the Menu to browse with filters for calories, protein and diet tags.',
                'keywords' => 'menu dishes food',
            ],
            [
                'question' => 'How much do meals cost?',
                'answer' => 'Single meals start at ₱79 for snacks and drinks, with full meals from ₱145 to ₱320. Subscription plans save you delivery fees — check the Menu page for exact prices per dish.',
                'keywords' => 'price prices cost pricing how much',
            ],
            [
                'question' => 'Where do you deliver?',
                'answer' => 'We deliver across Cavite — Imus, Bacoor, Dasmariñas, General Trias, Kawit, Noveleta, Rosario, Tanza and Tagaytay — plus Las Piñas, Muntinlupa and Parañaque. Outside these areas? Order anyway — an additional fee applies and we will confirm by text.',
                'keywords' => 'delivery area deliver areas where location cavite',
            ],
            [
                'question' => 'How do subscriptions work?',
                'answer' => 'Pick a plan length (5, 7, 14 or 30 days), choose lunch, dinner or both, and select your dishes for each day — or let us auto-fill. We deliver every day of the plan, skipping kitchen-closed days.',
                'keywords' => 'subscription plan subscribe weekly how does work',
            ],
            [
                'question' => 'What is the order cut-off time?',
                'answer' => 'Orders placed before 5:00 PM can start next-day delivery. Orders after 5:00 PM start the day after. Subscriptions follow the same rule for their start date.',
                'keywords' => 'cut off cutoff deadline time when',
            ],
            [
                'question' => 'How do I pay?',
                'answer' => 'Cash on Delivery, GCash, or bank transfer. For GCash and bank transfer, upload your proof of payment at checkout and we confirm it within a few hours.',
                'keywords' => 'pay payment gcash cod cash transfer proof',
            ],
            [
                'question' => 'Can I skip or pause a delivery day?',
                'answer' => 'Yes! Subscriptions can skip any delivery day from My Orders — just tap the delivery and choose Skip. The rest of your plan is unaffected.',
                'keywords' => 'skip pause cancel day vacation',
            ],
            [
                'question' => 'Do you have vegetarian options?',
                'answer' => 'We do — use the diet filter on the Menu and pick "vegetarian" to see tofu curry, vegetarian pinakbet, veggie bowls and more.',
                'keywords' => 'vegetarian vegan veggie plant based',
            ],
            [
                'question' => 'Are the calorie plans medical advice?',
                'answer' => 'No. Calorie plans are a convenient way to portion meals. For medical or therapeutic diets, please consult your doctor or a registered nutritionist.',
                'keywords' => 'calorie calories plan medical advice nutrition',
            ],
            [
                'question' => 'How do I contact a human?',
                'answer' => 'Tap "Chat with us on Messenger" below, message our Facebook page, or use the Contact Us page — we reply within business hours (Monday to Saturday).',
                'keywords' => 'human person talk messenger contact facebook',
            ],
        ];

        foreach ($faqs as $index => $faq) {
            Faq::create([
                'question' => $faq['question'],
                'answer' => $faq['answer'],
                'keywords' => $faq['keywords'],
                'sort_order' => $index,
                'active' => true,
            ]);
        }
    }
}
