<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

/**
 * Seeds a complete demo: every page of all three storefronts and the admin
 * panel looks like a running business right after migrate:fresh --seed.
 *
 * The seeder refuses to run in production so demo data can never leak there.
 */
class DatabaseSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        if (app()->isProduction()) {
            $this->command->error('The demo seeder refuses to run in production.');

            return;
        }

        $this->call([
            UserSeeder::class,
            SettingsSeeder::class,
            DishCatalogueSeeder::class,
            DeliveryAreaSeeder::class,
            BusinessClosureSeeder::class,
            PromotionSeeder::class,
            FaqSeeder::class,
            TestimonialSeeder::class,
            OrderSeeder::class,
            ContactMessageSeeder::class,
        ]);
    }
}
