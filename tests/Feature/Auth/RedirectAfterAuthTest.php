<?php

use App\Models\User;

test('admins are sent to the admin panel after login', function () {
    $admin = User::factory()->admin()->create();

    $response = $this->post(route('login.store'), [
        'email' => $admin->email,
        'password' => 'password',
    ]);

    $this->assertAuthenticated();
    $response->assertRedirect('/admin');
});

test('admins go to the admin panel even when a redirect target was requested', function () {
    $admin = User::factory()->admin()->create();

    $response = $this->post(route('login.store'), [
        'email' => $admin->email,
        'password' => 'password',
        'redirect' => '/onyx/order',
    ]);

    $this->assertAuthenticated();
    $response->assertRedirect('/admin');
});

test('customers are sent to the storefront launcher after login', function () {
    $user = User::factory()->create();

    $response = $this->post(route('login.store'), [
        'email' => $user->email,
        'password' => 'password',
    ]);

    $this->assertAuthenticated();
    $response->assertRedirect('/');
});

test('customers return to the requested redirect target after login', function () {
    $user = User::factory()->create();

    $response = $this->post(route('login.store'), [
        'email' => $user->email,
        'password' => 'password',
        'redirect' => '/onyx/order',
    ]);

    $this->assertAuthenticated();
    $response->assertRedirect('/onyx/order');
});

test('customers are sent home when the redirect target is not a same-app path', function () {
    $user = User::factory()->create();

    $unsafeTargets = [
        '//evil.com',
        '/\\evil.com',
        'https://evil.com',
        "onyx/order\n",
    ];

    foreach ($unsafeTargets as $target) {
        $this->post(route('login.store'), [
            'email' => $user->email,
            'password' => 'password',
            'redirect' => $target,
        ])->assertRedirect('/');
    }
});

test('customers return to the requested redirect target after registration', function () {
    $response = $this->post(route('register.store'), [
        'name' => 'Test User',
        'email' => 'new-customer@example.com',
        'password' => 'password',
        'password_confirmation' => 'password',
        'terms' => 'on',
        'redirect' => '/leaf/order',
    ]);

    $this->assertAuthenticated();
    $response->assertRedirect('/leaf/order');
});
