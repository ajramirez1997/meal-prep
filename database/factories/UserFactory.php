<?php

namespace Database\Factories;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * @extends Factory<User>
 */
class UserFactory extends Factory
{
    /**
     * The current password being used by the factory.
     */
    protected static ?string $password;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->name(),
            'email' => fake()->unique()->safeEmail(),
            'email_verified_at' => now(),
            'password' => static::$password ??= Hash::make('password'),
            'phone' => fake()->numerify('+63 9## ### ####'),
            'address' => fake()->address(),
            'role' => UserRole::Customer,
            'remember_token' => Str::random(10),
        ];
    }

    /**
     * Indicate that the model's email address should be unverified.
     */
    public function unverified(): static
    {
        return $this->state(fn (array $attributes) => [
            'email_verified_at' => null,
        ]);
    }

    /**
     * An admin account. Never creatable through sign-up.
     */
    public function admin(): static
    {
        return $this->state(fn (array $attributes) => [
            'role' => UserRole::Admin,
            'email_verified_at' => now(),
        ]);
    }

    /**
     * A customer who agreed to receive promotional emails.
     */
    public function optedIn(): static
    {
        return $this->state(fn (array $attributes) => [
            'marketing_opt_in_at' => now(),
        ]);
    }

    /**
     * A customer who accepted the terms (as every real sign-up must).
     */
    public function withConsent(): static
    {
        return $this->state(fn (array $attributes) => [
            'terms_accepted_at' => now(),
        ]);
    }
}
