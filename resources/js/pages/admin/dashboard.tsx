import { Head, Link, router } from '@inertiajs/react';
import { useState } from 'react';
import { Inbox, MoonStar, ShoppingCart, Timer, Utensils } from 'lucide-react';
import type { LucideIcon } from 'lucide-react';
import StatBar from '@/components/admin/stat-bar';

type StatCard = {
    label: string;
    count: number;
    href: string;
};

type RevenuePoint = {
    label: string;
    total: number;
};

type ChartRange = 'this_month' | '3m' | '6m' | '12m' | 'this_year';

type ChartBucket = {
    label: string;
    total: number;
};

type Chart = {
    range: ChartRange;
    buckets: ChartBucket[];
};

type DishBreakdown = {
    name: string;
    quantity: number;
};

type DeliveryRow = {
    id: number;
    order_number: string;
    customer: string;
    address: string;
    meal: string;
    meal_label: string;
    status: string;
    status_label: string;
};

type EndingSoonOrder = {
    order_number: string;
    customer: string;
    days_left: number;
    end_date: string;
};

type PromotionRow = {
    title: string;
    storefronts: string[];
    starts_at_label: string;
    ends_at_label: string;
};

type Props = {
    cards: {
        ongoingOrders: StatCard;
        unclosedOrders: StatCard;
        todayLunch: StatCard;
        todayDinner: StatCard;
        subscriptionsEndingSoon: StatCard;
    };
    revenue: RevenuePoint[];
    chart: Chart;
    ordersByDish: DishBreakdown[];
    subscriptionPicks: DishBreakdown[];
    todayTomorrow: {
        today: DeliveryRow[];
        tomorrow: DeliveryRow[];
    };
    endingSoonOrders: EndingSoonOrder[];
    promotions: {
        running: PromotionRow[];
        upcoming: PromotionRow[];
    };
};

/** Every panel on the page: white card in light mode, slate-900 in dark. */
const PANEL =
    'rounded-2xl border border-slate-200 bg-white p-5 shadow-sm dark:border-slate-800 dark:bg-slate-900 md:p-6';

/** Muted body copy inside a panel. */
const MUTED = 'text-sm text-slate-600 dark:text-slate-400';

/** Panel heading. */
const HEADING = 'text-base font-semibold text-slate-900 dark:text-slate-100';

/** "View all" link in a panel header. */
const VIEW_ALL =
    'shrink-0 text-sm font-medium text-indigo-600 hover:text-indigo-700 dark:text-indigo-400 dark:hover:text-indigo-300';

/** Formats an amount as whole pesos, e.g. ₱12,345. */
function formatPeso(value: number): string {
    return `₱${value.toLocaleString('en-PH', { maximumFractionDigits: 0 })}`;
}

/** Formats an ISO date (2026-12-18) as "Dec 18, 2026". */
function formatDay(iso: string): string {
    return new Date(`${iso}T00:00:00`).toLocaleDateString('en-PH', {
        month: 'short',
        day: 'numeric',
        year: 'numeric',
    });
}

const CARD_ICONS: Record<keyof Props['cards'], LucideIcon> = {
    ongoingOrders: ShoppingCart,
    unclosedOrders: Inbox,
    todayLunch: Utensils,
    todayDinner: MoonStar,
    subscriptionsEndingSoon: Timer,
};

/** A panel header with title, subtitle and an optional "view all" link. */
function PanelHeader({
    title,
    subtitle,
    href,
}: {
    title: string;
    subtitle: string;
    href?: string;
}) {
    return (
        <div className="flex flex-wrap items-start justify-between gap-3">
            <div>
                <h2 className={HEADING}>{title}</h2>
                <p className={`mt-1 ${MUTED}`}>{subtitle}</p>
            </div>
            {href ? (
                <Link href={href} className={VIEW_ALL}>
                    View all
                </Link>
            ) : null}
        </div>
    );
}

/** The revenue chart ranges, in display order, and their query values. */
const CHART_OPTIONS: Array<{ value: ChartRange; label: string }> = [
    { value: 'this_month', label: 'This month' },
    { value: '3m', label: '3 months' },
    { value: '6m', label: '6 months' },
    { value: '12m', label: '12 months' },
    { value: 'this_year', label: 'This year' },
];

