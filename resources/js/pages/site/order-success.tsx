import { Link } from '@inertiajs/react';
import { CalendarCheck, CheckCircle2, PartyPopper } from 'lucide-react';
import SiteHead from '@/components/public/site-head';
import { Button } from '@/components/ui/button';
import { useSite } from '@/hooks/use-site';
import { formatDayLabel } from '@/components/public/order/types';

type Props = {
    order: {
        order_number: string;
        type_label: string;
        meals_label: string;
        days: number;
        start_date: string;
        end_date: string;
        /** Server-formatted total, e.g. "₱1,950.00". */
        total: string;
        delivery_count: number;
    };
    payment: {
        method: 'cod' | 'gcash' | 'bank_transfer' | 'online';
        method_label: string;
        requires_proof: boolean;
    };
};

/**
 * The order confirmation page. Reached only through the order's owner: the
 * controller 404s for anyone else. Shows the order number, the total and
 * payment instructions per method (spec: GCash/bank — "we confirm within a
 * few hours"; COD — pay on delivery).
 */
export default function SiteOrderSuccess({ order, payment }: Props) {
    const site = useSite();

    const instructions =
        payment.method === 'cod'
            ? 'Pay in cash to our rider when your first delivery arrives.'
            : 'We have your proof of payment — we confirm within a few hours, and your plan starts right after.';

    return (
        <>
            <SiteHead title={`Order confirmed · ${site.name}`} />

            <div className="mx-auto w-full max-w-2xl px-4 py-12 md:px-6 md:py-16">
                <div className="rounded-3xl bg-site-surface p-6 text-center shadow-sm md:p-10">
                    <span className="mx-auto flex size-16 items-center justify-center rounded-full bg-site-accent/10">
                        <CheckCircle2
                            className="size-9 text-site-accent"
                            aria-hidden="true"
                        />
                    </span>

                    <h1 className="font-site-display mt-4 text-2xl font-bold text-site-text md:text-3xl">
                        Order confirmed!
                    </h1>
                    <p className="mt-2 text-sm text-site-muted">
                        Thank you for ordering with {site.name}. Keep this
                        number for reference:
                    </p>

                    <p className="mt-3 rounded-2xl bg-site-accent/10 px-4 py-3 font-mono text-lg font-bold tracking-wide text-site-accent md:text-xl">
                        {order.order_number}
                    </p>

                    <dl className="mt-6 grid gap-2 text-left text-sm">
                        <div className="flex items-center justify-between gap-3">
                            <dt className="text-site-muted">Order type</dt>
                            <dd className="font-semibold text-site-text">
                                {order.type_label}
                            </dd>
                        </div>
                        <div className="flex items-center justify-between gap-3">
                            <dt className="text-site-muted">Meals</dt>
                            <dd className="font-semibold text-site-text">
                                {order.meals_label} · {order.days}{' '}
                                {order.days === 1 ? 'day' : 'days'}
                            </dd>
                        </div>
                        <div className="flex items-center justify-between gap-3">
                            <dt className="text-site-muted">
                                {order.days === 1
                                    ? 'Delivery date'
                                    : 'Delivery dates'}
                            </dt>
                            <dd className="flex items-center gap-1.5 font-semibold text-site-text">
                                <CalendarCheck
                                    className="size-4 text-site-accent"
                                    aria-hidden="true"
                                />
                                {order.days === 1
                                    ? formatDayLabel(order.start_date)
                                    : `${formatDayLabel(order.start_date)} → ${formatDayLabel(order.end_date)}`}
                            </dd>
                        </div>
                        <div className="flex items-center justify-between gap-3">
                            <dt className="text-site-muted">Deliveries</dt>
                            <dd className="font-semibold text-site-text">
                                {order.delivery_count} meal
                                {order.delivery_count === 1 ? '' : 's'} on the
                                schedule
                            </dd>
                        </div>
                        <div className="flex items-center justify-between gap-3 border-t border-site-muted/20 pt-2">
                            <dt className="font-bold text-site-text">Total</dt>
                            <dd className="text-lg font-extrabold text-site-accent">
                                {order.total}
                            </dd>
                        </div>
                        <div className="flex items-center justify-between gap-3">
                            <dt className="text-site-muted">Payment</dt>
                            <dd className="font-semibold text-site-text">
                                {payment.method_label}
                            </dd>
                        </div>
                    </dl>

                    <div className="mt-6 rounded-2xl border border-site-muted/20 p-4 text-left">
                        <p className="flex items-start gap-2 text-sm leading-relaxed text-site-text">
                            <PartyPopper
                                className="mt-0.5 size-4 shrink-0 text-site-accent"
                                aria-hidden="true"
                            />
                            {instructions}
                        </p>
                    </div>

                    <div className="mt-6 flex flex-col gap-3 sm:flex-row sm:justify-center">
                        <Link
                            href={`/${site.path}`}
                            className="inline-flex min-h-11 items-center justify-center rounded-full bg-site-accent px-6 text-sm font-bold text-site-on-accent transition-colors hover:bg-site-accent-strong focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-site-accent"
                        >
                            Back to home
                        </Link>
                        <Link
                            href={`/${site.path}/orders`}
                            className="inline-flex min-h-11 items-center justify-center rounded-full border border-site-muted/30 bg-transparent px-6 text-sm font-bold text-site-text transition-colors hover:border-site-accent hover:bg-site-accent/10 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-site-accent"
                        >
                            View my orders
                        </Link>
                        <Link
                            href={`/${site.path}/menu-plans`}
                            className="inline-flex min-h-11 items-center justify-center rounded-full border border-site-muted/30 bg-transparent px-6 text-sm font-bold text-site-text transition-colors hover:border-site-accent hover:bg-site-accent/10 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-site-accent"
                        >
                            Browse the menu
                        </Link>
                    </div>

                    <p className="mt-5 text-xs text-site-muted">
                        A confirmation email is on its way. Your upcoming
                        deliveries will appear in My Orders.
                    </p>
                </div>
            </div>
        </>
    );
}
