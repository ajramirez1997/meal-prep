<?php

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

// The Appearance settings page was removed: the top-bar sun/moon toggle is
// the only appearance switcher now, so the route is gone entirely.

test('the removed settings appearance route 404s for admins', function () {
    $this->actingAs(User::factory()->admin()->create())
        ->get('/settings/appearance')
        ->assertNotFound();
});

test('the removed settings appearance route 404s for guests too', function () {
    $this->get('/settings/appearance')->assertNotFound();
});
