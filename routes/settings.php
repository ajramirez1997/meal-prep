<?php

use App\Http\Controllers\Settings\ProfileController;
use App\Http\Controllers\Settings\SecurityController;
use Illuminate\Support\Facades\Route;

// The /settings area is the ADMIN shell's settings: the "admin" alias
// (App\Http\Middleware\EnsureUserIsAdmin) aborts with 403 for any signed-in
// customer, so customers manage their profile exclusively through the
// storefront /{site}/profile pages (profile details + password change).
Route::middleware(['auth', 'admin'])->group(function () {
    Route::redirect('settings', '/settings/profile');

    Route::get('settings/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('settings/profile', [ProfileController::class, 'update'])->name('profile.update');
});

Route::middleware(['auth', 'verified', 'admin'])->group(function () {
    Route::delete('settings/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');

    // The security page itself loads directly; the password confirmation
    // happens in a modal on the page (the client asked for a dialog, not
    // a bounce to the confirm-password screen). Real protection is
    // server-side: the PUT route below always requires the current
    // password field, exactly like the storefront profile.
    Route::get('settings/security', [SecurityController::class, 'edit'])
        ->name('security.edit');

    Route::put('settings/password', [SecurityController::class, 'update'])
        ->middleware('throttle:6,1')
        ->name('user-password.update');
});
