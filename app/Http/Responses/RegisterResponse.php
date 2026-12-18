<?php

namespace App\Http\Responses;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Laravel\Fortify\Contracts\RegisterResponse as RegisterResponseContract;
use Symfony\Component\HttpFoundation\Response;

/**
 * Post-registration destination. Sign-up only ever creates customers, who
 * return to the safe "redirect" target posted by the themed register form
 * (so a customer continues the ordering flow they started) and otherwise
 * land on the storefront launcher at "/".
 */
class RegisterResponse implements RegisterResponseContract
{
    /**
     * Create an HTTP response that represents the object.
     *
     * @param  Request  $request
     */
    public function toResponse($request): Response
    {
        if ($request->wantsJson()) {
            return new JsonResponse('', 201);
        }

        return redirect()->to(SafeRedirect::target($request) ?? '/');
    }
}