/**
 * Pill buttons for the chart range. The active range is filled; every
 * target is at least 40px tall and announces its state via aria-pressed.
 */
function RangeSelector({
    active,
    busy,
    onSelect,
}: {
    active: ChartRange;
    busy: boolean;
    onSelect: (range: ChartRange) => void;
}) {
    return (
        <div role="group" aria-label="Revenue range" className="flex flex-wrap gap-2">
            {CHART_OPTIONS.map((option) => {
                const isActive = option.value === active;

                return (
                    <button
                        key={option.value}
                        type="button"
                        aria-pressed={isActive}
                        disabled={busy}
                        onClick={() => onSelect(option.value)}
                        className={
                            isActive
                                ? 'inline-flex min-h-10 items-center justify-center rounded-full bg-indigo-600 px-4 text-sm font-semibold text-white transition-colors focus-visible:ring-2 focus-visible:ring-indigo-600 focus-visible:ring-offset-2 focus-visible:outline-none dark:bg-indigo-500 dark:focus-visible:ring-offset-slate-900'
                                : 'inline-flex min-h-10 items-center justify-center rounded-full border border-slate-300 bg-white px-4 text-sm font-medium text-slate-700 transition-colors hover:border-indigo-300 hover:text-indigo-700 focus-visible:ring-2 focus-visible:ring-indigo-600 focus-visible:ring-offset-2 focus-visible:outline-none dark:border-slate-700 dark:bg-slate-900 dark:text-slate-300 dark:hover:border-indigo-700 dark:hover:text-indigo-300 dark:focus-visible:ring-offset-slate-900'
                        }
                    >
                        {option.label}
                    </button>
                );
            })}
        </div>
    );
}

/**
 * Hand-built inline SVG bar chart — no chart library. One bar per
 * server-computed bucket (a month, or a day for "this month"). Bars
 * scale to the largest bucket, show their value on top, and expose the
 * exact figure to pointers (<title>) and keyboard (focusable bars with
 * an aria-label).
 */
function RevenueChart({ buckets }: { buckets: ChartBucket[] }) {
    const max = Math.max(...buckets.map((bucket) => bucket.total), 1);
    const width = 640;
    const height = 240;
    const padding = { top: 28, right: 8, bottom: 32, left: 8 };
    const chartWidth = width - padding.left - padding.right;
    const chartHeight = height - padding.top - padding.bottom;
    const slot = chartWidth / buckets.length;
    const barWidth = Math.min(88, slot * 0.55);

    return (
        <svg
            viewBox={`0 0 ${width} ${height}`}
            className="w-full"
            role="img"
            aria-label="Revenue from confirmed payments"
        >
            {[0.5, 1].map((fraction) => (
                <line
                    key={fraction}
                    x1={padding.left}
                    x2={width - padding.right}
                    y1={padding.top + chartHeight * fraction}
                    y2={padding.top + chartHeight * fraction}
                    className="stroke-slate-100 dark:stroke-slate-800"
                    strokeWidth={1}
                />
            ))}

            {buckets.map((bucket, index) => {
                const barHeight = Math.max(2, (bucket.total / max) * chartHeight);
                const x = padding.left + slot * index + (slot - barWidth) / 2;
                const y = padding.top + chartHeight - barHeight;
                const label = `${bucket.label}: ${formatPeso(bucket.total)}`;

                return (
                    <g key={bucket.label}>
                        <rect
                            x={x}
                            y={y}
                            width={barWidth}
                            height={barHeight}
                            rx={8}
                            tabIndex={0}
                            aria-label={label}
                            className="fill-indigo-600 focus:outline-none focus-visible:fill-indigo-800 dark:fill-indigo-500"
                        >
                            <title>{label}</title>
                        </rect>
                        <text
                            x={x + barWidth / 2}
                            y={y - 8}
                            textAnchor="middle"
                            className="fill-slate-700 text-xs font-medium dark:fill-slate-300"
                        >
                            {formatPeso(bucket.total)}
                        </text>
                        <text
                            x={x + barWidth / 2}
                            y={height - 10}
                            textAnchor="middle"
                            className="fill-slate-500 text-xs dark:fill-slate-400"
                        >
                            {bucket.label}
                        </text>
                    </g>
                );
            })}
        </svg>
    );
}

/**
 * Horizontal bar list for quantity breakdowns — the shared StatBar row
 * for both "Orders by dish" and "Current subscription picks".
 */
