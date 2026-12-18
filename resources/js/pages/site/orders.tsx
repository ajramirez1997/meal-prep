import { Link } from '@inertiajs/react';
import { CalendarClock, ChevronRight, ShoppingBag, UtensilsCrossed } from 'lucide-react';
import { formatDayLabel } from '@/components/public/order/types';
import SiteHead from '@/components/public/site-head';
import { useSite } from '@/hooks/use-site';
import { cn } from '@/lib/utils';

type OrderStatusValue = 'unpaid' | 'ongoing' | 'completed' | 'cancelled';

type OrderProgress = {
    completed: number;
    total: number;
    day: number;
    days: number;
};

type OrderPaymentSummary = {
    method_label: string;
    status: 'pending' | 'confirmed' | 'rejected';
    status_label: string;
};

type OrderSummary = {
    order_number: string;
    storefront: string;
    storefront_label: string;
    type_label: string;
    mode_label: string | null;
    status: OrderStatusValue;
    status_label: string;
    meals_label: string;
    days: number;
    start_date: string;
    end_date: string;
    total: string;
    placed_at_label: string;
    progress: OrderProgress;
    next_delivery_date: string | null;
    payment: OrderPaymentSummary | null;
};

/** Laravel's paginator as serialized by Inertia (only the keys we render). */
type PaginatedOrders = {
    current_page: number;
    data: OrderSummary[];
    last_page: number;
    per_page: number;
    total: number;
    links: { url: string | null; label: string; active: boolean }[];
};

type Props = {
    orders: PaginatedOrders;
};

/**
 * Status chips use a light background with dark ink on every palette
 * (dark-ink-on-light-chips), so they keep contrast on both the dark Onyx
 * surface and the light Leaf/Sunny ones.
 */
const STATUS_BADGE: Record<OrderStatusValue, string> = {
    unpaid: 'bg-amber-100 text-amber-900',
    ongoing: 'bg-blue-100 text-blue-900',
    completed: 'bg-green-100 text-green-900',
    cancelled: 'bg-neutral-200 text-neutral-700',
};

/** Decodes the HTML entities in Laravel's paginator link labels. */
function decodeLinkLabel(raw: string): string {
    return raw
        .replaceAll('&laquo;', '«')
        .replaceAll('&raquo;', '»')
        .replaceAll('&hellip;', '…');
}

/**
 * My Orders: the customer's order history for the storefront they are
 * browsing, newest first. Cards link into the day-by-day delivery detail;
 * pagination renders Inertia links at the bottom.
 */
