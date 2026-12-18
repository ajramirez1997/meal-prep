import { Head, Link, router } from '@inertiajs/react';
import { Bike, CalendarClock, ChevronDown, ChevronRight, ClipboardList, EllipsisVertical, FileDown, Printer, Search, X } from 'lucide-react';
import { useEffect, useMemo, useState } from 'react';
import DragScrollContainer from '@/components/admin/drag-scroll-container';
import { useDragScroll } from '@/hooks/use-drag-scroll';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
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
    status: string;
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

type DeliverySummary = {
    id: number;
    date: string;
    meal: string;
    meal_label: string;
    status: string;
    status_label: string;
    tracking_link: string | null;
    items: DeliveryItemSummary[];
};

type OrderRow = {
    id: number;
    order_number: string;
    customer: string;
    email: string | null;
    storefront: string;
    storefront_label: string;
    type: 'single' | 'subscription';
    type_label: string;
    days: number;
    start_date: string;
    end_date: string;
    meals: 'lunch' | 'dinner' | 'both';
    meals_label: string;
    status: OrderStatusValue;
    status_label: string;
    total: string;
    placed_at_label: string;
    progress: Progress;
    payment: PaymentSummary | null;
    can_confirm_payment: boolean;
    can_complete: boolean;
    can_cancel: boolean;
    deliveries: DeliverySummary[];
};

type StatusCounts = {
    all: number;
    unpaid: number;
    ongoing: number;
    completed: number;
    cancelled: number;
};

type FilterState = {
    status: string | null;
    storefront: string | null;
    type: string | null;
    meal: string | null;
    payment: string | null;
    view: string | null;
    q: string;
};

/** Laravel's paginator as serialized by Inertia (only the keys we render). */
type Paginated<T> = {
    current_page: number;
    data: T[];
    last_page: number;
    per_page: number;
    total: number;
    links: { url: string | null; label: string; active: boolean }[];
};

type Props = {
    orders: Paginated<OrderRow>;
    counts: StatusCounts;
    filters: FilterState;
};

/**
 * Dark-ink-on-light-chips, palette-independent like the dashboard: the
 * admin area is brand-neutral slate + indigo, never the storefront
 * palettes.
 */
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

const STATUS_TABS: { value: 'all' | OrderStatusValue; label: string }[] = [
    { value: 'all', label: 'All' },
    { value: 'unpaid', label: 'Unpaid' },
    { value: 'ongoing', label: 'Ongoing' },
    { value: 'completed', label: 'Completed' },
    { value: 'cancelled', label: 'Cancelled' },
];

const STOREFRONT_OPTIONS = [
    { value: 'onyx', label: 'Onyx Table' },
    { value: 'leaf', label: 'Leaf & Measure' },
    { value: 'sunny', label: 'Sunny Crate' },
];

const TYPE_OPTIONS = [
    { value: 'single', label: 'Single order' },
    { value: 'subscription', label: 'Subscription' },
];

const MEAL_OPTIONS = [
    { value: 'lunch', label: 'Lunch' },
    { value: 'dinner', label: 'Dinner' },
];

const PAYMENT_OPTIONS = [
    { value: 'pending', label: 'Pending' },
    { value: 'confirmed', label: 'Confirmed' },
];

/** Merges overrides into the current filters and drops empty values. */
function queryParams(filters: FilterState, overrides: Partial<FilterState>): Record<string, string> {
    const merged = { ...filters, ...overrides };
    const params: Record<string, string> = {};

    for (const [key, value] of Object.entries(merged)) {
        if (value !== null && value !== '') {
            params[key] = value;
        }
    }

    return params;
}

/** Applies a filter change; the page resets because no page param is sent. */
function applyFilters(filters: FilterState, overrides: Partial<FilterState>): void {
    router.get('/admin/orders', queryParams(filters, overrides), {
        preserveState: true,
        preserveScroll: true,
    });
}

/** Decodes the HTML entities in Laravel's paginator link labels. */
function decodeLinkLabel(raw: string): string {
    return raw
        .replaceAll('&laquo;', '«')
        .replaceAll('&raquo;', '»')
        .replaceAll('&hellip;', '…');
}

