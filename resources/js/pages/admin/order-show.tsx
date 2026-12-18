import { Head, Link, router } from '@inertiajs/react';
import { ArrowLeft, Printer, Save } from 'lucide-react';
import { useState } from 'react';
import { cn } from '@/lib/utils';

type OrderStatusValue = 'unpaid' | 'ongoing' | 'completed' | 'cancelled';

type Progress = {
    done: number;
    total: number;
    day: number;
    days: number;
};

type PaymentSummary = {
    method_label: string;
    status: 'pending' | 'confirmed' | 'rejected';
    status_label: string;
    amount: string;
    reference: string | null;
};

type DeliveryItemSummary = {
    name: string;
    quantity: number;
    unit_price: string;
    line_total: string;
    calories: number;
};

type DeliveryStatusValue =
    | 'pending'
    | 'preparing'
    | 'out_for_delivery'
    | 'delivered'
    | 'skipped'
    | 'cancelled';

type DeliverySummary = {
    id: number;
    date: string;
    meal: string;
    meal_label: string;
    status: DeliveryStatusValue;
    status_label: string;
    delivered_at_label: string | null;
    tracking_link: string | null;
    items: DeliveryItemSummary[];
};

type StatusLogRow = {
    from: string | null;
    to: string;
    by: string | null;
    note: string | null;
    at: string | null;
};

type CustomerBlock = {
    name: string;
    email: string | null;
    phone: string;
    address: string;
    landmark: string | null;
    delivery_window: string | null;
    notes: string | null;
    allergies: string | null;
};

type OrderDetail = {
    id: number;
    order_number: string;
    status: OrderStatusValue;
    status_label: string;
    placed_at_label: string;
    type: 'single' | 'subscription';
    type_label: string;
    meals: 'lunch' | 'dinner' | 'both';
    meals_label: string;
    days: number;
    start_date: string;
    end_date: string;
    total: string;
    progress: Progress;
    customer: CustomerBlock;
    payment: PaymentSummary | null;
    can_confirm_payment: boolean;
    can_complete: boolean;
    can_cancel: boolean;
    deliveries: DeliverySummary[];
    status_logs: StatusLogRow[];
};

type Props = {
    order: OrderDetail;
};

const STATUS_BADGE: Record<OrderStatusValue, string> = {
    unpaid: 'bg-amber-100 text-amber-900 dark:bg-amber-500/10 dark:text-amber-400',
    ongoing: 'bg-blue-100 text-blue-900 dark:bg-blue-500/10 dark:text-blue-400',
    completed: 'bg-green-100 text-green-900 dark:bg-green-500/10 dark:text-green-400',
    cancelled: 'bg-neutral-200 text-neutral-700 dark:bg-slate-800 dark:text-slate-400',
};

const DELIVERY_BADGE: Record<string, string> = {
    pending: 'bg-slate-100 text-slate-700 dark:bg-slate-800 dark:text-slate-300',
    preparing: 'bg-amber-100 text-amber-900 dark:bg-amber-500/10 dark:text-amber-400',
    out_for_delivery: 'bg-blue-100 text-blue-900 dark:bg-blue-500/10 dark:text-blue-400',
    delivered: 'bg-green-100 text-green-900 dark:bg-green-500/10 dark:text-green-400',
    skipped: 'bg-neutral-200 text-neutral-700 dark:bg-slate-800 dark:text-slate-400',
    cancelled: 'bg-neutral-200 text-neutral-700 dark:bg-slate-800 dark:text-slate-400',
};

/**
 * The statuses the admin can set on a delivery. "pending" is never set
 * directly — it is only a delivery's starting state — so it is absent
 * here; the server validates the same allowlist.
 */
const SETTABLE_DELIVERY_STATUSES: {
    value: Exclude<DeliveryStatusValue, 'pending'>;
    label: string;
}[] = [
    { value: 'preparing', label: 'Preparing' },
    { value: 'out_for_delivery', label: 'Out for delivery' },
    { value: 'delivered', label: 'Delivered' },
    { value: 'skipped', label: 'Skipped' },
    { value: 'cancelled', label: 'Cancelled' },
];

const PAYMENT_BADGE: Record<PaymentSummary['status'], string> = {
    pending: 'bg-amber-100 text-amber-900 dark:bg-amber-500/10 dark:text-amber-400',
    confirmed: 'bg-green-100 text-green-900 dark:bg-green-500/10 dark:text-green-400',
    rejected: 'bg-neutral-200 text-neutral-700 dark:bg-slate-800 dark:text-slate-400',
};