function StatBars({
    rows,
    formatValue,
}: {
    rows: DishBreakdown[];
    formatValue: (quantity: number) => string;
}) {
    const max = Math.max(...rows.map((row) => row.quantity), 1);

    return (
        <ul className="flex flex-col gap-3">
            {rows.map((row) => (
                <StatBar
                    key={row.name}
                    label={row.name}
                    value={row.quantity}
                    max={max}
                    valueLabel={formatValue(row.quantity)}
                />
            ))}
        </ul>
    );
}

const MEAL_CHIP: Record<string, string> = {
    lunch: 'bg-amber-50 text-amber-700 dark:bg-amber-500/10 dark:text-amber-400',
    dinner: 'bg-indigo-50 text-indigo-700 dark:bg-indigo-500/10 dark:text-indigo-400',
};

/**
 * One day group of the deliveries widget: slot chip, order number,
 * customer, short address and the slot status.
 */
function DeliveryGroup({ heading, rows }: { heading: string; rows: DeliveryRow[] }) {
    return (
        <div className="min-w-0">
            <h3 className="flex items-baseline gap-2 text-sm font-semibold text-slate-900 dark:text-slate-100">
                {heading}
                <span className="text-xs font-normal tabular-nums text-slate-500 dark:text-slate-400">
                    {rows.length}
                </span>
            </h3>
            {rows.length === 0 ? (
                <p className={`mt-3 ${MUTED}`}>Nothing to deliver.</p>
            ) : (
                <ul className="mt-3 flex flex-col divide-y divide-slate-100 dark:divide-slate-800">
                    {rows.map((row) => (
                        <li
                            key={row.id}
                            className="flex items-start gap-3 py-2.5 first:pt-0 last:pb-0"
                        >
                            <span
                                className={`mt-0.5 flex size-8 shrink-0 items-center justify-center rounded-lg ${
                                    MEAL_CHIP[row.meal] ?? MEAL_CHIP.lunch
                                }`}
                            >
                                {row.meal === 'dinner' ? (
                                    <MoonStar
                                        className="size-4"
                                        aria-hidden="true"
                                    />
                                ) : (
                                    <Utensils
                                        className="size-4"
                                        aria-hidden="true"
                                    />
                                )}
                            </span>
                            <div className="min-w-0 flex-1">
                                <p className="truncate text-sm font-medium text-slate-900 dark:text-slate-100">
                                    {row.order_number}
                                    <span className="font-normal text-slate-500 dark:text-slate-400">
                                        {' '}
                                        · {row.customer}
                                    </span>
                                </p>
                                <p className="truncate text-xs text-slate-500 dark:text-slate-400">
                                    {row.address}
                                </p>
                            </div>
                            <span className="shrink-0 rounded-full bg-slate-100 px-2 py-0.5 text-xs font-medium whitespace-nowrap text-slate-700 dark:bg-slate-800 dark:text-slate-300">
                                {row.status_label}
                            </span>
                        </li>
                    ))}
                </ul>
            )}
        </div>
    );
}

/** One running/upcoming group of the promotions widget. */
function PromotionGroup({
    heading,
    rows,
    emptyLabel,
}: {
    heading: string;
    rows: PromotionRow[];
    emptyLabel: string;
}) {
    return (
        <div className="min-w-0">
            <h3 className="flex items-baseline gap-2 text-sm font-semibold text-slate-900 dark:text-slate-100">
                {heading}
                <span className="text-xs font-normal tabular-nums text-slate-500 dark:text-slate-400">
                    {rows.length}
                </span>
            </h3>
            {rows.length === 0 ? (
                <p className={`mt-3 ${MUTED}`}>{emptyLabel}</p>
            ) : (
                <ul className="mt-3 flex flex-col divide-y divide-slate-100 dark:divide-slate-800">
                    {rows.map((row) => (
                        <li
                            key={row.title}
                            className="py-2.5 first:pt-0 last:pb-0"
                        >
                            <div className="flex items-baseline justify-between gap-3">
                                <p className="truncate text-sm font-medium text-slate-900 dark:text-slate-100">
                                    {row.title}
                                </p>
                                <p className="shrink-0 text-xs tabular-nums text-slate-500 dark:text-slate-400">
                                    {row.starts_at_label} – {row.ends_at_label}
                                </p>
                            </div>
                            <p className="mt-0.5 truncate text-xs text-slate-500 dark:text-slate-400">
                                {row.storefronts.join(' · ')}
                            </p>
                        </li>
                    ))}
                </ul>
            )}
        </div>
    );
}