/** "2× Adobo Bowl, 1× Sinigang" for the expandable day-by-day rows. */
function dishList(items: DeliveryItemSummary[]): string {
    return items.map((item) => `${item.quantity}× ${item.name}`).join(', ');
}

const SELECT_CLASS =
    'min-h-11 rounded-xl border border-slate-300 bg-white px-3 text-sm text-slate-700 focus:border-indigo-500 focus:ring-2 focus:ring-indigo-600 focus:outline-none dark:border-slate-700 dark:bg-slate-900 dark:text-slate-300';

const SECONDARY_BUTTON =
    'inline-flex min-h-11 items-center justify-center gap-1.5 rounded-xl border border-slate-300 bg-white px-3 text-sm font-medium text-slate-700 transition-colors hover:bg-slate-100 focus-visible:ring-2 focus-visible:ring-indigo-600 focus-visible:outline-none dark:border-slate-700 dark:bg-slate-900 dark:text-slate-300 dark:hover:bg-slate-800';

/**
 * The day-by-day delivery table shared by the desktop expanded row and the
 * mobile expanded card.
 */
function DeliveriesTable({ deliveries }: { deliveries: DeliverySummary[] }) {
    const { ref, isDragging, bind } = useDragScroll<HTMLDivElement>();

    return (
        <div
            ref={ref}
            {...bind}
            className={cn(
                'overflow-x-auto',
                isDragging ? 'cursor-grabbing select-none' : 'cursor-grab',
            )}
        >
            <table className="w-full min-w-[60rem] text-left text-sm">
                <thead>
                    <tr className="border-b border-slate-200 text-xs text-slate-500 uppercase dark:border-slate-800 dark:text-slate-400">
                        <th scope="col" className="py-2 pr-3 font-medium">Date</th>
                        <th scope="col" className="py-2 pr-3 font-medium">Meal</th>
                        <th scope="col" className="py-2 pr-3 font-medium">Dishes</th>
                        <th scope="col" className="py-2 pr-3 font-medium">Status</th>
                        <th scope="col" className="py-2 font-medium">Tracking</th>
                    </tr>
                </thead>
                <tbody className="divide-y divide-slate-100 dark:divide-slate-800">
                    {deliveries.map((delivery) => (
                        <tr key={delivery.id} className="align-top">
                            <td className="py-2.5 pr-3 whitespace-nowrap text-slate-700 tabular-nums dark:text-slate-300">
                                {delivery.date}
                            </td>
                            <td className="py-2.5 pr-3 whitespace-nowrap text-slate-700 dark:text-slate-300">
                                {delivery.meal_label}
                            </td>
                            <td className="py-2.5 pr-3 text-slate-600 dark:text-slate-400">
                                {delivery.items.length > 0
                                    ? dishList(delivery.items)
                                    : '—'}
                            </td>
                            <td className="py-2.5 pr-3">
                                <span
                                    className={cn(
                                        'inline-flex items-center rounded-full px-2.5 py-1 text-xs font-bold whitespace-nowrap',
                                        DELIVERY_BADGE[delivery.status] ??
                                            'bg-slate-100 text-slate-700 dark:bg-slate-800 dark:text-slate-300',
                                    )}
                                >
                                    {delivery.status_label}
                                </span>
                            </td>
                            <td className="py-2.5">
                                {delivery.tracking_link ? (
                                    <a
                                        href={delivery.tracking_link}
                                        target="_blank"
                                        rel="noopener noreferrer"
                                        className="inline-flex min-h-11 items-center gap-1.5 font-medium text-indigo-600 underline-offset-4 hover:underline dark:text-indigo-400 dark:hover:text-indigo-300"
                                    >
                                        <Bike className="size-4" aria-hidden="true" />
                                        Track
                                    </a>
                                ) : (
                                    <span className="text-slate-400 dark:text-slate-600">
                                        —
                                    </span>
                                )}
                            </td>
                        </tr>
                    ))}
                </tbody>
            </table>
        </div>
    );
}

