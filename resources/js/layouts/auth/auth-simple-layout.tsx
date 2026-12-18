import { Link } from '@inertiajs/react';
import AppLogoIcon from '@/components/app-logo-icon';
import SiteFonts from '@/components/public/site-fonts';
import { useAuthSite } from '@/hooks/use-auth-site';
import { authSiteThemeVars } from '@/lib/site-style';
import { home } from '@/routes';
import type { AuthLayoutProps } from '@/types';

/**
 * Shared shell for the auth pages (/login, /register, ...). When the URL
 * carries ?site={key}, the card takes on that storefront's palette, fonts
 * and logo (same CSS-variable approach as the public layout); without it the
 * page keeps its neutral look.
 */
export default function AuthSimpleLayout({
    children,
    title,
    description,
}: AuthLayoutProps) {
    const { site } = useAuthSite();

    return (
        <div
            style={site ? authSiteThemeVars(site) : undefined}
            className={`flex min-h-svh flex-col items-center justify-center gap-6 p-6 md:p-10 ${
                site
                    ? 'bg-site-bg font-site-body text-site-text'
                    : 'bg-background'
            }`}
        >
            {site && <SiteFonts site={site} />}

            <div className="w-full max-w-sm">
                <div className="flex flex-col gap-8">
                    <div className="flex flex-col items-center gap-4">
                        <Link
                            href={site ? `/${site.path}` : home()}
                            className="flex flex-col items-center gap-2 font-medium"
                        >
                            {site ? (
                                <span className="font-site-display text-lg font-bold tracking-wide text-site-accent">
                                    {site.logo}
                                </span>
                            ) : (
                                <div className="mb-1 flex h-9 w-9 items-center justify-center rounded-md">
                                    <AppLogoIcon className="size-9 fill-current text-[var(--foreground)] dark:text-white" />
                                </div>
                            )}
                            <span className="sr-only">{title}</span>
                        </Link>

                        {site && (
                            <p className="text-center text-sm text-site-muted">
                                Ordering from {site.name}
                            </p>
                        )}

                        <div className="space-y-2 text-center">
                            <h1 className="text-xl font-medium">{title}</h1>
                            <p className="text-center text-sm text-muted-foreground">
                                {description}
                            </p>
                        </div>
                    </div>
                    {children}
                </div>
            </div>
        </div>
    );
}
