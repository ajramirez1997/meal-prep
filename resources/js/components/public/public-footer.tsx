import { Link } from '@inertiajs/react';
import { Facebook, MessageCircle, Send } from 'lucide-react';
import { privacy, terms } from '@/routes';
import { siteNavItems } from '@/lib/site-navigation';
import type { Site } from '@/types';

type PublicFooterProps = {
    site: Site;
    socials?: { facebook: string | null; messenger: string | null };
};

/**
 * Shared storefront footer (Ref 4): newsletter bar, divider, link columns,
 * divider, then logo, social links, small links and copyright. The newsletter
 * form is a non-functional placeholder until Phase 3.
 */
export default function PublicFooter({ site, socials }: PublicFooterProps) {
    const navItems = siteNavItems(site);

    return (
        <footer className="border-t border-site-muted/20 bg-site-surface pb-[calc(4.5rem+env(safe-area-inset-bottom))] md:pb-0">
            {/* Newsletter bar — sign-ups open with the promotions phase,
                so the control is disabled until then instead of silently
                doing nothing. */}
            <div className="mx-auto w-full max-w-6xl px-4 py-10 sm:px-6 md:py-12">
                <div className="flex flex-col gap-4 rounded-2xl bg-site-accent/10 p-6 md:flex-row md:items-center md:justify-between md:p-8">
                    <div>
                        <h2 className="font-site-display text-lg font-bold text-site-text md:text-xl">
                            Get fresh menus in your inbox
                        </h2>
                        <p className="mt-1 text-sm text-site-muted">
                            Weekly dish drops and promotions from {site.name}.
                            Sign-ups open soon.
                        </p>
                    </div>
                    <form
                        className="flex w-full max-w-md gap-2"
                        onSubmit={(event) => event.preventDefault()}
                    >
                        <label htmlFor="newsletter-email" className="sr-only">
                            Email address
                        </label>
                        <input
                            id="newsletter-email"
                            type="email"
                            name="email"
                            autoComplete="email"
                            disabled
                            placeholder="you@example.com"
                            aria-describedby="newsletter-soon"
                            className="h-11 w-full min-w-0 rounded-full border border-site-muted/30 bg-site-bg px-4 text-sm text-site-text placeholder:text-site-muted focus:border-site-accent focus:outline-none disabled:cursor-not-allowed disabled:opacity-60"
                        />
                        <button
                            type="submit"
                            disabled
                            aria-disabled="true"
                            className="inline-flex h-11 shrink-0 cursor-not-allowed items-center gap-1.5 rounded-full bg-site-accent px-5 text-sm font-semibold text-site-on-accent opacity-60"
                        >
                            <Send className="size-4" aria-hidden="true" />
                            Coming soon
                        </button>
                        <span id="newsletter-soon" className="sr-only">
                            Newsletter sign-ups are not open yet.
                        </span>
                    </form>
                </div>

                <div className="my-8 h-px bg-site-muted/20" aria-hidden="true" />

                {/* Link columns. */}
                <div className="grid gap-8 sm:grid-cols-3">
                    <nav aria-label="Storefront links">
                        <p className="text-xs font-bold tracking-[0.2em] text-site-muted uppercase">
                            Explore
                        </p>
                        <ul className="mt-3 space-y-2">
                            {navItems.map((item) => (
                                <li key={item.key}>
                                    <Link
                                        href={item.href}
                                        className="text-sm text-site-muted transition-colors hover:text-site-accent"
                                    >
                                        {item.label}
                                    </Link>
                                </li>
                            ))}
                        </ul>
                    </nav>
                    <nav aria-label="Legal links">
                        <p className="text-xs font-bold tracking-[0.2em] text-site-muted uppercase">
                            Legal
                        </p>
                        <ul className="mt-3 space-y-2">
                            <li>
                                <Link
                                    href={terms()}
                                    className="text-sm text-site-muted transition-colors hover:text-site-accent"
                                >
                                    Terms and Conditions
                                </Link>
                            </li>
                            <li>
                                <Link
                                    href={privacy()}
                                    className="text-sm text-site-muted transition-colors hover:text-site-accent"
                                >
                                    Privacy Policy
                                </Link>
                            </li>
                        </ul>
                    </nav>
                    <div>
                        <p className="text-xs font-bold tracking-[0.2em] text-site-muted uppercase">
                            {site.name}
                        </p>
                        <p className="mt-3 text-sm leading-relaxed text-site-muted">
                            {site.tagline} Serving Cavite with chef-prepared meals,
                            delivered daily.
                        </p>
                    </div>
                </div>

                <div className="my-8 h-px bg-site-muted/20" aria-hidden="true" />

                {/* Logo + social links grouped on the left; small links and
                    copyright on the right. */}
                <div className="flex flex-col items-center justify-between gap-3 text-center sm:flex-row sm:text-left">
                    <div className="flex flex-col items-center gap-3 sm:flex-row sm:gap-3">
                        <Link
                            href={`/${site.path}`}
                            className="font-site-display text-base font-bold tracking-wide text-site-text"
                        >
                            {site.logo}
                        </Link>

                        {socials && (socials.facebook || socials.messenger) && (
                            <div className="flex items-center gap-2">
                                {socials.facebook && (
                                    <a
                                        href={socials.facebook}
                                        target="_blank"
                                        rel="noopener noreferrer"
                                        aria-label={`${site.name} on Facebook`}
                                        className="flex size-11 items-center justify-center rounded-full border border-site-muted/30 text-site-muted transition-colors hover:border-site-accent hover:text-site-accent"
                                    >
                                        <Facebook className="size-4" aria-hidden="true" />
                                    </a>
                                )}
                                {socials.messenger && (
                                    <a
                                        href={socials.messenger}
                                        target="_blank"
                                        rel="noopener noreferrer"
                                        aria-label={`${site.name} on Messenger`}
                                        className="flex size-11 items-center justify-center rounded-full border border-site-muted/30 text-site-muted transition-colors hover:border-site-accent hover:text-site-accent"
                                    >
                                        <MessageCircle className="size-4" aria-hidden="true" />
                                    </a>
                                )}
                            </div>
                        )}
                    </div>

                    <div className="flex flex-col items-center gap-2 sm:flex-row sm:gap-4">
                        <div className="flex items-center gap-4 text-xs text-site-muted">
                            <Link href={terms()} className="transition-colors hover:text-site-accent">
                                Terms
                            </Link>
                            <Link href={privacy()} className="transition-colors hover:text-site-accent">
                                Privacy
                            </Link>
                        </div>
                        <p className="text-xs text-site-muted">
                            © {new Date().getFullYear()} {site.name}. Demo storefront.
                        </p>
                    </div>
                </div>
            </div>
        </footer>
    );
}