/**
 * The row actions for one order, collapsed into a single icon button that
 * opens a dropdown. Only the applicable actions are listed — confirm
 * payment (unpaid + pending payment), mark completed (server-enforced:
 * only when everything is delivered), cancel (unpaid/ongoing) — plus
 * "Open". The server enforces every rule again on POST.
 */
function RowActions({ order }: { order: OrderRow }) {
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

    return (
        <DropdownMenu>
            <DropdownMenuTrigger
                aria-label={`More actions for ${order.order_number}`}
                className="inline-flex size-10 items-center justify-center rounded-xl border border-slate-300 bg-white text-slate-700 transition-colors hover:bg-slate-100 focus-visible:ring-2 focus-visible:ring-indigo-600 focus-visible:outline-none disabled:cursor-not-allowed disabled:opacity-40 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-300 dark:hover:bg-slate-800"
            >
                <EllipsisVertical className="size-5" aria-hidden="true" />
            </DropdownMenuTrigger>
            <DropdownMenuContent
                align="end"
                className="w-48 border-slate-200 dark:border-slate-800 dark:bg-slate-900"
            >
                <DropdownMenuItem asChild>
                    <Link
                        href={`/admin/orders/${order.id}`}
                        className="cursor-pointer text-slate-700 focus:text-slate-900 dark:text-slate-200 dark:focus:text-slate-100"
                    >
                        Open
                    </Link>
                </DropdownMenuItem>
                {order.can_confirm_payment ? (
                    <DropdownMenuItem
                        onSelect={confirmPayment}
                        className="cursor-pointer text-slate-700 focus:text-slate-900 dark:text-slate-200 dark:focus:text-slate-100"
                    >
                        Confirm payment
                    </DropdownMenuItem>
                ) : null}
                {order.can_complete ? (
                    <DropdownMenuItem
                        onSelect={complete}
                        className="cursor-pointer text-slate-700 focus:text-slate-900 dark:text-slate-200 dark:focus:text-slate-100"
                    >
                        Mark completed
                    </DropdownMenuItem>
                ) : null}
                {order.can_cancel ? (
                    <DropdownMenuItem
                        onSelect={cancel}
                        className="cursor-pointer text-red-700 focus:bg-red-50 focus:text-red-800 dark:text-red-400 dark:focus:bg-red-500/10 dark:focus:text-red-300"
                    >
                        Cancel
                    </DropdownMenuItem>
                ) : null}
            </DropdownMenuContent>
        </DropdownMenu>
    );
}

/**
 * The "Day X of Y" cell: label plus a thin progress bar.
 */
function ProgressCell({ progress }: { progress: Progress }) {
    const fraction =
        progress.total > 0 ? Math.min(1, progress.done / progress.total) : 0;

    return (
        <div className="min-w-28">
            <p className="text-sm font-medium whitespace-nowrap text-slate-800 tabular-nums dark:text-slate-200">
                Day {progress.day} of {progress.days}
            </p>
            <div
                role="img"
                aria-label={`${progress.done} of ${progress.total} delivery slots progressed`}
                className="mt-1 h-1.5 overflow-hidden rounded-full bg-slate-100 dark:bg-slate-800"
            >
                <div
                    className="h-full rounded-full bg-indigo-600"
                    style={{ width: `${Math.round(fraction * 100)}%` }}
                />
            </div>
        </div>
    );
}

/**
 * Admin Order List: every order across the three storefronts with status
 * tabs (with live counts), filters, search, a "Today's deliveries" view,
 * printable sheets, CSV export and per-row actions. Expanding a row shows
 * the day-by-day delivery table — all deliveries arrive eagerly, so
 * expanding needs no extra request.
 */