/** "2× Adobo Bowl (₱300.00)" for the per-delivery item lists. */
function dishList(items: DeliveryItemSummary[]): string {
    return items.map((item) => `${item.quantity}× ${item.name} (${item.line_total})`).join(', ');
}

/** A delivery-level log entry carries "delivery:"-prefixed statuses. */
function isDeliveryLog(log: StatusLogRow): boolean {
    return (
        (log.from !== null && log.from.startsWith('delivery:')) ||
        log.to.startsWith('delivery:')
    );
}

/** "delivery:pending" → "pending" for display in the timeline. */
function stripDeliveryPrefix(value: string | null): string {
    return value === null ? '' : value.replace(/^delivery:/, '');
}

const PRIMARY_BUTTON =
    'inline-flex min-h-11 items-center justify-center gap-1.5 rounded-xl px-4 text-sm font-semibold transition-colors focus-visible:ring-2 focus-visible:ring-indigo-600 focus-visible:outline-none';

const SECONDARY_BUTTON =
    'inline-flex min-h-11 items-center justify-center gap-1.5 rounded-xl border border-slate-300 bg-white px-4 text-sm font-medium text-slate-700 transition-colors hover:bg-slate-100 focus-visible:ring-2 focus-visible:ring-indigo-600 focus-visible:outline-none dark:border-slate-700 dark:bg-slate-900 dark:text-slate-300 dark:hover:bg-slate-800';

/**
 * A labelled customer-detail row inside the customer card.
 */
function DetailRow({ label, value }: { label: string; value: string | null }) {
    return (
        <div className="flex flex-col gap-0.5 sm:flex-row sm:items-baseline sm:justify-between sm:gap-4">
            <dt className="text-xs text-slate-500 sm:w-36 sm:shrink-0 dark:text-slate-400">{label}</dt>
            <dd className="text-sm break-words text-slate-800 dark:text-slate-200">
                {value === null || value === '' ? '—' : value}
            </dd>
        </div>
    );
}

/**
 * One delivery with its items, the compact delivery-status control (the
 * admin's operating handle on the field customers edit themselves) and
 * the inline tracking-link edit (input + save) — the manual courier
 * booking field.
 */
