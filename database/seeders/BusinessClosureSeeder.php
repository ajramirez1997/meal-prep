<?php

namespace Database\Seeders;

use App\Models\BusinessClosure;
use Illuminate\Database\Seeder;

/**
 * Demo kitchen closures. Subscriptions automatically skip these dates.
 */
class BusinessClosureSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $closures = [
            ['date' => now()->addDays(10), 'reason' => 'Kitchen deep-cleaning and maintenance', 'storefront' => null],
            ['date' => now()->addDays(24), 'reason' => 'Staff training day', 'storefront' => null],
            ['date' => now()->addMonth(), 'reason' => 'Public holiday', 'storefront' => null],
        ];

        foreach ($closures as $closure) {
            BusinessClosure::create($closure);
        }
    }
}
