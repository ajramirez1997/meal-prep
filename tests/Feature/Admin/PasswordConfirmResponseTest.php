<?php

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

// The settings security page confirms the password in a modal, so a
// successful confirmation must return the admin to the page they were on
// (Fortify's default would send them to the configured home path "/").

test('a confirmed password returns the admin to the page they were on', function () {
    $admin = User::factory()->admin()->create();

    $this->from('/settings/security')
        ->actingAs($admin)
        ->post(route('password.confirm'), ['password' => 'password'])
        ->assertRedirect('/settings/security')
        ->assertSessionHas('auth.password_confirmed_at');
});

test('a wrong password keeps the confirmation modal in place with an error', function () {
    $admin = User::factory()->admin()->create();

    $this->from('/settings/security')
        ->actingAs($admin)
        ->post(route('password.confirm'), ['password' => 'not-the-password'])
        ->assertRedirect('/settings/security')
        ->assertSessionHasErrors('password');
});