/**
 * Admin dashboard. Every value arrives pre-computed from the server; the
 * page only renders it and links each card to its filtered admin list.
 * The revenue chart re-fetches just its prop when the range changes.
 */
export default function AdminDashboard({
    cards,
    revenue,
    chart,
    ordersByDish,
    subscriptionPicks,
    todayTomorrow,
    endingSoonOrders,
    promotions,
}: Props) {
    const [chartBusy, setChartBusy] = useState(false);

    /** Partial-reloads the chart with the newly selected range. */
    const selectRange = (range: ChartRange) => {
        if (range === chart.range) {
            return;
        }

        router.get(
            '/admin',
            { range },
            {
                preserveState: true,
                preserveScroll: true,
                only: ['chart'],
                onBefore: () => setChartBusy(true),
                onFinish: () => setChartBusy(false),
            },
        );
    };

    return (
        <>
            <Head title="Admin dashboard">
                <meta name="robots" content="noindex, nofollow" />
            </Head>

            <div className="flex flex-1 flex-col gap-6 bg-slate-50 px-4 py-6 dark:bg-slate-950 md:px-6 lg:px-8">
                <div>
                    <h1 className="text-2xl font-semibold tracking-tight text-slate-900 dark:text-slate-100">
                        Dashboard
                    </h1>
                    <p className="mt-1 text-sm text-slate-600 dark:text-slate-400">
                        A calm overview of the kitchen — orders, deliveries and
                        revenue at a glance.
                    </p>
                </div>

                <section aria-label="Key numbers">
                    <div className="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-5">
                        {(Object.keys(cards) as Array<keyof Props['cards']>).map(
                            (key) => {
                                const card = cards[key];
                                const Icon = CARD_ICONS[key];

                                return (
                                    <a
                                        key={key}
                                        href={card.href}
                                        className="group rounded-2xl border border-slate-200 bg-white p-5 shadow-sm transition-colors hover:border-indigo-300 focus-visible:ring-2 focus-visible:ring-indigo-600 focus-visible:outline-none dark:border-slate-800 dark:bg-slate-900 dark:hover:border-indigo-700"
                                    >
                                        <span className="flex size-10 items-center justify-center rounded-xl bg-indigo-50 text-indigo-600 dark:bg-indigo-500/10 dark:text-indigo-400">
                                            <Icon
                                                className="size-5"
                                                aria-hidden="true"
                                            />
                                        </span>
                                        <p className="mt-4 text-3xl font-semibold tracking-tight text-slate-900 tabular-nums dark:text-slate-100">
                                            {card.count}
                                        </p>
                                        <p className="mt-1 text-sm text-slate-600 dark:text-slate-400">
                                            {card.label}
                                        </p>
                                    </a>
                                );
                            },
                        )}
                    </div>
                </section>

                <div className="grid grid-cols-1 gap-6 xl:grid-cols-2">
                    <section
                        aria-label="Deliveries today and tomorrow"
                        className={PANEL}
                    >
                        <PanelHeader
                            title="Deliveries today & tomorrow"
                            subtitle="Active slots on ongoing orders, by meal."
                            href="/admin/orders?view=today"
                        />
                        <div className="mt-6 grid grid-cols-1 gap-6 sm:grid-cols-2">
                            <DeliveryGroup
                                heading="Today"
                                rows={todayTomorrow.today}
                            />
                            <DeliveryGroup
                                heading="Tomorrow"
                                rows={todayTomorrow.tomorrow}
                            />
                        </div>
                    </section>

                    <section
                        aria-label="Subscriptions ending soon"
                        className={PANEL}
                    >
                        <PanelHeader
                            title="Subscriptions ending soon"
                            subtitle="Ongoing subscriptions with the fewest delivery days left."
                            href="/admin/orders?type=subscription&view=ending-soon"
                        />
                        <div className="mt-6">
                            {endingSoonOrders.length === 0 ? (
                                <p className={MUTED}>
                                    No subscriptions are ending soon.
                                </p>
                            ) : (
                                <ul className="flex flex-col divide-y divide-slate-100 dark:divide-slate-800">
                                    {endingSoonOrders.map((row) => (
                                        <li
                                            key={row.order_number}
                                            className="flex items-center justify-between gap-3 py-2.5 first:pt-0 last:pb-0"
                                        >
                                            <div className="min-w-0">
                                                <p className="truncate text-sm font-medium text-slate-900 dark:text-slate-100">
                                                    {row.order_number}
                                                </p>
                                                <p className="truncate text-xs text-slate-500 dark:text-slate-400">
                                                    {row.customer}
                                                </p>
                                            </div>
                                            <div className="shrink-0 text-right">
                                                <p className="text-sm font-semibold text-slate-900 tabular-nums dark:text-slate-100">
                                                    {row.days_left}{' '}
                                                    {row.days_left === 1
                                                        ? 'day'
                                                        : 'days'}{' '}
                                                    left
                                                </p>
                                                <p className="text-xs text-slate-500 dark:text-slate-400">
                                                    Ends {formatDay(row.end_date)}
                                                </p>
                                            </div>
                                        </li>
                                    ))}
                                </ul>
                            )}
                        </div>
                    </section>
                </div>

                <section
                    aria-label="Revenue"
                    aria-busy={chartBusy}
                    className={`${PANEL} transition-opacity ${
                        chartBusy ? 'opacity-50' : ''
                    }`}
                >
                    <PanelHeader
                        title="Revenue"
                        subtitle="Confirmed payments only, in pesos."
                    />
                    <div className="mt-6">
                        <RangeSelector
                            active={chart.range}
                            busy={chartBusy}
                            onSelect={selectRange}
                        />
                    </div>
                    <div className="mt-6">
                        <RevenueChart buckets={chart.buckets} />
                    </div>
                    <div className="mt-6 border-t border-slate-100 pt-4 dark:border-slate-800">
                        <dl className="grid grid-cols-2 gap-4 sm:grid-cols-4">
                            {revenue.map((point) => (
                                <div key={point.label}>
                                    <dt className="text-xs text-slate-500 dark:text-slate-400">
                                        {point.label}
                                    </dt>
                                    <dd className="mt-1 text-sm font-semibold tabular-nums text-slate-900 dark:text-slate-100">
                                        {formatPeso(point.total)}
                                    </dd>
                                </div>
                            ))}
                        </dl>
                    </div>
                </section>

                <div className="grid grid-cols-1 gap-6 xl:grid-cols-2">
                    <section aria-label="Orders by dish" className={PANEL}>
                        <PanelHeader
                            title="Orders by dish"
                            subtitle="Most delivered dishes across paid orders."
                        />
                        <div className="mt-6">
                            {ordersByDish.length === 0 ? (
                                <p className={MUTED}>No paid orders yet.</p>
                            ) : (
                                <StatBars
                                    rows={ordersByDish}
                                    formatValue={(quantity) => `${quantity} ordered`}
                                />
                            )}
                        </div>
                    </section>

                    <section
                        aria-label="Current subscription picks"
                        className={PANEL}
                    >
                        <PanelHeader
                            title="Current subscription picks"
                            subtitle="Most chosen dishes in active subscriptions' upcoming deliveries."
                        />
                        <div className="mt-6">
                            {subscriptionPicks.length === 0 ? (
                                <p className={MUTED}>
                                    No upcoming subscription deliveries.
                                </p>
                            ) : (
                                <StatBars
                                    rows={subscriptionPicks}
                                    formatValue={(quantity) => `${quantity}×`}
                                />
                            )}
                        </div>
                    </section>
                </div>

                <section aria-label="Promotions" className={PANEL}>
                    <PanelHeader
                        title="Promotions"
                        subtitle="What is live now and what is scheduled next."
                        href="/admin/promotions"
                    />
                    <div className="mt-6 grid grid-cols-1 gap-6 sm:grid-cols-2">
                        <PromotionGroup
                            heading="Running"
                            rows={promotions.running}
                            emptyLabel="No promotion is running right now."
                        />
                        <PromotionGroup
                            heading="Upcoming"
                            rows={promotions.upcoming}
                            emptyLabel="Nothing scheduled yet."
                        />
                    </div>
                </section>
            </div>
        </>
    );
}