function DeliveryBlock({
    order,
    delivery,
}: {
    order: OrderDetail;
    delivery: DeliverySummary;
}) {
    const [draft, setDraft] = useState<string | null>(null);
    const [savingStatus, setSavingStatus] = useState(false);

    const value = draft ?? delivery.tracking_link ?? '';

    const save = () => {
        router.post(
            `/admin/orders/${order.id}/deliveries/${delivery.id}/tracking`,
            { tracking_link: value.trim() },
            {
                preserveScroll: true,
                onSuccess: () => setDraft(null),
            },
        );
    };

    const setStatus = (status: string) => {
        if (status === delivery.status) {
            return;
        }

        setSavingStatus(true);

        router.post(
            `/admin/orders/${order.id}/deliveries/${delivery.id}/status`,
            { status },
            {
                preserveScroll: true,
                // The server state wins: on error the page re-renders with
                // the previous status, on success with the new one.
                onFinish: () => setSavingStatus(false),
            },
        );
    };

    return (
        <li className="rounded-xl border border-slate-200 p-4 dark:border-slate-800">
            <div className="flex flex-wrap items-center justify-between gap-2">
                <p className="text-sm font-semibold text-slate-800 tabular-nums dark:text-slate-200">
                    {delivery.date} · {delivery.meal_label}
                </p>
                <div className="flex items-center gap-2">
                    <span
                        className={cn(
                            'inline-flex items-center rounded-full px-2.5 py-1 text-xs font-bold',
                            DELIVERY_BADGE[delivery.status] ??
                                'bg-slate-100 text-slate-700 dark:bg-slate-800 dark:text-slate-300',
                        )}
                    >
                        {delivery.status_label}
                    </span>
                    <select
                        aria-label={`Delivery status for the ${delivery.meal_label.toLowerCase()} delivery on ${delivery.date}`}
                        value={delivery.status}
                        disabled={savingStatus}
                        onChange={(event) => setStatus(event.target.value)}
                        className="min-h-10 rounded-lg border border-slate-300 bg-white px-2 text-xs font-medium text-slate-700 transition-colors focus:border-indigo-500 focus:ring-2 focus:ring-indigo-600 focus:outline-none disabled:cursor-not-allowed disabled:opacity-60 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-300"
                    >
                        {delivery.status === 'pending' && (
                            <option value="pending" disabled>
                                {delivery.status_label}
                            </option>
                        )}
                        {SETTABLE_DELIVERY_STATUSES.map((option) => (
                            <option key={option.value} value={option.value}>
                                {option.label}
                            </option>
                        ))}
                    </select>
                </div>
            </div>

            {delivery.status === 'delivered' && delivery.delivered_at_label !== null && (
                <p className="mt-1 text-xs font-medium text-green-700 dark:text-green-400">
                    Delivered {delivery.delivered_at_label}
                </p>
            )}

            <p className="mt-2 text-sm text-slate-600 dark:text-slate-400">
                {delivery.items.length > 0 ? dishList(delivery.items) : 'No dishes recorded.'}
            </p>

            <form
                onSubmit={(event) => {
                    event.preventDefault();
                    save();
                }}
                className="mt-3 flex flex-wrap items-center gap-2"
            >
                <label
                    htmlFor={`tracking-${delivery.id}`}
                    className="sr-only"
                >
                    Tracking link for the {delivery.meal_label.toLowerCase()} delivery on{' '}
                    {delivery.date}
                </label>
                <input
                    id={`tracking-${delivery.id}`}
                    type="url"
                    value={value}
                    maxLength={500}
                    onChange={(event) => setDraft(event.target.value)}
                    placeholder="Tracking link (manual courier booking)"
                    className="min-h-11 min-w-0 flex-1 rounded-xl border border-slate-300 bg-white px-3 text-sm text-slate-900 placeholder:text-slate-400 focus:border-indigo-500 focus:ring-2 focus:ring-indigo-600 focus:outline-none dark:border-slate-700 dark:bg-slate-900 dark:text-slate-100 dark:placeholder:text-slate-500"
                />
                <button
                    type="submit"
                    className="inline-flex min-h-11 items-center justify-center gap-1.5 rounded-xl bg-slate-900 px-4 text-sm font-semibold text-white transition-colors hover:bg-slate-700 focus-visible:ring-2 focus-visible:ring-indigo-600 focus-visible:outline-none dark:bg-slate-800 dark:hover:bg-slate-700"
                >
                    <Save className="size-4" aria-hidden="true" />
                    Save
                </button>
            </form>
        </li>
    );
}

/**
 * Admin order detail: the full order with the customer block, payment
 * summary, every delivery with item snapshots and inline tracking-link
 * editing, the status-change history timeline and all transition actions.
 */
