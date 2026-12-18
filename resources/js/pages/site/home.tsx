import { usePage } from '@inertiajs/react';
import HowItWorks from '@/components/public/how-it-works';
import PopularCarousel from '@/components/public/popular-carousel';
import PromoBar from '@/components/public/promo-bar';
import SiteHead from '@/components/public/site-head';
import SiteHero from '@/components/public/hero/site-hero';
import OnyxHero from '@/components/public/hero/onyx-hero';
import SunnyHero from '@/components/public/hero/sunny-hero';
import OnyxSelection from '@/components/public/signature/onyx-selection';
import LeafHelper from '@/components/public/signature/leaf-helper';
import SunnyBuilder from '@/components/public/signature/sunny-builder';
import Testimonials from '@/components/public/testimonials';
import { useSite } from '@/hooks/use-site';
import { siteOrderHref } from '@/lib/site-navigation';
import type {
    SiteBusinessContact,
    SiteBusinessHours,
    SiteDish,
    SitePromotion,
    SiteTestimonial,
} from '@/types';

type Props = {
    promotion: SitePromotion | null;
    bestSellers: SiteDish[];
    popular: SiteDish[];
    testimonials: SiteTestimonial[];
    businessHours: SiteBusinessHours;
    contact: SiteBusinessContact;
};

/**
 * The shared storefront home page. Sections are composed per site: each
 * storefront gets its own unique hero (Leaf = approved Ref 3 layout, Onyx =
 * premium editorial, Sunny = playful color-block) and signature section
 * (countdown / calorie helper / box builder).
 */
export default function SiteHome({
    promotion,
    bestSellers,
    popular,
    testimonials,
    businessHours,
    contact,
}: Props) {
    const site = useSite();
    const { auth, appUrl } = usePage().props;

    // Signed-in users go straight into the ordering wizard; guests go to
    // login first, carrying the site and the order destination so they land
    // back in the flow after signing in.
    const orderHref = siteOrderHref(site, auth.user !== null);

    // Restaurant JSON-LD (Phase 5), built only from the seeded demo
    // settings so nothing here is invented: name/url from the site config,
    // telephone/address from the admin-editable settings. "<" is escaped
    // so settings values can never close the script tag early.
    const restaurantLd = JSON.stringify({
        '@context': 'https://schema.org',
        '@type': 'Restaurant',
        name: site.name,
        url: `${appUrl}/${site.path}`,
        ...(contact.phone ? { telephone: contact.phone } : {}),
        ...(contact.address ? { address: contact.address } : {}),
    }).replace(/</g, '\\u003c');

    return (
        <>
            <SiteHead
                title={`${site.name} · ${site.tagline}`}
                description={site.tagline}
                canonicalPath={`/${site.path}`}
                image={
                    bestSellers.find((dish) => dish.image_path !== null)
                        ?.image_path ?? null
                }
            >
                {/* Demo data: real business details land when one storefront
                    is chosen and its settings are curated. */}
                <script
                    type="application/ld+json"
                    dangerouslySetInnerHTML={{ __html: restaurantLd }}
                />
            </SiteHead>

            {promotion && <PromoBar promotion={promotion} />}

            {site.key === 'onyx' ? (
                <OnyxHero dishes={bestSellers} promotion={promotion} orderHref={orderHref} />
            ) : site.key === 'sunny' ? (
                <SunnyHero dishes={bestSellers} />
            ) : (
                <SiteHero dishes={bestSellers} promotion={promotion} orderHref={orderHref} />
            )}

            <HowItWorks businessHours={businessHours} />

            <div className="bg-site-accent/5">
                <PopularCarousel dishes={popular} />
            </div>

            <Testimonials testimonials={testimonials} />

            {site.key === 'onyx' && (
                <OnyxSelection
                    dishes={bestSellers}
                    cutoffTime={businessHours.cutoff_time}
                    orderHref={orderHref}
                />
            )}
            {site.key === 'leaf' && <LeafHelper planHref={`/${site.path}/menu-plans`} />}
            {site.key === 'sunny' && (
                <SunnyBuilder dishes={popular} boxHref={`/${site.path}/menu-plans`} />
            )}
        </>
    );
}
