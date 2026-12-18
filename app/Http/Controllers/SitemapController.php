<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * SEO surfaces (Phase 5): sitemap.xml and robots.txt, both served by route
 * instead of static files so URLs and the sitemap link follow the request
 * root.
 *
 * Only three URLs are indexable right now: the launcher and the legal
 * pages. The three demo storefronts share one menu and stay robots
 * noindex by design (spec: duplicate-content risk until one site is chosen
 * or each gets its own domain), so they are deliberately absent from the
 * sitemap.
 */
class SitemapController extends Controller
{
    /**
     * Indexable URLs mapped to the source file their lastmod comes from.
     *
     * @var list<array{loc: string, file: string}>
     */
    private const PAGES = [
        ['loc' => '/', 'file' => 'welcome.tsx'],
        ['loc' => '/terms', 'file' => 'terms.tsx'],
        ['loc' => '/privacy', 'file' => 'privacy.tsx'],
    ];

    public function index(): Response
    {
        $entries = '';

        foreach (self::PAGES as $page) {
            $entries .= '  <url>'.PHP_EOL
                .'    <loc>'.htmlspecialchars(url($page['loc']), ENT_XML1).'</loc>'.PHP_EOL
                .'    <lastmod>'.$this->lastMod($page['file']).'</lastmod>'.PHP_EOL
                .'  </url>'.PHP_EOL;
        }

        $xml = '<?xml version="1.0" encoding="UTF-8"?>'.PHP_EOL
            .'<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">'.PHP_EOL
            .$entries
            .'</urlset>'.PHP_EOL;

        return response($xml, 200, ['Content-Type' => 'application/xml; charset=UTF-8']);
    }

    /**
     * robots.txt: keep crawlers out of the app areas, allow the public
     * storefront surface and point at the sitemap on the request root.
     */
    public function robots(Request $request): Response
    {
        $lines = [
            'User-agent: *',
            'Disallow: /admin',
            'Disallow: /orders',
            'Disallow: /order',
            'Disallow: /contact-settings',
            'Disallow: /login',
            'Disallow: /register',
            'Disallow: /forgot-password',
            'Disallow: /reset-password',
            'Disallow: /email',
            'Allow: /',
            '',
            'Sitemap: '.$request->getSchemeAndHttpHost().'/sitemap.xml',
        ];

        return response(
            implode(PHP_EOL, $lines).PHP_EOL,
            200,
            ['Content-Type' => 'text/plain; charset=UTF-8'],
        );
    }

    /**
     * A YYYY-MM-DD lastmod taken from the page source's modification time,
     * falling back to today when the source file is unavailable.
     */
    private function lastMod(string $file): string
    {
        $path = resource_path('js/pages/'.$file);

        $time = is_file($path) ? filemtime($path) : false;

        return $time === false ? now()->toDateString() : date('Y-m-d', $time);
    }
}
