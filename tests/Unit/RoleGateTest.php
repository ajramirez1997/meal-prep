<?php

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;

uses(RefreshDatabase::class);

it('lets admins pass every gate', function () {
    Gate::define('view-admin-dashboard', fn ($user) => false); // even a denying gate is bypassed

    $admin = User::factory()->admin()->create();

    expect(Gate::forUser($admin)->allows('view-admin-dashboard'))->toBeTrue();
});

it('does not let customers through gates they are not granted', function () {
    Gate::define('view-admin-dashboard', fn ($user) => false);

    $customer = User::factory()->create(['role' => UserRole::Customer]);

    expect(Gate::forUser($customer)->denies('view-admin-dashboard'))->toBeTrue();
});

it('creates customers by default and admins only through the factory state', function () {
    $customer = User::factory()->create();
    $admin = User::factory()->admin()->create();

    expect($customer->role)->toBe(UserRole::Customer)
        ->and($admin->role)->toBe(UserRole::Admin);
});
