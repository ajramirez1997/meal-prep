<?php

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Support\Facades\Hash;

it('creates an admin account with an explicit password', function () {
    $this->artisan('app:create-admin', [
        'email' => 'chief@example.com',
        '--name' => 'Chief Admin',
        '--password' => 'super-secret-pass-123',
    ])->assertSuccessful();

    $admin = User::where('email', 'chief@example.com')->first();

    expect($admin)->not->toBeNull()
        ->and($admin->role)->toBe(UserRole::Admin)
        ->and($admin->isAdmin())->toBeTrue()
        ->and($admin->email_verified_at)->not->toBeNull()
        ->and(Hash::check('super-secret-pass-123', $admin->password))->toBeTrue();
});

it('refuses to create an admin when the email already exists', function () {
    User::factory()->create(['email' => 'taken@example.com']);

    $this->artisan('app:create-admin', [
        'email' => 'taken@example.com',
        '--name' => 'Duplicate',
        '--password' => 'super-secret-pass-123',
    ])->assertFailed();

    expect(User::where('email', 'taken@example.com')->count())->toBe(1);
});

it('rejects weak explicit passwords', function () {
    $this->artisan('app:create-admin', [
        'email' => 'weak@example.com',
        '--name' => 'Weak',
        '--password' => 'abc',
    ])->assertFailed();

    expect(User::where('email', 'weak@example.com')->exists())->toBeFalse();
});
