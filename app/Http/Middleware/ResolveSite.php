<?php

namespace App\Http\Middleware;

use App\Support\Site;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Resolves the storefront for the current request and makes it available to
 * the rest of the app via Site::current().
 *
 * The prefix can be passed explicitly ("site:onyx") or taken from a route
 * parameter named "site". Unknown prefixes abort with a 404.
 */
class ResolveSite
{
    /**
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next, ?string $pathPrefix = null): Response
    {
        $prefix = $pathPrefix ?? $request->route('site');

        if (! is_string($prefix)) {
            abort(404);
        }

        $site = Site::resolve($prefix);

        if ($site === null) {
            abort(404);
        }

        Site::setCurrent($site);

        return $next($request);
    }
}
