<?php

namespace Database\Seeders;

use App\Enums\Storefront;
use App\Models\ContactMessage;
use Illuminate\Database\Seeder;

/**
 * A few contact form messages so the admin inbox is not empty.
 */
class ContactMessageSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $messages = [
            [
                'name' => 'Bea Fernandez',
                'email' => 'bea.fernandez@example.com',
                'phone' => '+63 917 555 8891',
                'message' => 'Hi! Do you cater for office lunches? We are around 25 people in Imus and would need meals every Tuesday and Thursday for a month.',
                'storefront' => Storefront::Onyx,
                'handled_at' => null,
            ],
            [
                'name' => 'Ramon Villanueva',
                'email' => 'ramon.v@example.com',
                'phone' => '+63 917 555 7120',
                'message' => 'Is it possible to request no rice and extra vegetables on the 1000 kcal plan? Trying to cut carbs for the next two weeks.',
                'storefront' => Storefront::Leaf,
                'handled_at' => null,
            ],
            [
                'name' => 'Kat Bautista',
                'email' => 'kat.bautista@example.com',
                'phone' => '+63 917 555 6045',
                'message' => 'Loved the Sunny Crate box last week! Will you have the mango float again this weekend? My kids keep asking about it.',
                'storefront' => Storefront::Sunny,
                'handled_at' => now()->subDays(2),
            ],
            [
                'name' => 'Dindo Ramos',
                'email' => 'dindo.ramos@example.com',
                'phone' => '+63 917 555 9987',
                'message' => 'Do you deliver to Amadeo? Your website says additional fees apply outside Cavite but I am inside Cavite, just far south.',
                'storefront' => Storefront::Sunny,
                'handled_at' => now()->subDays(5),
            ],
        ];

        foreach ($messages as $message) {
            ContactMessage::create($message);
        }
    }
}
