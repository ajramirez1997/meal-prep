import { Bike, Clock, Facebook, Mail, MapPin, MessageCircle, Phone } from 'lucide-react';
import type { LucideIcon } from 'lucide-react';
import { useSite } from '@/hooks/use-site';
import type { SiteContactDetails, SiteDeliveryArea } from '@/types';

type InfoRow = {
    icon: LucideIcon;
    label: string;
    value: string;
    /** Renders the value as a link with this href when set. */
    href?: string;
    /** Marks the link as external (opens in a new tab). */
    external?: boolean;
};

type Props = {
    contact: SiteContactDetails;
    areas: SiteDeliveryArea[];
};

/**
 * Storefront contact card: phone, email, address, opening hours and social
 * links, plus the map embed and delivery-area card. Everything is themed by
 * the site prop via the shared site-* utilities.
 */
export default function ContactInfo({ contact, areas }: Props) {
    const site = useSite();

    const rows: InfoRow[] = [];

    if (contact.phone) {
        rows.push({
            icon: Phone,
            label: 'Phone',
            value: contact.phone,
            // Strip spaces and separators so mobile dials the number directly.
            href: `tel:${contact.phone.replace(/[^+\d]/g, '')}`,
        });
    }

    if (contact.email) {
        rows.push({
            icon: Mail,
            label: 'Email',
            value: contact.email,
            href: `mailto:${contact.email}`,
        });
    }

    if (contact.address) {
        rows.push({ icon: MapPin, label: 'Address', value: contact.address });
    }

    if (contact.openingHours) {
        rows.push({
            icon: Clock,
            label: 'Opening hours',
            value: contact.openingHours,
        });
    }

    return (
        <div className="flex flex-col gap-4 md:gap-6">
            <div className="rounded-2xl bg-site-surface p-5 shadow-sm md:p-6">
                <h2 className="font-site-display text-xl font-bold text-site-text md:text-2xl">
                    Get in touch
                </h2>

                <ul className="mt-4 grid gap-4">
                    {rows.map((row) => {
                        const Icon = row.icon;

                        return (
                            <li key={row.label} className="flex items-start gap-3">
                                <span className="flex size-10 shrink-0 items-center justify-center rounded-full bg-site-accent/12 text-site-accent">
                                    <Icon className="size-5" aria-hidden="true" />
                                </span>
                                <span className="grid gap-0.5">
                                    <span className="text-[11px] font-bold tracking-[0.15em] text-site-muted uppercase">
                                        {row.label}
                                    </span>
                                    {row.href ? (
                                        <a
                                            href={row.href}
                                            {...(row.external
                                                ? { target: '_blank', rel: 'noopener noreferrer' }
                                                : {})}
                                            className="text-base font-semibold break-words text-site-text underline-offset-2 hover:text-site-accent hover:underline"
                                        >
                                            {row.value}
                                        </a>
                                    ) : (
                                        <span className="text-base leading-snug break-words text-site-text">
                                            {row.value}
                                        </span>
                                    )}
                                </span>
                            </li>
                        );
                    })}
                </ul>

                {(contact.facebook || contact.messenger) && (
                    <div className="mt-5 flex flex-wrap gap-2.5">
                        {contact.facebook && (
                            <a
                                href={contact.facebook}
                                target="_blank"
                                rel="noopener noreferrer"
                                className="inline-flex min-h-11 items-center gap-2 rounded-full bg-site-accent px-5 text-sm font-bold text-site-on-accent transition-colors hover:bg-site-accent-strong"
                            >
                                <Facebook className="size-4" aria-hidden="true" />
                                Facebook
                            </a>
                        )}
                        {contact.messenger && (
                            <a
                                href={contact.messenger}
                                target="_blank"
                                rel="noopener noreferrer"
                                className="inline-flex min-h-11 items-center gap-2 rounded-full border border-site-accent/30 px-5 text-sm font-bold text-site-accent transition-colors hover:bg-site-accent/10"
                            >
                                <MessageCircle className="size-4" aria-hidden="true" />
                                Messenger
                            </a>
                        )}
                    </div>
                )}
            </div>

            {contact.mapQuery && (
                <iframe
                    title={`Map showing ${site.name}`}
                    src={`https://maps.google.com/maps?q=${encodeURIComponent(contact.mapQuery)}&output=embed`}
                    className="h-64 w-full rounded-2xl border-0 shadow-sm md:h-80"
                    loading="lazy"
                    referrerPolicy="no-referrer-when-downgrade"
                />
            )}

            <div className="rounded-2xl bg-site-surface p-5 shadow-sm md:p-6">
                <h2 className="font-site-display text-xl font-bold text-site-text md:text-2xl">
                    Delivery areas
                </h2>

                {areas.length > 0 ? (
                    <ul className="mt-3 divide-y divide-site-muted/15">
                        {areas.map((area) => (
                            <li
                                key={`${area.name}-${area.province ?? ''}`}
                                className="flex items-baseline justify-between gap-4 py-2.5"
                            >
                                <span className="text-sm font-medium text-site-text">
                                    {area.name}
                                    {area.province && (
                                        <span className="text-site-muted">, {area.province}</span>
                                    )}
                                </span>
                                <span className="text-sm font-bold text-site-accent">
                                    {area.fee}
                                </span>
                            </li>
                        ))}
                    </ul>
                ) : (
                    <p className="mt-3 text-sm leading-relaxed text-site-muted">
                        We deliver across Cavite — message us to confirm your area.
                    </p>
                )}

                {/* The cream note is a light surface on every storefront
                    (including dark Onyx), so it always uses dark ink. */}
                <p className="mt-4 flex items-start gap-2 rounded-xl bg-site-accent/10 p-3 text-xs leading-relaxed md:text-sm">
                    <Bike className="mt-0.5 size-4 shrink-0 text-site-accent" aria-hidden="true" />
                    Outside these areas? An additional fee applies — order anyway and we'll
                    confirm.
                </p>
            </div>
        </div>
    );
}
