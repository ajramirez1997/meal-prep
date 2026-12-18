<?php

namespace App\Http\Responses;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Laravel\Fortify\Contracts\LoginResponse as LoginResponseContract;
use Symfony\Component\HttpFoundation\Response;

/**
 * Post-login destination. Admins always land in the admin panel ("/admin")
 * — the client complaint was admins being sent to the storefront home —
 * while customers return to the safe "redirect" target posted by the themed
 * auth forms, falling back to the storefront launcher at "/".
 *
 * Blocked customers never get that far: Fortify resolves this response
 * after successful authentication, so it is the single hook where a blocked
 * account is logged straight back out with a clear field error instead of
 * being sent anywhere.
 */
class LoginResponse implements LoginResponseContract
{
    /**
     * Create an HTTP response that represents the object.
     *
     * @param  Request  $request
     */
    public function toResponse($request): Response
    {
        $user = $request->user();

        if ($user !== null && $user->isBlocked()) {
            Auth::guard('web')->logout();

            throw ValidationException::withMessages([
                'email' => 'Your account has been blocked. Contact us for assistance.',
            ]);
        }

        if ($request->wantsJson()) {
            return response()->json(['two_factor' => false]);
        }

        if ($user !== null && $user->isAdmin()) {
            return redirect()->to('/admin');
        }

        return redirect()->to(SafeRedirect::target($request) ?? '/');
    }
}
