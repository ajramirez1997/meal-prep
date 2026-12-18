<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Server-enforced admin gate for the /admin area. It never trusts the
 * client: guests are sent to login by the "auth" middleware that always
 * runs before it, and any signed-in customer is aborted with 403 before an
 * admin controller is reached.
 */
class EnsureUserIsAdmin
{
    /**
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        abort_unless($user instanceof User && $user->isAdmin(), 403);

        return $next($request);
    }
}