export default function SiteOrders({ orders }: Props) {
    const site = useSite();

    return (
        <>
            <SiteHead title={`My Orders · ${site.name}`} />

            <div className="mx-auto w-full max-w-2xl px-4 py-10 md:px-6 md:py-14">
                <h1 className="font-site-display text-2xl font-bold text-site-text md:text-3xl">
                    My Orders
                </h1>
                <p className="mt-1 text-sm text-site-muted">
                    Your orders with {site.name}, newest first.
                </p>

                {orders.data.length === 0 ? (
                    <div className="mt-8 rounded-2xl bg-site-surface p-8 text-center shadow-sm">
                        <span className="mx-auto flex size-14 items-center justify-center rounded-full bg-site-accent/10">
                            <ShoppingBag
                                className="size-7 text-site-accent"
                                aria-hidden="true"
                            />
                        </span>
                        <h2 className="font-site-display mt-4 text-lg font-bold text-site-text">
                            No orders yet
                        </h2>
                        <p className="mt-1 text-sm text-site-muted">
                            When you place an order, its deliveries and
                            progress will show up here.
                        </p>
                        <Link
                            href={`/${site.path}/menu-plans`}
                            className="mt-5 inline-flex min-h-11 items-center justify-center rounded-full bg-site-accent px-6 text-sm font-bold text-site-on-accent transition-colors hover:bg-site-accent-strong focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-site-accent"
                        >
                            <UtensilsCrossed
                                className="size-4"
                                aria-hidden="true"
                            />
                            Browse the menu
                        </Link>
                    </div>
                ) : (
                    <>
                        <ul className="mt-6 grid gap-3">
                            {orders.data.map((order) => (
                                <li key={order.order_number}>
                                    <Link
                                        href={`/${site.path}/orders/${order.order_number}`}
                                        className="block rounded-2xl bg-site-surface p-4 shadow-sm transition-colors hover:bg-site-accent/10 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-site-accent md:p-5"
                                    >
                                        <div className="flex items-start justify-between gap-3">
                                            <div className="min-w-0">
                                                <p className="font-mono text-sm font-bold tracking-wide text-site-text">
                                                    {order.order_number}
                                                </p>
                                                <p className="mt-1 text-sm text-site-muted">
                                                    Placed{' '}
                                                    {order.placed_at_label}
                                                </p>
                                            </div>
                                            <div className="flex items-center gap-2">
                                                <span
                                                    className={cn(
                                                        'inline-flex items-center rounded-full px-2.5 py-1 text-xs font-bold',
                                                        STATUS_BADGE[
                                                            order.status
                                                        ],
                                                    )}
                                                >
                                                    {order.status_label}
                                                </span>
                                                <ChevronRight
                                                    className="size-5 shrink-0 text-site-muted"
                                                    aria-hidden="true"
                                                />
                                            </div>
                                        </div>

                                        <p className="mt-3 text-sm font-semibold text-site-text">
                                            {order.type_label} ·{' '}
                                            {order.meals_label} ·{' '}
                                            {order.days}{' '}
                                            {order.days === 1
                                                ? 'day'
                                                : 'days'}
                                        </p>

                                        {order.days > 1 ? (
                                            <p className="mt-1 text-sm text-site-muted">
                                                Day {order.progress.day} of{' '}
                                                {order.progress.days}
                                            </p>
                                        ) : null}

                                        <div className="mt-3 flex flex-wrap items-center gap-x-4 gap-y-1.5 text-sm">
                                            {order.next_delivery_date ? (
                                                <span className="inline-flex items-center gap-1.5 font-semibold text-site-accent">
                                                    <CalendarClock
                                                        className="size-4"
                                                        aria-hidden="true"
                                                    />
                                                    Next delivery{' '}
                                                    {formatDayLabel(
                                                        order.next_delivery_date,
                                                    )}
                                                </span>
                                            ) : null}
                                            <span className="text-site-muted">
                                                {order.total}
                                            </span>
                                        </div>

                                        <p className="mt-2 text-xs text-site-muted">
                                            {order.payment
                                                ? `${order.payment.method_label} · ${order.payment.status_label}`
                                                : 'Payment details to follow'}
                                        </p>
                                    </Link>
                                </li>
                            ))}
                        </ul>

                        {orders.last_page > 1 ? (
                            <nav
                                aria-label="My Orders pages"
                                className="mt-8 flex flex-wrap items-center justify-center gap-2"
                            >
                                {orders.links.map((link, index) => (
                                    <Link
                                        key={`${link.label}-${index}`}
                                        href={link.url ?? '#'}
                                        aria-disabled={link.url === null}
                                        aria-current={
                                            link.active ? 'page' : undefined
                                        }
                                        className={cn(
                                            'inline-flex min-h-11 min-w-11 items-center justify-center rounded-full px-3 text-sm font-semibold transition-colors focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-site-accent',
                                            link.active
                                                ? 'bg-site-accent text-site-on-accent'
                                                : 'bg-site-surface text-site-text hover:bg-site-accent/10',
                                            link.url === null &&
                                                'pointer-events-none opacity-40',
                                        )}
                                    >
                                        {decodeLinkLabel(link.label)}
                                    </Link>
                                ))}
                            </nav>
                        ) : null}
                    </>
                )}
            </div>
        </>
    );
}
