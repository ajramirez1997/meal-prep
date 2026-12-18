import { Link, router, usePage } from '@inertiajs/react';
import {
    ChevronDown,
    LogOut,
    Menu,
    Package,
    ShoppingBag,
    UserRound,
} from 'lucide-react';
import { useState } from 'react';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuLabel,
    DropdownMenuSeparator,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import {
    Sheet,
    SheetContent,
    SheetDescription,
    SheetTitle,
    SheetTrigger,
} from '@/components/ui/sheet';
import { useCurrentUrl } from '@/hooks/use-current-url';
import { useMobileNavigation } from '@/hooks/use-mobile-navigation';
import { siteNavItems, siteOrderHref } from '@/lib/site-navigation';
import { siteStyleVars } from '@/lib/site-style';
import { login, logout, register } from '@/routes';
import { edit } from '@/routes/profile';
import type { Site } from '@/types';

export default function PublicHeader({ site }: { site: Site }) {
    const { auth } = usePage().props;
    const { isCurrentUrl } = useCurrentUrl();
    const [mobileMenuOpen, setMobileMenuOpen] = useState(false);
    const cleanupMobileNav = useMobileNavigation();

    const user = auth.user ?? null;
    const isAuthenticated = user !== null;
    const isAdmin = isAuthenticated && user.role === 'admin';
    const navItems = siteNavItems(site);

    // Signed-in users go straight to the ordering wizard; guests are sent to
    // login first, carrying the site and the order destination with them.
    const orderHref = siteOrderHref(site, isAuthenticated);
    // Role-aware profile link: admins manage their account in the admin
    // shell's settings area; customers use the storefront profile page.
    const profileHref = isAdmin ? edit() : `/${site.path}/profile`;
    // Guest links carry the storefront so the auth pages match its theme.
    const loginHref = login.url({ query: { site: site.key } });
    const registerHref = register.url({ query: { site: site.key } });

    const isActive = (href: string, exact: boolean) =>
        isCurrentUrl(href, undefined, !exact);

    const closeMobileMenu = () => {
        cleanupMobileNav();
        setMobileMenuOpen(false);
    };

    const handleLogout = () => {
        cleanupMobileNav();
        setMobileMenuOpen(false);
        router.flushAll();
    };

    const guestLinkClass =
        'rounded-md px-3 py-2 text-sm font-medium text-site-muted transition-colors hover:text-site-accent';

    /**
     * The account dropdown is portaled outside the themed wrapper, so it
     * carries the site's CSS variables itself — otherwise Onyx gets a
     * default white popover.
     */
    const themedDropdownClass =
        'w-56 border-site-muted/20 bg-site-bg text-site-text';

    /**
     * Radix renders a close button without padding; give it a 44px touch
     * target without editing the shared ui/sheet primitive.
     */
    const sheetCloseClass =
        '[&>[data-slot=sheet-close]]:grid [&>[data-slot=sheet-close]]:size-11 [&>[data-slot=sheet-close]]:place-items-center [&>[data-slot=sheet-close]]:rounded-full';

    return (
        <header className="border-b border-site-muted/20 bg-site-bg">
            <div className="mx-auto flex h-14 w-full max-w-6xl items-center justify-between gap-3 px-4 md:h-16 md:px-6">
                <Link
                    href={`/${site.path}`}
                    className="font-site-display text-lg font-bold tracking-wide text-site-text md:text-xl"
                >
                    {site.logo}
                </Link>

                <nav className="hidden items-center gap-1 md:flex">
                    {navItems.map((item) => (
                        <Link
                            key={item.key}
                            href={item.href}
                            className={`rounded-md px-3 py-2 text-sm font-medium transition-colors ${
                                isActive(item.href, item.exact)
                                    ? 'bg-site-accent/10 text-site-accent'
                                    : 'text-site-muted hover:text-site-accent'
                            }`}
                        >
                            {item.label}
                        </Link>
                    ))}
                    {isAdmin && (
                        <Link
                            href="/admin"
                            className="rounded-md px-3 py-2 text-sm font-medium text-site-muted transition-colors hover:text-site-accent"
                        >
                            Admin
                        </Link>
                    )}
                </nav>

                <div className="flex items-center gap-1 md:gap-2">
                    {user === null ? (
                        <div className="hidden items-center gap-1 md:flex">
                            <Link href={loginHref} className={guestLinkClass}>
                                Log in
                            </Link>
                            <Link
                                href={registerHref}
                                className={guestLinkClass}
                            >
                                Sign up
                            </Link>
                        </div>
                    ) : (
                        <div className="hidden items-center gap-2 md:flex">
                            <DropdownMenu>
                                <DropdownMenuTrigger asChild>
                                    <button
                                        type="button"
                                        className="inline-flex h-9 max-w-44 items-center gap-1.5 rounded-full border border-site-muted/20 px-3 text-sm font-medium text-site-text transition-colors hover:border-site-accent hover:text-site-accent"
                                    >
                                        <span className="truncate">
                                            {user.name}
                                        </span>
                                        <ChevronDown
                                            className="size-4 shrink-0"
                                            aria-hidden="true"
                                        />
                                    </button>
                                </DropdownMenuTrigger>
                                <DropdownMenuContent
                                    align="end"
                                    style={siteStyleVars(site)}
                                    className={themedDropdownClass}
                                >
                                    <DropdownMenuLabel className="p-0 font-normal">
                                        <div className="flex flex-col px-2 py-1.5 text-left">
                                            <span className="truncate text-sm font-medium">
                                                {user.name}
                                            </span>
                                            <span className="truncate text-xs text-site-muted">
                                                {user.email}
                                            </span>
                                        </div>
                                    </DropdownMenuLabel>
                                    <DropdownMenuSeparator />
                                    <DropdownMenuItem asChild>
                                        <Link
                                            href={`/${site.path}/orders`}
                                            className="block w-full cursor-pointer"
                                        >
                                            <Package
                                                className="mr-2"
                                                aria-hidden="true"
                                            />
                                            My Orders
                                        </Link>
                                    </DropdownMenuItem>
                                    <DropdownMenuItem asChild>
                                        <Link
                                            href={profileHref}
                                            className="block w-full cursor-pointer"
                                        >
                                            <UserRound
                                                className="mr-2"
                                                aria-hidden="true"
                                            />
                                            Profile
                                        </Link>
                                    </DropdownMenuItem>
                                    <DropdownMenuSeparator />
                                    <DropdownMenuItem asChild>
                                        <Link
                                            href={logout()}
                                            as="button"
                                            onClick={handleLogout}
                                            className="block w-full cursor-pointer"
                                        >
                                            <LogOut
                                                className="mr-2"
                                                aria-hidden="true"
                                            />
                                            Log out
                                        </Link>
                                    </DropdownMenuItem>
                                </DropdownMenuContent>
                            </DropdownMenu>

                            <Link
                                href={orderHref}
                                className="inline-flex h-10 items-center gap-1.5 rounded-full bg-site-accent px-4 text-sm font-semibold text-site-on-accent transition-colors hover:bg-site-accent-strong md:h-9"
                            >
                                <ShoppingBag
                                    className="size-4"
                                    aria-hidden="true"
                                />
                                Order Now
                            </Link>
                        </div>
                    )}

                    <Sheet
                        open={mobileMenuOpen}
                        onOpenChange={setMobileMenuOpen}
                    >
                        <SheetTrigger asChild>
                            <button
                                type="button"
                                aria-label="Open menu"
                                className="inline-flex size-11 items-center justify-center rounded-md text-site-text transition-colors hover:bg-site-accent/10 md:hidden"
                            >
                                <Menu className="size-5" aria-hidden="true" />
                            </button>
                        </SheetTrigger>
                        <SheetContent
                            side="right"
                            style={siteStyleVars(site)}
                            className={`w-72 border-site-muted/20 bg-site-bg text-site-text ${sheetCloseClass}`}
                        >
                            <SheetTitle className="font-site-display text-base font-bold tracking-wide">
                                {site.logo}
                            </SheetTitle>
                            <SheetDescription className="sr-only">
                                Storefront navigation menu.
                            </SheetDescription>
                            <nav className="flex flex-col gap-1">
                                {navItems.map((item) => (
                                    <Link
                                        key={item.key}
                                        href={item.href}
                                        onClick={closeMobileMenu}
                                        className={`flex min-h-11 items-center rounded-md px-3 text-sm font-medium transition-colors ${
                                            isActive(item.href, item.exact)
                                                ? 'bg-site-accent/10 text-site-accent'
                                                : 'text-site-muted hover:bg-site-accent/10 hover:text-site-text'
                                        }`}
                                    >
                                        {item.label}
                                    </Link>
                                ))}
                                {isAdmin && (
                                    <Link
                                        href="/admin"
                                        onClick={closeMobileMenu}
                                        className="flex min-h-11 items-center rounded-md px-3 text-sm font-medium text-site-muted transition-colors hover:bg-site-accent/10 hover:text-site-text"
                                    >
                                        Admin
                                    </Link>
                                )}
                            </nav>
                            <div className="mt-auto border-t border-site-muted/20 pt-3 pb-2">
                                {user === null ? (
                                    <div className="flex flex-col">
                                        <Link
                                            href={loginHref}
                                            onClick={closeMobileMenu}
                                            className="flex min-h-11 items-center rounded-md px-3 text-sm font-medium text-site-muted transition-colors hover:bg-site-accent/10 hover:text-site-text"
                                        >
                                            Log in
                                        </Link>
                                        <Link
                                            href={registerHref}
                                            onClick={closeMobileMenu}
                                            className="flex min-h-11 items-center rounded-md px-3 text-sm font-medium text-site-muted transition-colors hover:bg-site-accent/10 hover:text-site-text"
                                        >
                                            Sign up
                                        </Link>
                                    </div>
                                ) : (
                                    <div className="flex flex-col">
                                        <span className="truncate px-3 pb-2 text-sm font-medium text-site-text">
                                            {user.name}
                                        </span>
                                        <Link
                                            href={orderHref}
                                            onClick={closeMobileMenu}
                                            className="mx-3 mb-2 inline-flex min-h-11 items-center justify-center gap-1.5 rounded-full bg-site-accent px-4 text-sm font-semibold text-site-on-accent transition-colors hover:bg-site-accent-strong"
                                        >
                                            <ShoppingBag
                                                className="size-4"
                                                aria-hidden="true"
                                            />
                                            Order Now
                                        </Link>
                                        <Link
                                            href={`/${site.path}/orders`}
                                            onClick={closeMobileMenu}
                                            className="flex min-h-11 items-center rounded-md px-3 text-sm font-medium text-site-muted transition-colors hover:bg-site-accent/10 hover:text-site-text"
                                        >
                                            My Orders
                                        </Link>
                                        <Link
                                            href={profileHref}
                                            onClick={closeMobileMenu}
                                            className="flex min-h-11 items-center rounded-md px-3 text-sm font-medium text-site-muted transition-colors hover:bg-site-accent/10 hover:text-site-text"
                                        >
                                            Profile
                                        </Link>
                                        <Link
                                            href={logout()}
                                            as="button"
                                            onClick={handleLogout}
                                            className="flex min-h-11 items-center rounded-md px-3 text-sm font-medium text-site-muted transition-colors hover:bg-site-accent/10 hover:text-site-text"
                                        >
                                            Log out
                                        </Link>
                                    </div>
                                )}
                            </div>
                        </SheetContent>
                    </Sheet>
                </div>
            </div>
        </header>
    );
}
