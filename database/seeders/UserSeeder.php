<?php

namespace Database\Seeders;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

/**
 * Demo accounts plus the ~40 customer accounts the demo activity needs.
 * All demo emails use example.com and fake phone numbers; no real emails
 * are ever sent from demo data.
 *
 * Demo logins (local only, password for all: "password"):
 *   admin@example.com  – admin
 *   maria@example.com  – verified customer with an active subscription and past orders
 *   juan@example.com   – unverified customer
 */
class UserSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        // --- Featured demo accounts -------------------------------------

        User::create([
            'name' => 'Admin',
            'email' => 'admin@example.com',
            'email_verified_at' => now(),
            'password' => Hash::make('password'),
            'phone' => '+63 917 000 0000',
            'role' => UserRole::Admin,
        ]);

        User::create([
            'name' => 'Maria Santos',
            'email' => 'maria@example.com',
            'email_verified_at' => now(),
            'password' => Hash::make('password'),
            'phone' => '+63 917 555 1122',
            'role' => UserRole::Customer,
            'terms_accepted_at' => now()->subMonths(6),
            'marketing_opt_in_at' => now()->subMonths(6),
        ]);

        User::create([
            'name' => 'Juan Dela Cruz',
            'email' => 'juan@example.com',
            'email_verified_at' => null,
            'password' => Hash::make('password'),
            'phone' => '+63 917 555 3344',
            'role' => UserRole::Customer,
            'terms_accepted_at' => now()->subWeeks(2),
            'marketing_opt_in_at' => null,
        ]);

        // --- Remaining demo customers ------------------------------------

        // Half verified, a quarter unverified, and marketing consent mixed in.
        User::factory()->withConsent()->count(18)->create();
        User::factory()->withConsent()->optedIn()->count(8)->create();
        User::factory()->withConsent()->unverified()->count(9)->create();
        User::factory()->withConsent()->unverified()->optedIn()->count(3)->create();
    }
}
