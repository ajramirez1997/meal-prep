<?php

namespace Database\Seeders;

use App\Models\DeliveryArea;
use Illuminate\Database\Seeder;

/**
 * Delivery areas for the demo. The kitchen is based in Cavite; deliveries
 * outside the listed areas get an additional fee (settings: outside_zone_fee).
 */
class DeliveryAreaSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $areas = [
            // name, province, fee
            ['Imus', 'Cavite', 50],
            ['Bacoor', 'Cavite', 50],
            ['Dasmariñas', 'Cavite', 60],
            ['General Trias', 'Cavite', 70],
            ['Kawit', 'Cavite', 70],
            ['Noveleta', 'Cavite', 80],
            ['Rosario', 'Cavite', 80],
            ['Tanza', 'Cavite', 90],
            ['Las Piñas', 'Metro Manila', 100],
            ['Muntinlupa', 'Metro Manila', 120],
            ['Parañaque', 'Metro Manila', 130],
            ['Tagaytay', 'Cavite', 150],
        ];

        foreach ($areas as $index => [$name, $province, $fee]) {
            DeliveryArea::create([
                'storefront' => null, // shared by all three storefronts
                'name' => $name,
                'province' => $province,
                'fee' => $fee,
                'sort_order' => $index,
                'active' => true,
            ]);
        }
    }
}
