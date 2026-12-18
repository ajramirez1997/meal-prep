import { usePage } from '@inertiajs/react';
import type { Site } from '@/types';

export type AuthSiteContext = {
    /**
     * The storefront to theme the auth card with, resolved from ?site= —
     * null when absent or unknown, so the page falls back to the neutral
     * look.
     */
    site: Site | null;
    /** The raw ?site= value, used to carry the context through links. */
    siteKey: string | null;
    /**
     * The raw ?redirect= value (e.g. /onyx/order). The login and register
     * forms post this as a hidden input so the post-auth redirect can honor
     * the "order after signing in" flow.
     */
    redirect: string | null;
};

/**
 * The storefront context carried on the auth URLs (/login?site=onyx&redirect=
 * /onyx/order). Auth pages are global, so the ?site= query param selects which
 * storefront's palette, fonts and logo the shared auth layout applies, and
 * ?redirect= rides along through the forms. Reads window.location.search
 * client-side, guarded for SSR (first paint renders the neutral look before
 * hydration on the server).
 */
export function useAuthSite(): AuthSiteContext {
    const { sites } = usePage().props;

    const search =
        typeof window === 'undefined'
            ? null
            : new URLSearchParams(window.location.search);
    const siteKey = search?.get('site') || null;
    const redirect = search?.get('redirect') || null;
    const site = (siteKey !== null && sites[siteKey]) || null;

    return { site, siteKey, redirect };
}
