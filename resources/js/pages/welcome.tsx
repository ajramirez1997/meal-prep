import { Link } from '@inertiajs/react';
import { login, privacy, register, terms } from '@/routes';
import SiteHead from '@/components/public/site-head';
import type { Site } from '@/types';

type Props = {
    sites: Site[];
};

/**
 * Temporary launcher listing the demo storefronts. Replaced by a real landing
 * experience in Phase 2.
 */
export default function Welcome({ sites }: Props) {
    return (
        <>
            <SiteHead
                title="Demo storefronts"
                description="Three demo meal-prep storefronts share one backend. Each has its own look, fonts and ordering flow."
                canonicalPath="/"
                robots="index, follow"
            />
            <div className="flex min-h-screen flex-col bg-background text-foreground">
                <header className="flex items-center justify-between px-4 py-4 sm:px-6">
                    <span className="text-sm font-semibold tracking-wide">
                        Meal Prep Platform
                    </span>
                    <nav className="flex items-center gap-4 text-sm">
                        <Link
                            href={login()}
                            className="text-muted-foreground transition-colors hover:text-foreground"
                        >
                            Log in
                        </Link>
                        <Link
                            href={register()}
                            className="text-muted-foreground transition-colors hover:text-foreground"
                        >
                            Register
                        </Link>
                    </nav>
                </header>

                <main className="flex flex-1 flex-col items-center justify-center px-4 py-10">
                    <h1 className="text-3xl font-bold tracking-tight md:text-4xl">
                        Pick a storefront
                    </h1>
                    <p className="mt-2 max-w-md text-center text-sm text-muted-foreground">
                        Three demo storefronts share one backend. Each has its
                        own look, fonts and ordering flow.
                    </p>

                    <div className="mt-8 grid w-full max-w-3xl gap-4 sm:grid-cols-3">
                        {sites.map((site) => (
                            <Link
                                key={site.key}
                                href={`/${site.path}`}
                                className="group flex flex-col gap-1.5 rounded-xl border border-border bg-card p-5 transition-shadow hover:shadow-md"
                            >
                                <span className="text-[11px] font-medium tracking-widest text-muted-foreground uppercase">
                                    /{site.path}
                                </span>
                                <span className="text-lg font-semibold">
                                    {site.name}
                                </span>
                                <span className="text-sm text-muted-foreground">
                                    {site.tagline}
                                </span>
                                <span className="mt-3 text-sm font-medium text-primary group-hover:underline">
                                    Visit storefront →
                                </span>
                            </Link>
                        ))}
                    </div>
                </main>

                <footer className="px-4 pb-6 text-center text-xs text-muted-foreground sm:px-6">
                    <Link
                        href={terms()}
                        className="transition-colors hover:text-foreground"
                    >
                        Terms
                    </Link>
                    <span className="mx-2">·</span>
                    <Link
                        href={privacy()}
                        className="transition-colors hover:text-foreground"
                    >
                        Privacy
                    </Link>
                    <span className="mx-2">—</span>
                    Temporary launcher for the demo build.
                </footer>
            </div>
        </>
    );
}
