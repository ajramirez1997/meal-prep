<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Http\Requests\Settings\PasswordUpdateRequest;
use App\Http\Requests\Settings\TwoFactorAuthenticationRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Validation\Rules\Password;
use Inertia\Inertia;
use Inertia\Response;

class SecurityController extends Controller
{
    /**
     * Show the user's security settings page. The password confirmation
     * that protects it happens in a modal on this page (not a bounce to
     * the confirm-password screen): the page always renders and reports
     * whether the session still carries a recent confirmation.
     */
    public function edit(TwoFactorAuthenticationRequest $request): Response
    {
        $confirmedAt = $request->session()->get('auth.password_confirmed_at');
        $timeout = (int) config('auth.password_timeout', 10800);

        $props = [
            'passwordRules' => Password::defaults()->toPasswordRulesString(),
            // True when the session has no recent password confirmation —
            // the page shows its confirm-password dialog first.
            'requiresConfirmation' => $confirmedAt === null
                || (time() - (int) $confirmedAt > $timeout),
        ];

        return Inertia::render('settings/security', $props);
    }

    /**
     * Update the user's password.
     */
    public function update(PasswordUpdateRequest $request): RedirectResponse
    {
        $request->user()->update([
            'password' => $request->password,
        ]);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Password updated.')]);

        return back();
    }
}