export default function AdminOrderShow({ order }: Props) {
    const confirmPayment = () =>
        router.post(
            `/admin/orders/${order.id}/confirm-payment`,
            {},
            { preserveScroll: true },
        );

    const complete = () => {
        if (!window.confirm(`Mark ${order.order_number} as completed?`)) {
            return;
        }

        router.post(`/admin/orders/${order.id}/complete`, {}, { preserveScroll: true });
    };

    const cancel = () => {
        if (!window.confirm(`Cancel ${order.order_number}? This cannot be undone.`)) {
            return;
        }

        router.post(`/admin/orders/${order.id}/cancel`, {}, { preserveScroll: true });
    };

    const fraction =
        order.progress.total > 0
            ? Math.min(1, order.progress.done / order.progress.total)
            : 0;

    return (
        <>
            <Head title={`Order ${order.order_number}`}>
                <meta name="robots" content="noindex, nofollow" />
            </Head>

            <div className="flex flex-1 flex-col gap-6 bg-slate-50 px-4 py-6 dark:bg-slate-950 md:px-6 lg:px-8">
                <Link
                    href="/admin/orders"
                    className="inline-flex min-h-11 items-center gap-1.5 self-start text-sm font-medium text-slate-600 transition-colors hover:text-slate-900 dark:text-slate-400 dark:hover:text-slate-100"
                >
                    <ArrowLeft className="size-4" aria-hidden="true" />
                    Back to orders
                </Link>

                <div className="flex flex-wrap items-end justify-between gap-3">
                    <div>
                        <div className="flex flex-wrap items-center gap-3">
                            <h1 className="font-mono text-2xl font-semibold tracking-tight text-slate-900 dark:text-slate-100">
                                {order.order_number}
                            </h1>
                            <span
                                className={cn(
                                    'inline-flex items-center rounded-full px-2.5 py-1 text-xs font-bold',
                                    STATUS_BADGE[order.status],
                                )}
                            >
                                {order.status_label}
                            </span>
                        </div>
                        <p className="mt-1 text-sm text-slate-600 dark:text-slate-400">
                            Placed {order.placed_at_label} · Day {order.progress.day} of{' '}
                            {order.progress.days}
                        </p>
                    </div>

                    <div className="flex flex-wrap items-center gap-2">
                        {order.can_confirm_payment ? (
                            <button
                                type="button"
                                onClick={confirmPayment}
                                className={cn(
                                    PRIMARY_BUTTON,
                                    'bg-indigo-600 text-white hover:bg-indigo-700',
                                )}
                            >
                                Confirm payment
                            </button>
                        ) : null}
                        <button
                            type="button"
                            onClick={complete}
                            disabled={!order.can_complete}
                            title={
                                order.can_complete
                                    ? 'Mark this order as completed'
                                    : 'Not all deliveries are finished yet'
                            }
                            className={cn(
                                SECONDARY_BUTTON,
                                'disabled:cursor-not-allowed disabled:opacity-40',
                            )}
                        >
                            Mark completed
                        </button>
                        {order.can_cancel ? (
                            <button
                                type="button"
                                onClick={cancel}
                                className="inline-flex min-h-11 items-center justify-center rounded-xl border border-red-200 bg-white px-4 text-sm font-medium text-red-700 transition-colors hover:bg-red-50 focus-visible:ring-2 focus-visible:ring-red-600 focus-visible:outline-none dark:border-red-500/30 dark:bg-slate-900 dark:text-red-400 dark:hover:bg-red-500/10"
                            >
                                Cancel order
                            </button>
                        ) : null}
                        <a
                            href="/admin/orders/kitchen-sheet"
                            className={SECONDARY_BUTTON}
                        >
                            <Printer className="size-4" aria-hidden="true" />
                            Kitchen sheet
                        </a>
                        <a
                            href="/admin/orders/delivery-sheet"
                            className={SECONDARY_BUTTON}
                        >
                            <Printer className="size-4" aria-hidden="true" />
                            Delivery sheet
                        </a>
                    </div>
                </div>

                <div className="grid grid-cols-1 gap-4 xl:grid-cols-3">
                    <section
                        aria-label="Customer"
                        className="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm dark:border-slate-800 dark:bg-slate-900 md:p-6"
                    >
                        <h2 className="text-base font-semibold text-slate-900 dark:text-slate-100">Customer</h2>
                        <dl className="mt-4 flex flex-col gap-3">
                            <DetailRow label="Name" value={order.customer.name} />
                            <DetailRow label="Email" value={order.customer.email} />
                            <DetailRow label="Phone" value={order.customer.phone} />
                            <DetailRow label="Address" value={order.customer.address} />
                            <DetailRow label="Landmark" value={order.customer.landmark} />
                            <DetailRow
                                label="Delivery window"
                                value={order.customer.delivery_window}
                            />
                            <DetailRow label="Notes" value={order.customer.notes} />
                            <DetailRow label="Allergies" value={order.customer.allergies} />
                        </dl>
                    </section>

                    <section
                        aria-label="Payment and summary"
                        className="flex flex-col gap-4"
                    >
                        <div className="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm dark:border-slate-800 dark:bg-slate-900 md:p-6">
                            <h2 className="text-base font-semibold text-slate-900 dark:text-slate-100">Payment</h2>
                            {order.payment === null ? (
                                <p className="mt-3 text-sm text-slate-500 dark:text-slate-400">
                                    No payment recorded yet.
                                </p>
                            ) : (
                                <dl className="mt-4 flex flex-col gap-3">
                                    <DetailRow
                                        label="Method"
                                        value={order.payment.method_label}
                                    />
                                    <div className="flex items-baseline justify-between gap-4">
                                        <dt className="text-xs text-slate-500 dark:text-slate-400">Status</dt>
                                        <dd>
                                            <span
                                                className={cn(
                                                    'inline-flex items-center rounded-full px-2.5 py-1 text-xs font-bold',
                                                    PAYMENT_BADGE[order.payment.status],
                                                )}
                                            >
                                                {order.payment.status_label}
                                            </span>
                                        </dd>
                                    </div>
                                    <DetailRow label="Amount" value={order.payment.amount} />
                                    <DetailRow
                                        label="Reference"
                                        value={order.payment.reference}
                                    />
                                </dl>
                            )}
                        </div>

                        <div className="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm dark:border-slate-800 dark:bg-slate-900 md:p-6">
                            <h2 className="text-base font-semibold text-slate-900 dark:text-slate-100">Order summary</h2>
                            <dl className="mt-4 flex flex-col gap-3">
                                <DetailRow label="Type" value={order.type_label} />
                                <DetailRow label="Meals" value={order.meals_label} />
                                <DetailRow label="Days" value={String(order.days)} />
                                <DetailRow
                                    label="Start – End"
                                    value={`${order.start_date} → ${order.end_date}`}
                                />
                                <div className="flex items-baseline justify-between gap-4">
                                    <dt className="text-xs text-slate-500 dark:text-slate-400">Total</dt>
                                    <dd className="text-sm font-semibold text-slate-900 tabular-nums dark:text-slate-100">
                                        {order.total}
                                    </dd>
                                </div>
                            </dl>
                            <div
                                role="img"
                                aria-label={`${order.progress.done} of ${order.progress.total} delivery slots progressed`}
                                className="mt-4 h-2 overflow-hidden rounded-full bg-slate-100 dark:bg-slate-800"
                            >
                                <div
                                    className="h-full rounded-full bg-indigo-600"
                                    style={{ width: `${Math.round(fraction * 100)}%` }}
                                />
                            </div>
                            <p className="mt-2 text-xs text-slate-500 tabular-nums dark:text-slate-400">
                                {order.progress.done} of {order.progress.total} delivery
                                slots progressed
                            </p>
                        </div>
                    </section>

                    <section
                        aria-label="Status history"
                        className="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm dark:border-slate-800 dark:bg-slate-900 md:p-6"
                    >
                        <h2 className="text-base font-semibold text-slate-900 dark:text-slate-100">Status history</h2>
                        {order.status_logs.length === 0 ? (
                            <p className="mt-3 text-sm text-slate-500 dark:text-slate-400">
                                No status changes logged yet.
                            </p>
                        ) : (
                            <ol className="mt-4">
                                {order.status_logs.map((log, index) => (
                                    <li
                                        key={`${log.at ?? ''}-${index}`}
                                        className="relative flex gap-3 pb-5 last:pb-0"
                                    >
                                        {index < order.status_logs.length - 1 ? (
                                            <span
                                                aria-hidden="true"
                                                className="absolute top-4 left-[7px] h-full w-px bg-slate-200 dark:bg-slate-800"
                                            />
                                        ) : null}
                                        <span
                                            aria-hidden="true"
                                            className="mt-1.5 size-[15px] shrink-0 rounded-full border-2 border-indigo-600 bg-white dark:bg-slate-900"
                                        />
                                        <div className="min-w-0">
                                            <p className="text-sm font-medium text-slate-800 dark:text-slate-200">
                                                {isDeliveryLog(log)
                                                    ? `Delivery slot: ${stripDeliveryPrefix(log.from)} → ${stripDeliveryPrefix(log.to)}`
                                                    : log.from === null
                                                        ? 'Order placed'
                                                        : `${log.from} → ${log.to}`}
                                            </p>
                                            {log.note ? (
                                                <p className="text-sm text-slate-600 dark:text-slate-400">
                                                    {log.note}
                                                </p>
                                            ) : null}
                                            <p className="mt-0.5 text-xs text-slate-500 dark:text-slate-400">
                                                {log.by ?? 'System'}
                                                {log.at ? ` · ${log.at}` : ''}
                                            </p>
                                        </div>
                                    </li>
                                ))}
                            </ol>
                        )}
                    </section>
                </div>

                <section
                    aria-label="Deliveries"
                    className="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm dark:border-slate-800 dark:bg-slate-900 md:p-6"
                >
                    <h2 className="text-base font-semibold text-slate-900 dark:text-slate-100">
                        Deliveries ({order.deliveries.length})
                    </h2>
                    {order.deliveries.length === 0 ? (
                        <p className="mt-3 text-sm text-slate-500 dark:text-slate-400">
                            No deliveries scheduled for this order yet.
                        </p>
                    ) : (
                        <ul className="mt-4 flex flex-col gap-3">
                            {order.deliveries.map((delivery) => (
                                <DeliveryBlock
                                    key={delivery.id}
                                    order={order}
                                    delivery={delivery}
                                />
                            ))}
                        </ul>
                    )}
                </section>
            </div>
        </>
    );
}
