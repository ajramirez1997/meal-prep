<?php

test('the sitemap lists only the indexable URLs', function () {
    $response = $this->get('/sitemap.xml');

    $response->assertOk();

    $xml = $response->getContent();

    expect($xml)->toContain('<loc>'.url('/').'</loc>')
        ->and($xml)->toContain('<loc>'.url('/terms').'</loc>')
        ->and($xml)->toContain('<loc>'.url('/privacy').'</loc>')
        // The three demo storefronts are noindex by design and must never
        // appear in the sitemap.
        ->and($xml)->not->toContain('/onyx')
        ->and($xml)->not->toContain('/leaf')
        ->and($xml)->not->toContain('/sunny')
        ->and($response->headers->get('Content-Type'))->toContain('application/xml');
});

test('the sitemap carries a YYYY-MM-DD lastmod per URL', function () {
    $xml = $this->get('/sitemap.xml')->getContent();

    expect(preg_match_all('/<lastmod>(\d{4}-\d{2}-\d{2})<\/lastmod>/', $xml))->toBe(3);
});

test('robots.txt disallows the app areas and links the sitemap', function () {
    $response = $this->get('/robots.txt');

    $response->assertOk();

    $robots = $response->getContent();

    foreach (['/admin', '/orders', '/order', '/contact-settings', '/login', '/register', '/forgot-password', '/reset-password', '/email'] as $path) {
        expect($robots)->toContain('Disallow: '.$path);
    }

    expect($robots)->toContain('User-agent: *')
        ->and($robots)->toContain('Allow: /')
        ->and($robots)->toContain('Sitemap: ')
        ->and($robots)->toContain('/sitemap.xml')
        ->and($response->headers->get('Content-Type'))->toContain('text/plain');
});

test('the sitemap and robots routes are named', function () {
    expect(route('sitemap'))->toEndWith('/sitemap.xml')
        ->and(route('robots'))->toEndWith('/robots.txt');
});
