import { siteFontUrl } from '@/lib/site-style';
import type { Site } from '@/types';

/**
 * Loads a storefront's Google Fonts (display + body). One <link> per unique
 * family, keyed by family name so repeated families are never loaded twice.
 */
export default function SiteFonts({ site }: { site: Site }) {
    const families = Array.from(new Set([site.fonts.display, site.fonts.body]));

    return (
        <>
            {families.map((family) => (
                <link
                    key={family}
                    rel="stylesheet"
                    href={siteFontUrl(family)}
                />
            ))}
        </>
    );
}
