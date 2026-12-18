<?php

namespace App\Http\Responses;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Laravel\Fortify\Contracts\PasswordConfirmedResponse as PasswordConfirmedResponseContract;
use Symfony\Component\HttpFoundation\Response;

/**
 * Where the browser lands after a successful password confirmation.
 * Fortify's default redirects to the configured home path, which would
 * yank an admin out of the settings area; the settings security page
 * confirms the password in a modal, so the confirmation must send the
 * admin back to the page they were on (Inertia then re-renders it with
 * the confirmation now in the session).
 */
class PasswordConfirmedResponse implements PasswordConfirmedResponseContract
{
    /**
     * Create an HTTP response that represents the object.
     *
     * @param  Request  $request
     */
    public function toResponse($request): Response
    {
        return $request->wantsJson()
            ? new JsonResponse('', 201)
            : back();
    }
}