export default function AdminOrders({ orders, counts, filters }: Props) {
    const [expanded, setExpanded] = useState<Record<number, boolean>>({});
    const [search, setSearch] = useState(filters.q);

    // Keep the search box in sync when the query string changes through
    // other controls or a back/forward navigation.
    useEffect(() => {
        setSearch(filters.q);
    }, [filters.q]);

    const exportHref = useMemo(() => {
        const query = new URLSearchParams(queryParams(filters, {})).toString();

        return query === '' ? '/admin/orders/export' : `/admin/orders/export?${query}`;
    }, [filters]);

    const toggleExpanded = (id: number) =>
        setExpanded((current) => ({ ...current, [id]: !current[id] }));

    const submitSearch = (event: React.FormEvent<HTMLFormElement>) => {
        event.preventDefault();

        applyFilters(filters, { q: search.trim() });
    };

    const clearSearch = () => {
        setSearch('');

        applyFilters(filters, { q: '' });
    };

    const todayActive = filters.view === 'today';

    return (
        <>
            <Head title="Orders">
                <meta name="robots" content="noindex, nofollow" />
            </Head>

            <div className="flex flex-1 flex-col gap-6 bg-slate-50 px-4 py-6 dark:bg-slate-950 md:px-6 lg:px-8">
                <div className="flex flex-wrap items-end justify-between gap-3">
                    <div>
                        <h1 className="text-2xl font-semibold tracking-tight text-slate-900 dark:text-slate-100">
                            Orders
                        </h1>
                        <p className="mt-1 text-sm text-slate-600 dark:text-slate-400">
                            Every order across Onyx Table, Leaf &amp; Measure
                            and Sunny Crate.
                        </p>
                    </div>

                    <div className="flex flex-wrap items-center gap-2">
                        <a href="/admin/orders/create" className="inline-flex min-h-11 items-center justify-center gap-1.5 rounded-xl bg-slate-900 px-3 text-sm font-medium text-white transition-colors hover:bg-slate-700 focus-visible:ring-2 focus-visible:ring-indigo-600 focus-visible:outline-none dark:bg-slate-800">
                            <ClipboardList className="size-4" aria-hidden="true" />
                            New order
                        </a>
                        <a href={exportHref} className={SECONDARY_BUTTON}>
                            <FileDown className="size-4" aria-hidden="true" />
                            Export CSV
                        </a>
                        <a href="/admin/orders/kitchen-sheet" className={SECONDARY_BUTTON}>
                            <Printer className="size-4" aria-hidden="true" />
                            Kitchen sheet
                        </a>
                        <a href="/admin/orders/delivery-sheet" className={SECONDARY_BUTTON}>
                            <Printer className="size-4" aria-hidden="true" />
                            Delivery sheet
                        </a>
                    </div>
                </div>

                <section
                    aria-label="Filters"
                    className="rounded-2xl border border-slate-200 bg-white p-4 shadow-sm md:p-5 dark:border-slate-800 dark:bg-slate-900"
                >
                    <div className="flex flex-wrap items-center gap-2" role="group" aria-label="Status">
                        {STATUS_TABS.map((tab) => {
                            const active =
                                tab.value === 'all'
                                    ? filters.status === null
                                    : filters.status === tab.value;
                            const count = counts[tab.value];

                            return (
                                <button
                                    key={tab.value}
                                    type="button"
                                    onClick={() =>
                                        applyFilters(filters, {
                                            status:
                                                tab.value === 'all' ? null : tab.value,
                                        })
                                    }
                                    aria-pressed={active}
                                    className={cn(
                                        'inline-flex min-h-11 items-center gap-2 rounded-xl px-4 text-sm font-medium transition-colors focus-visible:ring-2 focus-visible:ring-indigo-600 focus-visible:outline-none',
                                        active
                                            ? 'bg-slate-900 text-white dark:bg-slate-800'
                                            : 'text-slate-600 hover:bg-slate-100 dark:text-slate-400 dark:hover:bg-slate-800',
                                    )}
                                >
                                    {tab.label}
                                    <span
                                        className={cn(
                                            'rounded-full px-2 py-0.5 text-xs font-bold tabular-nums',
                                            active
                                                ? 'bg-white/20 text-white'
                                                : 'bg-slate-100 text-slate-600 dark:bg-slate-800 dark:text-slate-400',
                                        )}
                                    >
                                        {count}
                                    </span>
                                </button>
                            );
                        })}
                    </div>

                    <div className="mt-4 flex flex-wrap items-center gap-2">
                        <form onSubmit={submitSearch} className="flex min-w-0 flex-1 items-center gap-2">
                            <label htmlFor="order-search" className="sr-only">
                                Search orders
                            </label>
                            <div className="relative min-w-0 flex-1 sm:max-w-xs">
                                <Search
                                    className="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-slate-400 dark:text-slate-500"
                                    aria-hidden="true"
                                />
                                <input
                                    id="order-search"
                                    type="search"
                                    value={search}
                                    onChange={(event) => setSearch(event.target.value)}
                                    placeholder="Order #, customer, phone, email…"
                                    className="min-h-11 w-full rounded-xl border border-slate-300 bg-white pr-3 pl-9 text-sm text-slate-900 placeholder:text-slate-400 focus:border-indigo-500 focus:ring-2 focus:ring-indigo-600 focus:outline-none dark:border-slate-700 dark:bg-slate-900 dark:text-slate-100 dark:placeholder:text-slate-500"
                                />
                            </div>
                            <button
                                type="submit"
                                className={SECONDARY_BUTTON}
                            >
                                Search
                            </button>
                            {filters.q !== '' ? (
                                <button
                                    type="button"
                                    onClick={clearSearch}
                                    className={SECONDARY_BUTTON}
                                >
                                    <X className="size-4" aria-hidden="true" />
                                    Clear
                                </button>
                            ) : null}
                        </form>

                        <label className="sr-only" htmlFor="storefront-filter">
                            Storefront
                        </label>
                        <select
                            id="storefront-filter"
                            value={filters.storefront ?? ''}
                            onChange={(event) =>
                                applyFilters(filters, {
                                    storefront: event.target.value === '' ? null : event.target.value,
                                })
                            }
                            className={SELECT_CLASS}
                        >
                            <option value="">All storefronts</option>
                            {STOREFRONT_OPTIONS.map((option) => (
                                <option key={option.value} value={option.value}>
                                    {option.label}
                                </option>
                            ))}
                        </select>

                        <label className="sr-only" htmlFor="type-filter">
                            Order type
                        </label>
                        <select
                            id="type-filter"
                            value={filters.type ?? ''}
                            onChange={(event) =>
                                applyFilters(filters, {
                                    type: event.target.value === '' ? null : event.target.value,
                                })
                            }
                            className={SELECT_CLASS}
                        >
                            <option value="">All types</option>
                            {TYPE_OPTIONS.map((option) => (
                                <option key={option.value} value={option.value}>
                                    {option.label}
                                </option>
                            ))}
                        </select>

                        <label className="sr-only" htmlFor="payment-filter">
                            Payment
                        </label>
                        <select
                            id="payment-filter"
                            value={filters.payment ?? ''}
                            onChange={(event) =>
                                applyFilters(filters, {
                                    payment: event.target.value === '' ? null : event.target.value,
                                })
                            }
                            className={SELECT_CLASS}
                        >
                            <option value="">All payments</option>
                            {PAYMENT_OPTIONS.map((option) => (
                                <option key={option.value} value={option.value}>
                                    {option.label}
                                </option>
                            ))}
                        </select>

                        <button
                            type="button"
                            onClick={() =>
                                applyFilters(filters, {
                                    view: todayActive ? null : 'today',
                                    meal: null,
                                })
                            }
                            aria-pressed={todayActive}
                            className={cn(
                                SECONDARY_BUTTON,
                                todayActive &&
                                    'border-indigo-600 bg-indigo-600 text-white hover:bg-indigo-700',
                            )}
                        >
                            <CalendarClock className="size-4" aria-hidden="true" />
                            Today&apos;s deliveries
                        </button>

                        {todayActive ? (
                            <>
                                <label className="sr-only" htmlFor="meal-filter">
                                    Meal
                                </label>
                                <select
                                    id="meal-filter"
                                    value={filters.meal ?? ''}
                                    onChange={(event) =>
                                        applyFilters(filters, {
                                            meal: event.target.value === '' ? null : event.target.value,
                                        })
                                    }
                                    className={SELECT_CLASS}
                                >
                                    <option value="">All meals</option>
                                    {MEAL_OPTIONS.map((option) => (
                                        <option key={option.value} value={option.value}>
                                            {option.label}
                                        </option>
                                    ))}
                                </select>
                            </>
                        ) : null}
                    </div>
                </section>

                {orders.data.length === 0 ? (
                    <div className="rounded-2xl border border-slate-200 bg-white p-10 text-center shadow-sm dark:border-slate-800 dark:bg-slate-900">
                        <h2 className="text-base font-semibold text-slate-800 dark:text-slate-200">
                            No orders found
                        </h2>
                        <p className="mt-1 text-sm text-slate-500 dark:text-slate-400">
                            Try clearing the filters or the search term.
                        </p>
                    </div>
                ) : (
                    <>
                        {/* Desktop table */}
                        <section
                            aria-label="Orders"
                            className="hidden rounded-2xl border border-slate-200 bg-white shadow-sm lg:block dark:border-slate-800 dark:bg-slate-900"
                        >
                            <DragScrollContainer>
                                <table className="w-full min-w-[60rem] text-left text-sm">
                                <thead>
                                    <tr className="border-b border-slate-200 text-xs text-slate-500 uppercase dark:border-slate-800 dark:text-slate-400">
                                        <th scope="col" className="px-4 py-3 font-medium">Customer</th>
                                        <th scope="col" className="px-3 py-3 font-medium">Storefront</th>
                                        <th scope="col" className="px-3 py-3 font-medium">Type</th>
                                        <th scope="col" className="px-3 py-3 font-medium">Days</th>
                                        <th scope="col" className="px-3 py-3 font-medium">Start – End</th>
                                        <th scope="col" className="px-3 py-3 font-medium">Meals</th>
                                        <th scope="col" className="px-3 py-3 font-medium">Progress</th>
                                        <th scope="col" className="px-3 py-3 font-medium">Total</th>
                                        <th scope="col" className="px-3 py-3 font-medium">Status</th>
                                        <th scope="col" className="px-4 py-3 font-medium">Actions</th>
                                    </tr>
                                </thead>
                                <tbody className="divide-y divide-slate-100 dark:divide-slate-800">
                                    {orders.data.map((order) => (
                                        <OrderRowGroup
                                            key={order.id}
                                            order={order}
                                            expanded={expanded[order.id] ?? false}
                                            onToggle={() => toggleExpanded(order.id)}
                                        />
                                    ))}
                                </tbody>
                            </table>
                            </DragScrollContainer>
                        </section>

                        {/* Mobile cards */}
                        <ul className="flex flex-col gap-3 lg:hidden">
                            {orders.data.map((order) => (
                                <OrderCard
                                    key={order.id}
                                    order={order}
                                    expanded={expanded[order.id] ?? false}
                                    onToggle={() => toggleExpanded(order.id)}
                                />
                            ))}
                        </ul>
                    </>
                )}

                {orders.last_page > 1 ? (
                    <nav
                        aria-label="Orders pages"
                        className="flex flex-wrap items-center justify-center gap-2"
                    >
                        {orders.links.map((link, index) => (
                            <Link
                                key={`${link.label}-${index}`}
                                href={link.url ?? '#'}
                                aria-disabled={link.url === null}
                                aria-current={link.active ? 'page' : undefined}
                                className={cn(
                                    'inline-flex min-h-11 min-w-11 items-center justify-center rounded-xl px-3 text-sm font-semibold transition-colors',
                                    link.active
                                        ? 'bg-slate-900 text-white dark:bg-slate-800'
                                        : 'border border-slate-200 bg-white text-slate-700 hover:bg-slate-100 dark:border-slate-800 dark:bg-slate-900 dark:text-slate-300 dark:hover:bg-slate-800',
                                    link.url === null && 'pointer-events-none opacity-40',
                                )}
                            >
                                {decodeLinkLabel(link.label)}
                            </Link>
                        ))}
                    </nav>
                ) : null}
            </div>
        </>
    );
}

