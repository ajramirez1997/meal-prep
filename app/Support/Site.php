<?php

namespace App\Support;

/**
 * Typed wrapper around a single storefront entry from config/sites.php.
 *
 * Instances are immutable value objects. The currently resolved site is held
 * statically and set by App\Http\Middleware\ResolveSite on every request that
 * runs under a storefront prefix.
 *
 * @phpstan-type SiteNav array{home: string, menu: string, contact: string}
 * @phpstan-type SitePalette array{bg: string, surface: string, accent: string, accent-strong: string, on-accent: string, text: string, muted: string, cream: string}
 * @phpstan-type SiteFonts array{display: string, body: string}
 * @phpstan-type SiteHero array{heading_line_1: string, heading_line_2: string, intro: string}
 * @phpstan-type SiteConfig array{key: string, name: string, path: string, domain: string|null, order_style: string, logo: string, tagline: string, nav: SiteNav, palette: SitePalette, fonts: SiteFonts, hero: SiteHero}
 */
final readonly class Site
{
    /**
     * @param  SiteConfig  $config
     */
    public function __construct(private array $config) {}

    public function key(): string
    {
        return $this->config['key'];
    }

    public function name(): string
    {
        return $this->config['name'];
    }

    public function path(): string
    {
        return $this->config['path'];
    }

    public function domain(): ?string
    {
        return $this->config['domain'];
    }

    /**
     * The ordering flow this storefront uses: menu, calorie or hybrid.
     */
    public function orderStyle(): string
    {
        return $this->config['order_style'];
    }

    public function logo(): string
    {
        return $this->config['logo'];
    }

    public function tagline(): string
    {
        return $this->config['tagline'];
    }

    /**
     * @return SiteNav
     */
    public function nav(): array
    {
        return $this->config['nav'];
    }

    /**
     * @return SitePalette
     */
    public function palette(): array
    {
        return $this->config['palette'];
    }

    /**
     * @return SiteFonts
     */
    public function fonts(): array
    {
        return $this->config['fonts'];
    }

    /**
     * @return SiteHero
     */
    public function hero(): array
    {
        return $this->config['hero'];
    }

    /**
     * The full site configuration, e.g. for Inertia shared props.
     *
     * @return SiteConfig
     */
    public function toArray(): array
    {
        return $this->config;
    }

    /**
     * All configured sites, in declaration order.
     *
     * @return array<int, Site>
     */
    public static function all(): array
    {
        $sites = [];

        /** @var array<array-key, SiteConfig> $configured */
        $configured = (array) config('sites.sites', []);

        foreach ($configured as $config) {
            $sites[] = new self($config);
        }

        return $sites;
    }

    /**
     * Find a site by its URL path prefix or config key.
     */
    public static function resolve(string $pathPrefix): ?Site
    {
        foreach (self::all() as $site) {
            if ($site->path() === $pathPrefix || $site->key() === $pathPrefix) {
                return $site;
            }
        }

        return null;
    }

    /**
     * The site resolved for the current request, if any.
     */
    public static function current(): ?Site
    {
        return CurrentSite::get();
    }

    public static function setCurrent(?Site $site): void
    {
        CurrentSite::set($site);
    }
}
