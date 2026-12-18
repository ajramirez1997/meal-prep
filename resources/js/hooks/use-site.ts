import { usePage } from '@inertiajs/react';
import type { Site } from '@/types';

/**
 * Returns the storefront shared prop for the current page. Only pages served
 * under a site-prefixed route (/onyx, /leaf, /sunny) have one.
 */
export function useSite(): Site {
    const { site } = usePage().props;

    if (!site) {
        throw new Error('No storefront was resolved for this page.');
    }

    return site;
}
