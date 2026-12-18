import { Head, usePage } from '@inertiajs/react';
import type { ReactNode } from 'react';

type SiteHeadProps = {
    title: string;
    /** Meta description (also used for Open Graph). Omitted when not given. */
    description?: string;
    /** Image URL for og:image. Relative paths are joined onto the app URL. */
    image?: string | null;
    /** Path (starting with "/") joined onto the app URL for canonical + og:url. */
    canonicalPath?: string;
    /**
     * Robots directive. The three demo storefronts share one menu, so they
     * default to noindex, nofollow until one site is chosen or each moves
     * to its own domain. Indexable pages pass "index, follow".
     */
    robots?: string;
    /**
     * Extra head elements, e.g. the page's JSON-LD script tag. Rendered
     * inside the same <Head> as the tags above.
     */
    children?: ReactNode;
};

/**
 * Shared storefront <Head>: page title, robots directive, meta description,
 * canonical URL and Open Graph / Twitter card tags. Everything is built from
 * props plus the shared appUrl prop, so it renders identically in SSR.
 */
export default function SiteHead({
    title,
    description,
    image,
    canonicalPath,
    robots = 'noindex, nofollow',
    children,
}: SiteHeadProps) {
    const { appUrl } = usePage().props;

    const canonical = canonicalPath === undefined ? null : `${appUrl}${canonicalPath}`;
    const ogImage = image === null || image === undefined || image === ''
        ? null
        : image.startsWith('/') ? `${appUrl}${image}` : image;

    return (
        <Head>
            <title>{title}</title>
            {description && <meta name="description" content={description} />}
            <meta name="robots" content={robots} />
            {canonical && <link rel="canonical" href={canonical} />}
            <meta property="og:title" content={title} />
            {description && (
                <meta property="og:description" content={description} />
            )}
            <meta property="og:type" content="website" />
            {canonical && <meta property="og:url" content={canonical} />}
            {ogImage && <meta property="og:image" content={ogImage} />}
            <meta name="twitter:card" content="summary" />
            {ogImage && <meta name="twitter:image" content={ogImage} />}
            {children}
        </Head>
    );
}
