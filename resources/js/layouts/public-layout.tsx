import ChatWidget from '@/components/public/chat/chat-widget';
import PublicBottomBar from '@/components/public/public-bottom-bar';
import PublicFooter from '@/components/public/public-footer';
import PublicHeader from '@/components/public/public-header';
import SiteFonts from '@/components/public/site-fonts';
import { usePage } from '@inertiajs/react';
import { useSite } from '@/hooks/use-site';
import { siteStyleVars } from '@/lib/site-style';

/**
 * Storefront shell. The wrapper div feeds the site's palette and fonts into
 * the CSS custom properties behind the site-* Tailwind utilities, so all
 * storefront styling flows from the shared "site" prop — no hardcoded colors.
 */
export default function PublicLayout({
    children,
}: {
    children: React.ReactNode;
}) {
    const site = useSite();
    const { chatEnabled, socials } = usePage().props;

    return (
        <div
            style={siteStyleVars(site)}
            className="flex min-h-screen flex-col bg-site-bg font-site-body text-site-text"
        >
            <SiteFonts site={site} />
            <PublicHeader site={site} />
            {/* Bottom padding keeps mobile content clear of the fixed bottom bar. */}
            <main className="flex-1 pb-[calc(5.5rem+env(safe-area-inset-bottom))] md:pb-0">
                {children}
            </main>
            <PublicFooter site={site} socials={socials} />
            <PublicBottomBar site={site} />
            {/* Chat bubble + panel: offset above the bottom bar so they
                never cover it, prices or buttons. Rendered only when the
                Messenger relay is enabled (needs a public HTTPS URL for
                Meta's webhook — see README). */}
            {chatEnabled && <ChatWidget />}
        </div>
    );
}
