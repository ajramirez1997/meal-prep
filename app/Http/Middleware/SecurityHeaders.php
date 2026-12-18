<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Appends the platform's security headers to every response (Phase 5).
 *
 * HSTS is only sent in production so local plain-HTTP development keeps
 * working. The Content-Security-Policy keeps everything functional: Google
 * Fonts (CSS + font), the Google Maps embed on the contact page, the
 * capture="environment" camera input on the order page and the same-origin
 * chat widget. In the local environment the Vite dev-server origins are
 * added on top (scripts, styles, fonts and the HMR websocket), and the
 * loopback origins are also allowed as image sources so dish photos keep
 * loading no matter which local port APP_URL points at; production keeps
 * the strict same-origin policy.
 */
class SecurityHeaders
{
    /**
     * Origins the Vite dev server serves assets from locally, plus the HMR
     * websocket. Local-only: production assets are same-origin.
     *
     * Chromium's CSP parser rejects bracketed IPv6 literals ("invalid
     * source"), and the dev server's asset URLs resolve to
     * http://[::1]:5173 locally, so the Vite port is allowed via a
     * wildcard host (http://*:5173) which Chromium matches against every
     * loopback form.
     *
     * @var list<string>
     */
    private const CSP_DEV_ORIGINS = [
        'http://localhost:*',
        'http://127.0.0.1:*',
        'http://*:5173',
    ];

    /**
     * The HMR websocket origins for the Vite dev server (local only).
     *
     * @var list<string>
     */
    private const CSP_DEV_WS_ORIGINS = [
        'ws://localhost:*',
        'ws://127.0.0.1:*',
        'ws://*:5173',
    ];

    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        $headers = $response->headers;

        $headers->set('X-Content-Type-Options', 'nosniff');
        $headers->set('Referrer-Policy', 'strict-origin-when-cross-origin');
        $headers->set('X-Frame-Options', 'DENY');
        $headers->set('Permissions-Policy', 'camera=(self)');
        $headers->set('Content-Security-Policy', $this->contentSecurityPolicy());

        if (app()->isProduction()) {
            $headers->set(
                'Strict-Transport-Security',
                'max-age=31536000; includeSubDomains',
            );
        }

        return $response;
    }

    /**
     * The Content-Security-Policy as a single header value.
     */
    private function contentSecurityPolicy(): string
    {
        $local = app()->isLocal();

        $directives = [
            "default-src 'self'",
            $this->directive('script-src', [
                "'self'",
                "'unsafe-inline'",
                ...($local ? self::CSP_DEV_ORIGINS : []),
            ]),
            $this->directive('style-src', [
                "'self'",
                "'unsafe-inline'",
                'https://fonts.googleapis.com',
                ...($local ? self::CSP_DEV_ORIGINS : []),
            ]),
            $this->directive('font-src', [
                "'self'",
                'https://fonts.gstatic.com',
                'data:',
                ...($local ? self::CSP_DEV_ORIGINS : []),
            ]),
            $this->directive('img-src', [
                "'self'",
                'data:',
                'blob:',
                'https:',
                ...($local ? self::CSP_DEV_ORIGINS : []),
            ]),
            $this->directive('connect-src', [
                "'self'",
                ...($local ? [...self::CSP_DEV_WS_ORIGINS, ...self::CSP_DEV_ORIGINS] : []),
            ]),
            $this->directive('frame-src', ['https://maps.google.com', 'https://www.google.com']),
            "object-src 'none'",
            "frame-ancestors 'none'",
            "base-uri 'self'",
            "form-action 'self'",
        ];

        return implode('; ', $directives);
    }

    /**
     * One "name value1 value2" directive from its sources.
     *
     * @param  list<string>  $sources
     */
    private function directive(string $name, array $sources): string
    {
        return $name.' '.implode(' ', array_unique($sources));
    }
}
