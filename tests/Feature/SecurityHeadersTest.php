<?php

test('security headers are appended to page responses', function () {
    $response = $this->get('/');

    $response->assertOk();

    expect($response->headers->get('X-Content-Type-Options'))->toBe('nosniff')
        ->and($response->headers->get('Referrer-Policy'))->toBe('strict-origin-when-cross-origin')
        ->and($response->headers->get('X-Frame-Options'))->toBe('DENY')
        ->and($response->headers->get('Permissions-Policy'))->toBe('camera=(self)')
        ->and($response->headers->get('Content-Security-Policy'))->toContain("default-src 'self'");
});

test('HSTS is not sent outside production', function () {
    $response = $this->get('/');

    expect($response->headers->get('Strict-Transport-Security'))->toBeNull();
});

test('HSTS is sent in production', function () {
    $this->app->detectEnvironment(fn () => 'production');

    $response = $this->get('/');

    expect($response->headers->get('Strict-Transport-Security'))
        ->toBe('max-age=31536000; includeSubDomains');
});

test('the CSP keeps the Google Fonts, Google Maps and self-hosted assets working', function () {
    $csp = $this->get('/')->headers->get('Content-Security-Policy');

    expect($csp)->toContain("script-src 'self' 'unsafe-inline'")
        ->and($csp)->toContain('style-src \'self\' \'unsafe-inline\' https://fonts.googleapis.com')
        ->and($csp)->toContain('font-src \'self\' https://fonts.gstatic.com data:')
        ->and($csp)->toContain("img-src 'self' data: blob: https:")
        ->and($csp)->toContain("connect-src 'self'")
        ->and($csp)->toContain('frame-src https://maps.google.com https://www.google.com')
        ->and($csp)->toContain("frame-ancestors 'none'")
        ->and($csp)->toContain("base-uri 'self'")
        ->and($csp)->toContain("form-action 'self'")
        ->and($csp)->toContain("object-src 'none'");
});

test('the CSP keeps the camera available to the order page upload', function () {
    // The payment proof input uses capture="environment", so camera must
    // stay allowed for the page's own origin.
    expect($this->get('/')->headers->get('Permissions-Policy'))->toBe('camera=(self)');
});

test('the CSP allows the local loopback origins as image sources locally', function () {
    // Locally the app can be browsed on a different port than APP_URL
    // (e.g. php artisan serve on 8018 while APP_URL points at 8000), so
    // dish photos would be cross-origin plain HTTP. The loopback origins
    // are therefore allowed as image sources in local only.
    $this->app->detectEnvironment(fn () => 'local');

    $csp = $this->get('/')->headers->get('Content-Security-Policy');

    expect($csp)->toContain(
        'img-src \'self\' data: blob: https: http://localhost:* http://127.0.0.1:* http://*:5173',
    );
});

test('session cookies are not marked secure outside production', function () {
    // config/session.php derives the secure flag from app()->isProduction(),
    // so local plain-HTTP logins keep working and production enforces HTTPS.
    expect(config('session.secure'))->toBeFalse();
});
