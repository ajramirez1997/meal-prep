import { Link } from '@inertiajs/react';
import { Home, Phone, ShoppingBag, UtensilsCrossed } from 'lucide-react';
import type { LucideIcon } from 'lucide-react';
import { useCurrentUrl } from '@/hooks/use-current-url';
import { siteNavItems } from '@/lib/site-navigation';
import type { Site } from '@/types';

const itemIcons: Record<'home' | 'menu' | 'contact', LucideIcon> = {
    home: Home,
    menu: UtensilsCrossed,
    contact: Phone,
};

/**
 * Mobile-only sticky bottom navigation. Items are at least 44x44px and the
 * layout reserves space for the bar so it never covers prices or buttons.
 */
export default function PublicBottomBar({ site }: { site: Site }) {
    const { isCurrentUrl } = useCurrentUrl();
    const navItems = siteNavItems(site);

    return (
        <nav
            aria-label="Storefront"
            className="fixed inset-x-0 bottom-0 z-40 border-t border-site-muted/20 bg-site-surface pb-[env(safe-area-inset-bottom)] md:hidden"
        >
            <div className="mx-auto flex w-full max-w-md items-stretch gap-1 px-2 py-1.5">
                {navItems.map((item) => {
                    const Icon = itemIcons[item.key];
                    const active = isCurrentUrl(
                        item.href,
                        undefined,
                        !item.exact,
                    );

                    return (
                        <Link
                            key={item.key}
                            href={item.href}
                            aria-current={active ? 'page' : undefined}
                            className={`flex min-h-11 min-w-11 flex-1 flex-col items-center justify-center gap-0.5 rounded-md px-1 text-[11px] font-medium transition-colors ${
                                active
                                    ? 'bg-site-accent/10 text-site-accent'
                                    : 'text-site-muted hover:text-site-accent'
                            }`}
                        >
                            <Icon className="size-5" aria-hidden="true" />
                            {item.label}
                        </Link>
                    );
                })}
                <Link
                    href={`/${site.path}`}
                    className="flex min-h-11 flex-[1.4] items-center justify-center gap-1.5 rounded-full bg-site-accent px-2 text-xs font-semibold text-site-on-accent transition-colors hover:bg-site-accent-strong"
                >
                    <ShoppingBag className="size-4" aria-hidden="true" />
                    Order Now
                </Link>
            </div>
        </nav>
    );
}