/**
 * One desktop row plus its expandable day-by-day panel (rendered as a
 * full-width second row).
 */
function OrderRowGroup({
    order,
    expanded,
    onToggle,
}: {
    order: OrderRow;
    expanded: boolean;
    onToggle: () => void;
}) {
    return (
        <>
            <tr className="align-top transition-colors hover:bg-slate-50 dark:hover:bg-slate-800/50">
                <td className="px-4 py-3">
                    <div className="flex items-start gap-2">
                        <button
                            type="button"
                            onClick={onToggle}
                            aria-expanded={expanded}
                            aria-label={
                                expanded
                                    ? `Hide deliveries for ${order.order_number}`
                                    : `Show deliveries for ${order.order_number}`
                            }
                            className="mt-0.5 inline-flex size-11 shrink-0 items-center justify-center rounded-lg text-slate-500 transition-colors hover:bg-slate-100 hover:text-slate-900 focus-visible:ring-2 focus-visible:ring-indigo-600 focus-visible:outline-none dark:text-slate-400 dark:hover:bg-slate-800 dark:hover:text-slate-100"
                        >
                            {expanded ? (
                                <ChevronDown className="size-5" aria-hidden="true" />
                            ) : (
                                <ChevronRight className="size-5" aria-hidden="true" />
                            )}
                        </button>
                        <div className="min-w-0">
                            <p className="font-medium text-slate-900 dark:text-slate-100">{order.customer}</p>
                            <p className="font-mono text-xs text-slate-500 dark:text-slate-400">{order.order_number}</p>
                            <p className="truncate text-xs text-slate-500 dark:text-slate-400" title={order.email ?? undefined}>{order.email ?? '—'}</p>
                        </div>
                    </div>
                </td>
                <td className="px-3 py-3 whitespace-nowrap text-slate-700 dark:text-slate-300">{order.storefront_label}</td>
                <td className="px-3 py-3 whitespace-nowrap text-slate-700 dark:text-slate-300">{order.type_label}</td>
                <td className="px-3 py-3 text-slate-700 tabular-nums dark:text-slate-300">{order.days}</td>
                <td className="px-3 py-3 whitespace-nowrap text-slate-700 tabular-nums dark:text-slate-300">
                    {order.start_date}
                    <span className="text-slate-400 dark:text-slate-600"> → </span>
                    {order.end_date}
                </td>
                <td className="px-3 py-3 whitespace-nowrap text-slate-700 dark:text-slate-300">{order.meals_label}</td>
                <td className="px-3 py-3">
                    <ProgressCell progress={order.progress} />
                </td>
                <td className="px-3 py-3 whitespace-nowrap font-semibold text-slate-900 tabular-nums dark:text-slate-100">
                    {order.total}
                </td>
                <td className="px-3 py-3">
                    <span
                        className={cn(
                            'inline-flex items-center rounded-full px-2.5 py-1 text-xs font-bold whitespace-nowrap',
                            STATUS_BADGE[order.status],
                        )}
                    >
                        {order.status_label}
                    </span>
                </td>
                <td className="px-4 py-3">
                    <RowActions order={order} />
                </td>
            </tr>
            {expanded ? (
                <tr className="bg-slate-50 dark:bg-slate-950/50">
                    <td colSpan={10} className="px-4 pt-1 pb-4">
                        <p className="mt-2 mb-2 text-xs font-semibold tracking-wide text-slate-500 uppercase dark:text-slate-400">
                            Day by day
                        </p>
                        <div className="rounded-xl border border-slate-200 bg-white p-4 dark:border-slate-800 dark:bg-slate-900">
                            <DeliveriesTable deliveries={order.deliveries} />
                        </div>
                    </td>
                </tr>
            ) : null}
        </>
    );
}

