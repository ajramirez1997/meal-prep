<?php

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Support\Facades\Hash;

use function Pest\Laravel\post;

it('signs a customer up and never grants the admin role', function () {
    $response = post('/register', [
        'name' => 'New Customer',
        'email' => 'new-customer@example.com',
        'password' => 'password',
        'password_confirmation' => 'password',
        'terms' => 'on',
    ]);

    $response->assertRedirect();

    $user = User::where('email', 'new-customer@example.com')->firstOrFail();

    expect($user->role)->toBe(UserRole::Customer)
        ->and($user->isAdmin())->toBeFalse();
});

it('records the terms consent date and optional marketing opt-in', function () {
    post('/register', [
        'name' => 'Consenting Customer',
        'email' => 'consenting@example.com',
        'password' => 'password',
        'password_confirmation' => 'password',
        'terms' => 'on',
        'marketing_opt_in' => '1',
    ]);

    $user = User::where('email', 'consenting@example.com')->firstOrFail();

    expect($user->terms_accepted_at)->not->toBeNull()
        ->and($user->hasOptedInToMarketing())->toBeTrue();
});

it('stores customers who decline promotional emails as not opted in', function () {
    post('/register', [
        'name' => 'Quiet Customer',
        'email' => 'quiet@example.com',
        'password' => 'password',
        'password_confirmation' => 'password',
        'terms' => 'on',
    ]);

    $user = User::where('email', 'quiet@example.com')->firstOrFail();

    expect($user->hasOptedInToMarketing())->toBeFalse();
});

it('rejects sign-up without accepting the terms', function () {
    $response = post('/register', [
        'name' => 'No Consent Customer',
        'email' => 'no-consent@example.com',
        'password' => 'password',
        'password_confirmation' => 'password',
    ]);

    $response->assertSessionHasErrors('terms');

    expect(User::where('email', 'no-consent@example.com')->exists())->toBeFalse();
});

it('ignores an admin role submitted through the sign-up form', function () {
    post('/register', [
        'name' => 'Sneaky Customer',
        'email' => 'sneaky@example.com',
        'password' => 'password',
        'password_confirmation' => 'password',
        'terms' => 'on',
        // Attempted mass assignment — must be ignored, not stored.
        'role' => UserRole::Admin->value,
    ]);

    $user = User::where('email', 'sneaky@example.com')->firstOrFail();

    expect($user->role)->toBe(UserRole::Customer);
});

it('stores a hashed password', function () {
    post('/register', [
        'name' => 'Hashed Customer',
        'email' => 'hashed@example.com',
        'password' => 'password',
        'password_confirmation' => 'password',
        'terms' => 'on',
    ]);

    $user = User::where('email', 'hashed@example.com')->firstOrFail();

    expect($user->password)->not->toBe('password')
        ->and(Hash::check('password', $user->password))->toBeTrue();
});
