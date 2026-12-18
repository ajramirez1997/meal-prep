import { Head, Link, router } from '@inertiajs/react';
import { Search, ShieldBan, ShieldCheck, UserPlus, Users, X } from 'lucide-react';
import { useEffect, useState } from 'react';
import DragScrollContainer from '@/components/admin/drag-scroll-container';
import type {
    CustomerFilters,
    CustomerRow,
    CustomerStats,
} from '@/components/admin/customer-types';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { cn } from '@/lib/utils';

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
    customers: Paginated<CustomerRow>;
    stats: CustomerStats;
    filters: CustomerFilters;
};

const STATUS_FILTERS = [
    { value: '', label: 'All' },
    { value: 'active', label: 'Active' },
    { value: 'blocked', label: 'Blocked' },
] as const;

/** Merges overrides into the current filters and drops empty values. */
function queryParams(filters: CustomerFilters, overrides: Partial<CustomerFilters>): Record<string, string> {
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
function applyFilters(filters: CustomerFilters, overrides: Partial<CustomerFilters>): void {
    router.get('/admin/customers', queryParams(filters, overrides), {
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

const BLOCKED_BADGE =
    'inline-flex items-center rounded-full bg-amber-100 px-2.5 py-1 text-xs font-bold whitespace-nowrap text-amber-900 dark:bg-amber-500/10 dark:text-amber-400';

const ACTIVE_BADGE =
    'inline-flex items-center rounded-full bg-green-100 px-2.5 py-1 text-xs font-bold whitespace-nowrap text-green-900 dark:bg-green-500/10 dark:text-green-400';

const SELECT_CLASS =
    'min-h-11 rounded-xl border border-slate-300 bg-white px-3 text-sm text-slate-700 focus:border-indigo-500 focus:ring-2 focus:ring-indigo-600 focus:outline-none dark:border-slate-700 dark:bg-slate-900 dark:text-slate-300';

const SECONDARY_BUTTON =
    'inline-flex min-h-11 items-center justify-center gap-1.5 rounded-xl border border-slate-300 bg-white px-3 text-sm font-medium text-slate-700 transition-colors hover:bg-slate-100 focus-visible:ring-2 focus-visible:ring-indigo-600 focus-visible:outline-none dark:border-slate-700 dark:bg-slate-900 dark:text-slate-300 dark:hover:bg-slate-800';

/**
 * The admin Customer List: every registered customer with search, an
 * all/active/blocked filter, stats chips and per-row edit + block
 * actions. Blocking is a two-step confirm and never touches the
 * customer's order history.
 */
export default function AdminCustomers({ customers, stats, filters }: Props) {
    const [pendingBlock, setPendingBlock] = useState<CustomerRow | null>(null);
    const [search, setSearch] = useState(filters.q);

    // Keep the search box in sync when the query string changes through
    // other controls or a back/forward navigation.
    useEffect(() => {
        setSearch(filters.q);
    }, [filters.q]);

    const submitSearch = (event: React.FormEvent<HTMLFormElement>) => {
        event.preventDefault();

        applyFilters(filters, { q: search.trim() });
    };

    const clearSearch = () => {
        setSearch('');

        applyFilters(filters, { q: '' });
    };

    const toggleBlock = (customer: CustomerRow) => {
        router.post(`/admin/customers/${customer.id}/toggle-block`, {}, { preserveScroll: true });
    };

    return (
        <>
            <Head title="Customers">
                <meta name="robots" content="noindex, nofollow" />
            </Head>

            <div className="flex flex-1 flex-col gap-6 bg-slate-50 px-4 py-6 dark:bg-slate-950 md:px-6 lg:px-8">
                <div className="flex flex-wrap items-end justify-between gap-3">
                    <div>
                        <h1 className="text-2xl font-semibold tracking-tight text-slate-900 dark:text-slate-100">
                            Customers
                        </h1>
                        <p className="mt-1 text-sm text-slate-600 dark:text-slate-400">
                            Every registered customer — block an account or
                            add one for a walk-in.
                        </p>
                    </div>

                    <div className="flex flex-wrap items-center gap-2">
                        <Button
                            asChild
                            className="min-h-11 rounded-full bg-slate-900 text-white hover:bg-slate-700 dark:bg-slate-800 dark:hover:bg-slate-700"
                        >
                            <Link href="/admin/customers/create">
                                <UserPlus className="size-4" aria-hidden="true" />
                                Add customer
                            </Link>
                        </Button>
                        <Link href="/admin/orders/create" className={SECONDARY_BUTTON}>
                            <Users className="size-4" aria-hidden="true" />
                            New order
                        </Link>
                    </div>
                </div>

                <section aria-label="Customer numbers">
                    <div className="grid grid-cols-1 gap-4 sm:grid-cols-3">
                        {[
                            { label: 'Total customers', value: stats.total },
                            { label: 'Blocked', value: stats.blocked },
                            { label: 'With orders', value: stats.with_orders },
                        ].map((chip) => (
                            <div
                                key={chip.label}
                                className="rounded-2xl border border-slate-200 bg-white px-5 py-4 shadow-sm dark:border-slate-800 dark:bg-slate-900"
                            >
                                <p className="text-3xl font-semibold tracking-tight text-slate-900 tabular-nums dark:text-slate-100">
                                    {chip.value}
                                </p>
                                <p className="mt-1 text-sm text-slate-600 dark:text-slate-400">
                                    {chip.label}
                                </p>
                            </div>
                        ))}
                    </div>
                </section>

                <section
                    aria-label="Filters"
                    className="rounded-2xl border border-slate-200 bg-white p-4 shadow-sm md:p-5 dark:border-slate-800 dark:bg-slate-900"
                >
                    <div className="flex flex-wrap items-center gap-2">
                        <form onSubmit={submitSearch} className="flex min-w-0 flex-1 items-center gap-2">
                            <label htmlFor="customer-search" className="sr-only">
                                Search customers
                            </label>
                            <div className="relative min-w-0 flex-1 sm:max-w-xs">
                                <Search
                                    className="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-slate-400 dark:text-slate-500"
                                    aria-hidden="true"
                                />
                                <input
                                    id="customer-search"
                                    type="search"
                                    value={search}
                                    onChange={(event) => setSearch(event.target.value)}
                                    placeholder="Name, email or phone…"
                                    className="min-h-11 w-full rounded-xl border border-slate-300 bg-white pr-3 pl-9 text-sm text-slate-900 placeholder:text-slate-400 focus:border-indigo-500 focus:ring-2 focus:ring-indigo-600 focus:outline-none dark:border-slate-700 dark:bg-slate-900 dark:text-slate-100 dark:placeholder:text-slate-500"
                                />
                            </div>
                            <button type="submit" className={SECONDARY_BUTTON}>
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

                        <div className="flex flex-wrap items-center gap-2" role="group" aria-label="Status">
                            {STATUS_FILTERS.map((option) => {
                                const active = (filters.status ?? '') === option.value;

                                return (
                                    <button
                                        key={option.value}
                                        type="button"
                                        onClick={() =>
                                            applyFilters(filters, {
                                                status: option.value === '' ? null : option.value,
                                            })
                                        }
                                        aria-pressed={active}
                                        className={cn(
                                            'inline-flex min-h-11 items-center rounded-xl px-4 text-sm font-medium transition-colors focus-visible:ring-2 focus-visible:ring-indigo-600 focus-visible:outline-none',
                                            active
                                                ? 'bg-slate-900 text-white dark:bg-slate-800'
                                                : 'text-slate-600 hover:bg-slate-100 dark:text-slate-400 dark:hover:bg-slate-800',
                                        )}
                                    >
                                        {option.label}
                                    </button>
                                );
                            })}
                        </div>
                    </div>
                </section>

                {customers.data.length === 0 ? (
                    <div className="rounded-2xl border border-slate-200 bg-white p-10 text-center shadow-sm dark:border-slate-800 dark:bg-slate-900">
                        <Users
                            className="mx-auto size-8 text-slate-300 dark:text-slate-600"
                            aria-hidden="true"
                        />
                        <h2 className="mt-3 text-base font-semibold text-slate-800 dark:text-slate-200">
                            No customers found
                        </h2>
                        <p className="mt-1 text-sm text-slate-500 dark:text-slate-400">
                            Try clearing the filters, or add a new customer.
                        </p>
                    </div>
                ) : (
                    <>
                        {/* Desktop table */}
                        <section
                            aria-label="Customers"
                            className="hidden rounded-2xl border border-slate-200 bg-white shadow-sm lg:block dark:border-slate-800 dark:bg-slate-900"
                        >
                            <DragScrollContainer>
                                <table className="w-full min-w-[52rem] text-left text-sm">
                                    <thead>
                                        <tr className="border-b border-slate-200 text-xs text-slate-500 uppercase dark:border-slate-800 dark:text-slate-400">
                                            <th scope="col" className="px-4 py-3 font-medium">Customer</th>
                                            <th scope="col" className="px-3 py-3 font-medium">Phone</th>
                                            <th scope="col" className="px-3 py-3 font-medium">Address</th>
                                            <th scope="col" className="px-3 py-3 font-medium">Status</th>
                                            <th scope="col" className="px-3 py-3 font-medium">Orders</th>
                                            <th scope="col" className="px-3 py-3 font-medium">Joined</th>
                                            <th scope="col" className="px-4 py-3 font-medium">Actions</th>
                                        </tr>
                                    </thead>
                                    <tbody className="divide-y divide-slate-100 dark:divide-slate-800">
                                        {customers.data.map((customer) => (
                                            <tr
                                                key={customer.id}
                                                className="align-top transition-colors hover:bg-slate-50 dark:hover:bg-slate-800/50"
                                            >
                                                <td className="px-4 py-3">
                                                    <p className="font-medium text-slate-900 dark:text-slate-100">
                                                        {customer.name}
                                                    </p>
                                                    <p className="truncate text-xs text-slate-500 dark:text-slate-400" title={customer.email}>
                                                        {customer.email}
                                                    </p>
                                                </td>
                                                <td className="px-3 py-3 whitespace-nowrap text-slate-700 tabular-nums dark:text-slate-300">
                                                    {customer.phone || '—'}
                                                </td>
                                                <td className="max-w-56 truncate px-3 py-3 text-slate-700 dark:text-slate-300" title={customer.address || undefined}>
                                                    {customer.address || '—'}
                                                </td>
                                                <td className="px-3 py-3">
                                                    <span className={customer.blocked ? BLOCKED_BADGE : ACTIVE_BADGE}>
                                                        {customer.blocked ? 'Blocked' : 'Active'}
                                                    </span>
                                                    {customer.blocked && customer.blocked_at_label ? (
                                                        <p className="mt-1 text-xs text-slate-500 dark:text-slate-400">
                                                            since {customer.blocked_at_label}
                                                        </p>
                                                    ) : null}
                                                </td>
                                                <td className="px-3 py-3 text-slate-700 tabular-nums dark:text-slate-300">
                                                    {customer.orders_count}
                                                </td>
                                                <td className="px-3 py-3 whitespace-nowrap text-slate-700 dark:text-slate-300">
                                                    {customer.created_at_label}
                                                </td>
                                                <td className="px-4 py-3">
                                                    <div className="flex flex-wrap items-center gap-2">
                                                        <Button
                                                            variant="outline"
                                                            size="sm"
                                                            asChild
                                                            className="min-h-11 rounded-full md:min-h-9 dark:border-slate-700 dark:bg-slate-900 dark:hover:bg-slate-800"
                                                        >
                                                            <Link href={`/admin/customers/${customer.id}/edit`}>
                                                                Edit
                                                            </Link>
                                                        </Button>
                                                        <Button
                                                            variant="outline"
                                                            size="sm"
                                                            onClick={() => setPendingBlock(customer)}
                                                            className={cn(
                                                                'min-h-11 rounded-full md:min-h-9 dark:border-slate-700 dark:bg-slate-900 dark:hover:bg-slate-800',
                                                                customer.blocked &&
                                                                    'text-green-700 hover:text-green-800 dark:text-green-400 dark:hover:text-green-300',
                                                                !customer.blocked &&
                                                                    'text-red-600 hover:text-red-700 dark:text-red-400 dark:hover:text-red-300',
                                                            )}
                                                        >
                                                            {customer.blocked ? (
                                                                <ShieldCheck className="size-3.5" aria-hidden="true" />
                                                            ) : (
                                                                <ShieldBan className="size-3.5" aria-hidden="true" />
                                                            )}
                                                            {customer.blocked ? 'Unblock' : 'Block'}
                                                        </Button>
                                                    </div>
                                                </td>
                                            </tr>
                                        ))}
                                    </tbody>
                                </table>
                            </DragScrollContainer>
                        </section>

                        {/* Mobile cards */}
                        <ul className="flex flex-col gap-3 lg:hidden">
                            {customers.data.map((customer) => (
                                <li
                                    key={customer.id}
                                    className="rounded-2xl border border-slate-200 bg-white p-4 shadow-sm dark:border-slate-800 dark:bg-slate-900"
                                >
                                    <div className="flex items-start justify-between gap-3">
                                        <div className="min-w-0">
                                            <p className="font-medium text-slate-900 dark:text-slate-100">
                                                {customer.name}
                                            </p>
                                            <p className="truncate text-xs text-slate-500 dark:text-slate-400">
                                                {customer.email}
                                            </p>
                                        </div>
                                        <span className={cn('shrink-0', customer.blocked ? BLOCKED_BADGE : ACTIVE_BADGE)}>
                                            {customer.blocked ? 'Blocked' : 'Active'}
                                        </span>
                                    </div>

                                    <dl className="mt-3 grid grid-cols-2 gap-x-4 gap-y-2 text-sm">
                                        <div>
                                            <dt className="text-xs text-slate-500 dark:text-slate-400">Phone</dt>
                                            <dd className="text-slate-700 tabular-nums dark:text-slate-300">
                                                {customer.phone || '—'}
                                            </dd>
                                        </div>
                                        <div>
                                            <dt className="text-xs text-slate-500 dark:text-slate-400">Orders</dt>
                                            <dd className="text-slate-700 tabular-nums dark:text-slate-300">
                                                {customer.orders_count}
                                            </dd>
                                        </div>
                                        <div className="col-span-2">
                                            <dt className="text-xs text-slate-500 dark:text-slate-400">Address</dt>
                                            <dd className="text-slate-700 dark:text-slate-300">
                                                {customer.address || '—'}
                                            </dd>
                                        </div>
                                        <div>
                                            <dt className="text-xs text-slate-500 dark:text-slate-400">Joined</dt>
                                            <dd className="text-slate-700 dark:text-slate-300">
                                                {customer.created_at_label}
                                            </dd>
                                        </div>
                                        {customer.blocked && customer.blocked_at_label ? (
                                            <div>
                                                <dt className="text-xs text-slate-500 dark:text-slate-400">Blocked</dt>
                                                <dd className="text-slate-700 dark:text-slate-300">
                                                    {customer.blocked_at_label}
                                                </dd>
                                            </div>
                                        ) : null}
                                    </dl>

                                    <div className="mt-4 flex flex-wrap items-center gap-2">
                                        <Button
                                            variant="outline"
                                            size="sm"
                                            asChild
                                            className="min-h-11 flex-1 rounded-full dark:border-slate-700 dark:bg-slate-900 dark:hover:bg-slate-800"
                                        >
                                            <Link href={`/admin/customers/${customer.id}/edit`}>Edit</Link>
                                        </Button>
                                        <Button
                                            variant="outline"
                                            size="sm"
                                            onClick={() => setPendingBlock(customer)}
                                            className={cn(
                                                'min-h-11 flex-1 rounded-full dark:border-slate-700 dark:bg-slate-900 dark:hover:bg-slate-800',
                                                customer.blocked
                                                    ? 'text-green-700 dark:text-green-400'
                                                    : 'text-red-600 dark:text-red-400',
                                            )}
                                        >
                                            {customer.blocked ? 'Unblock' : 'Block'}
                                        </Button>
                                    </div>
                                </li>
                            ))}
                        </ul>

                        {customers.last_page > 1 ? (
                            <nav
                                aria-label="Customer pages"
                                className="flex flex-wrap items-center justify-center gap-2"
                            >
                                {customers.links.map((link, index) => (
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
                    </>
                )}
            </div>

            {/* Two-step confirm: blocking and unblocking both pass here. */}
            <Dialog
                open={pendingBlock !== null}
                onOpenChange={(open) => {
                    if (!open) {
                        setPendingBlock(null);
                    }
                }}
            >
                <DialogContent className="border-slate-200 bg-white sm:max-w-md dark:border-slate-800 dark:bg-slate-900">
                    <DialogHeader>
                        <DialogTitle>
                            {pendingBlock?.blocked
                                ? `Unblock ${pendingBlock?.name}?`
                                : `Block ${pendingBlock?.name}?`}
                        </DialogTitle>
                        <DialogDescription className="text-left">
                            {pendingBlock?.blocked
                                ? 'They will be able to sign in and place orders again.'
                                : 'They will no longer be able to sign in. Their existing orders and history stay untouched.'}
                        </DialogDescription>
                    </DialogHeader>
                    <DialogFooter>
                        <Button
                            type="button"
                            variant="outline"
                            onClick={() => setPendingBlock(null)}
                            className="min-h-11 rounded-full dark:border-slate-700 dark:bg-slate-900 dark:hover:bg-slate-800"
                        >
                            Cancel
                        </Button>
                        <Button
                            type="button"
                            onClick={() => {
                                if (pendingBlock === null) {
                                    return;
                                }

                                toggleBlock(pendingBlock);
                                setPendingBlock(null);
                            }}
                            className={cn(
                                'min-h-11 rounded-full',
                                pendingBlock?.blocked
                                    ? 'bg-green-700 text-white hover:bg-green-600'
                                    : 'bg-red-700 text-white hover:bg-red-600',
                            )}
                        >
                            {pendingBlock?.blocked ? 'Unblock customer' : 'Block customer'}
                        </Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>
        </>
    );
}