/**
 * One mobile card with the same data and the same expandable panel.
 */
function OrderCard({
    order,
    expanded,
    onToggle,
}: {
    order: OrderRow;
    expanded: boolean;
    onToggle: () => void;
}) {
    return (
        <li className="rounded-2xl border border-slate-200 bg-white p-4 shadow-sm dark:border-slate-800 dark:bg-slate-900">
            <div className="flex items-start justify-between gap-3">
                <div className="min-w-0">
                    <p className="font-medium text-slate-900 dark:text-slate-100">{order.customer}</p>
                    <p className="font-mono text-xs text-slate-500 dark:text-slate-400">{order.order_number}</p>
                    <p className="truncate text-xs text-slate-500 dark:text-slate-400" title={order.email ?? undefined}>{order.email ?? '—'}</p>
                </div>
                <span
                    className={cn(
                        'inline-flex shrink-0 items-center rounded-full px-2.5 py-1 text-xs font-bold',
                        STATUS_BADGE[order.status],
                    )}
                >
                    {order.status_label}
                </span>
            </div>

            <dl className="mt-3 grid grid-cols-2 gap-x-4 gap-y-2 text-sm">
                <div>
                    <dt className="text-xs text-slate-500 dark:text-slate-400">Storefront</dt>
                    <dd className="text-slate-700 dark:text-slate-300">{order.storefront_label}</dd>
                </div>
                <div>
                    <dt className="text-xs text-slate-500 dark:text-slate-400">Type</dt>
                    <dd className="text-slate-700 dark:text-slate-300">{order.type_label}</dd>
                </div>
                <div>
                    <dt className="text-xs text-slate-500 dark:text-slate-400">Days</dt>
                    <dd className="text-slate-700 tabular-nums dark:text-slate-300">{order.days}</dd>
                </div>
                <div>
                    <dt className="text-xs text-slate-500 dark:text-slate-400">Meals</dt>
                    <dd className="text-slate-700 dark:text-slate-300">{order.meals_label}</dd>
                </div>
                <div className="col-span-2">
                    <dt className="text-xs text-slate-500 dark:text-slate-400">Start – End</dt>
                    <dd className="text-slate-700 tabular-nums dark:text-slate-300">
                        {order.start_date} → {order.end_date}
                    </dd>
                </div>
                <div className="col-span-2">
                    <dt className="text-xs text-slate-500 dark:text-slate-400">Progress</dt>
                    <dd className="text-slate-700 dark:text-slate-300">
                        <ProgressCell progress={order.progress} />
                    </dd>
                </div>
                <div>
                    <dt className="text-xs text-slate-500 dark:text-slate-400">Total</dt>
                    <dd className="font-semibold text-slate-900 tabular-nums dark:text-slate-100">{order.total}</dd>
                </div>
                <div>
                    <dt className="text-xs text-slate-500 dark:text-slate-400">Payment</dt>
                    <dd className="text-slate-700 dark:text-slate-300">
                        {order.payment
                            ? `${order.payment.method_label} · ${order.payment.status_label}`
                            : '—'}
                    </dd>
                </div>
            </dl>

            <div className="mt-4 flex flex-wrap items-center gap-2">
                <RowActions order={order} />
                <button
                    type="button"
                    onClick={onToggle}
                    aria-expanded={expanded}
                    className="inline-flex min-h-11 items-center gap-1.5 rounded-xl border border-slate-300 bg-white px-3 text-sm font-medium text-slate-700 transition-colors hover:bg-slate-100 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-300 dark:hover:bg-slate-800"
                >
                    {expanded ? 'Hide deliveries' : 'Deliveries'}
                    {expanded ? (
                        <ChevronDown className="size-4" aria-hidden="true" />
                    ) : (
                        <ChevronRight className="size-4" aria-hidden="true" />
                    )}
                </button>
            </div>

            {expanded ? (
                <div className="mt-4 rounded-xl border border-slate-200 bg-slate-50 p-4 dark:border-slate-800 dark:bg-slate-950/50">
                    <p className="mt-0 mb-2 text-xs font-semibold tracking-wide text-slate-500 uppercase dark:text-slate-400">
                        Day by day
                    </p>
                    <DeliveriesTable deliveries={order.deliveries} />
                </div>
            ) : null}
        </li>
    );
}
