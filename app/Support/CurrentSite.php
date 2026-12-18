<?php

namespace App\Support;

/**
 * Holds the storefront resolved for the current request. Kept in its own
 * holder because PHP readonly classes cannot declare mutable static state;
 * Site::current() and Site::setCurrent() delegate here.
 */
final class CurrentSite
{
    private static ?Site $site = null;

    public static function get(): ?Site
    {
        return self::$site;
    }

    public static function set(?Site $site): void
    {
        self::$site = $site;
    }
}
