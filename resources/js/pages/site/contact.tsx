import ContactForm from '@/components/public/contact/contact-form';
import ContactInfo from '@/components/public/contact/contact-info';
import SiteHead from '@/components/public/site-head';
import { useSite } from '@/hooks/use-site';
import { isDarkColor } from '@/lib/site-style';
import type { SiteContactDetails, SiteDeliveryArea } from '@/types';

type Props = {
    contact: SiteContactDetails;
    areas: SiteDeliveryArea[];
    /** True when redirected back after a sent (or trapped) message. */
    sent: boolean;
};

/**
 * The shared storefront contact page. The info column (phone, email,
 * address, hours, socials, map, delivery areas) and the form are themed by
 * the site prop, so all three storefronts render from this one component.
 */
export default function SiteContact({ contact, areas, sent }: Props) {
    const site = useSite();

    return (
        <>
            <SiteHead
                title={`Contact Us — ${site.name}`}
                description={`Questions about the ${site.name} menu, plans or delivery? Send us a message — we reply quickly during opening hours.`}
                canonicalPath={`/${site.path}/contact`}
            />

            <section
                aria-labelledby="contact-heading"
                className="bg-site-accent/10 py-10 md:py-16"
            >
                <div className="mx-auto w-full max-w-6xl px-4 sm:px-6 ">
                    <h1
                        id="contact-heading"
                        className="font-site-display text-3xl leading-tight font-bold text-site-text md:text-5xl"
                    >
                        {site.nav.contact}
                    </h1>
                    <p className="mt-3 max-w-xl text-base leading-relaxed text-site-muted">
                        Questions about the {site.name} menu, plans or delivery? Send
                        us a message — we reply quickly during opening hours.
                    </p>
                </div>
            </section>

            {/* data-site-dark gives the form's validation messages their
                legible partner shades on dark storefronts (see app.css). */}
            <section
                data-site-dark={isDarkColor(site.palette.bg) ? 'true' : undefined}
                className="mx-auto w-full max-w-6xl px-4 py-8 sm:px-6 md:py-12"
            >
                {/* items-start keeps the form card at its natural height —
                    without it the grid stretches it down to the taller
                    Delivery areas column. */}
                <div className="grid items-start gap-4 md:grid-cols-2 md:gap-6">
                    <ContactInfo contact={contact} areas={areas} />
                    <ContactForm sent={sent} />
                </div>
            </section>
        </>
    );
}
