import { login } from '@/routes';
import type { Site } from '@/types';

export type SiteNavItem = {
    key: 'home' | 'menu' | 'contact';
    label: string;
    href: string;
    /**
     * Match the URL exactly instead of by prefix when deciding the active state.
     */
    exact: boolean;
};

/**
 * The shared storefront nav entries built from the site's configured labels,
 * pointing at its prefixed routes (e.g. /onyx/menu-plans).
 */
export function siteNavItems(site: Site): SiteNavItem[] {
    return [
        { key: 'home', label: site.nav.home, href: `/${site.path}`, exact: true },
        { key: 'menu', label: site.nav.menu, href: `/${site.path}/menu-plans`, exact: false },
        { key: 'contact', label: site.nav.contact, href: `/${site.path}/contact`, exact: false },
    ];
}

/**
 * Where an Order Now action leads. Signed-in users go straight into the
 * ordering wizard (optionally with a preselected dish); guests are sent to
 * login first, carrying this site's key and the order destination so the
 * storefront theme and the "continue ordering" flow survive the login.
 */
export function siteOrderHref(
    site: Site,
    isAuthenticated: boolean,
    dishSlug?: string,
): string {
    const target = `/${site.path}/order${
        dishSlug ? `?dish=${encodeURIComponent(dishSlug)}` : ''
    }`;

    if (isAuthenticated) {
        return target;
    }

    return login.url({ query: { site: site.key, redirect: target } });
}
