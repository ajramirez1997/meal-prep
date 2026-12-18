import { Head, Link, router } from '@inertiajs/react';
import {
    Archive,
    CheckCircle2,
    ChevronLeft,
    ChevronRight,
    MinusCircle,
    Pencil,
    Plus,
    Search,
    TriangleAlert,
    UtensilsCrossed,
} from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import type {
    AdminCategory,
    AdminDish,
    AdminMenuFilters,
    AdminMenuStats,
    PaginatedDishes,
} from '@/components/admin/types';
import DragScrollContainer from '@/components/admin/drag-scroll-container';
import { cn } from '@/lib/utils';

type Props = {
    dishes: PaginatedDishes;
    categories: AdminCategory[];
    filters: AdminMenuFilters;
    stats: AdminMenuStats;
    /** Redirect flag the controller sets; drives the success banner. */
    status: 'created' | 'updated' | 'archived' | 'deleted' | null;
};

const STATUS_OPTIONS = [
    { value: 'all', label: 'All statuses' },
    { value: 'active', label: 'Active' },
    { value: 'inactive', label: 'Inactive' },
    { value: 'archived', label: 'Archived' },
] as const;

const STATUS_MESSAGES: Record<NonNullable<Props['status']>, string> = {
    created: 'Dish added to the menu.',
    updated: 'Changes saved.',
    archived: 'Dish archived — it has order history, so it was not permanently deleted.',
    deleted: 'Dish deleted.',
};

/** Debounce for the search input (ms). */
const SEARCH_DEBOUNCE_MS = 300;

/** Builds the query params for a filter visit; empty values are omitted. */
function toParams(filters: AdminMenuFilters): Record<string, string> {
    const params: Record<string, string> = {};

    if (filters.q != null && filters.q.trim() !== '') {
        params.q = filters.q.trim();
    }
    if (filters.category !== null) {
        params.category = String(filters.category);
    }
    if (filters.status !== 'all') {
        params.status = filters.status;
    }

    return params;
}

/** One uniform round thumbnail (photo or neutral placeholder). */
function DishThumb({ dish }: { dish: AdminDish }) {
    return (
        <span className="flex size-12 shrink-0 items-center justify-center overflow-hidden rounded-full border border-slate-200 bg-slate-100 dark:border-slate-700 dark:bg-slate-800">
            {dish.image_url !== null ? (
                <img
                    src={dish.image_url}
                    alt=""
                    loading="lazy"
                    className="size-full object-cover"
                />
            ) : (
                <UtensilsCrossed
                    className="size-5 text-slate-300 dark:text-slate-600"
                    aria-hidden="true"
                />
            )}
        </span>
    );
}

/** Status/featured badges for one dish. */
function DishBadges({ dish }: { dish: AdminDish }) {
    return (
        <span className="flex flex-wrap items-center gap-1.5">
            {dish.featured && (
                <Badge className="border-transparent bg-amber-100 text-amber-800 dark:bg-amber-500/10 dark:text-amber-400">
                    Featured
                </Badge>
            )}
            {dish.archived_at !== null ? (
                <Badge className="border-transparent bg-red-100 text-red-700 dark:bg-red-500/10 dark:text-red-400">
                    Archived
                </Badge>
            ) : dish.active ? (
                <Badge className="border-transparent bg-emerald-100 text-emerald-700 dark:bg-emerald-500/10 dark:text-emerald-400">
                    Active
                </Badge>
            ) : (
                <Badge className="border-transparent bg-slate-200 text-slate-600 dark:bg-slate-800 dark:text-slate-400">
                    Inactive
                </Badge>
            )}
            {dish.has_upcoming_deliveries && (
                <Badge
                    variant="outline"
                    className="border-amber-300 bg-amber-50 text-amber-800 dark:border-amber-500/40 dark:bg-amber-500/10 dark:text-amber-400"
                    title="This dish is in upcoming deliveries"
                >
                    <TriangleAlert className="size-3" aria-hidden="true" />
                    Upcoming
                </Badge>
            )}
        </span>
    );
}

function EditButton({ dish }: { dish: AdminDish }) {
    return (
        <Button
            variant="outline"
            size="sm"
            asChild
            className="min-h-11 rounded-full md:min-h-9 dark:border-slate-700 dark:bg-slate-900 dark:hover:bg-slate-800"
        >
            <Link href={`/admin/menu/${dish.id}/edit`}>
                <Pencil className="size-3.5" aria-hidden="true" />
                Edit
            </Link>
        </Button>
    );
}

/** One clickable stat chip; the chip's stat becomes the status filter. */
function StatChip({
    label,
    value,
    status,
    currentStatus,
    onSelect,
    icon,
}: {
    label: string;
    value: number;
    status: string;
    currentStatus: string;
    onSelect: () => void;
    icon: React.ReactNode;
}) {
    const selected = currentStatus === status;

    return (
        <button
            type="button"
            onClick={onSelect}
            aria-pressed={selected}
            className={cn(
                'flex min-h-11 cursor-pointer items-center gap-3 rounded-2xl border px-4 py-2.5 text-left transition-colors',
                selected
                    ? 'border-slate-900 bg-slate-900 text-white dark:border-slate-700 dark:bg-slate-800'
                    : 'border-slate-200 bg-white hover:border-slate-400 dark:border-slate-800 dark:bg-slate-900 dark:hover:border-slate-600',
            )}
        >
            <span
                className={cn(
                    'flex size-8 shrink-0 items-center justify-center rounded-full',
                    selected
                        ? 'bg-white/15 [&_svg]:text-white'
                        : 'bg-slate-100 dark:bg-slate-800',
                )}
                aria-hidden="true"
            >
                {icon}
            </span>
            <span className="min-w-0">
                <span
                    className={cn(
                        'block text-lg leading-tight font-bold tabular-nums',
                        !selected && 'text-slate-900 dark:text-slate-100',
                    )}
                >
                    {value}
                </span>
                <span
                    className={cn(
                        'block text-xs font-medium',
                        selected
                            ? 'text-slate-200'
                            : 'text-slate-500 dark:text-slate-400',
                    )}
                >
                    {label}
                </span>
            </span>
        </button>
    );
}

/**
 * The admin Menu List: every dish (active, inactive and archived) with
 * search, status and category filters, stat chips, a table on desktop,
 * cards on mobile, and pagination. Dishes in upcoming deliveries carry a
 * warning badge; deleting an ordered dish archives it instead.
 */
export default function AdminMenu({
    dishes,
    categories,
    filters,
    stats,
    status,
}: Props) {
    const [q, setQ] = useState(filters.q ?? '');
    const debounceRef = useRef<number | null>(null);

    // Search is debounced; every other filter applies immediately.
    useEffect(() => {
        setQ(filters.q ?? '');
    }, [filters.q]);

    useEffect(() => {
        return () => {
            if (debounceRef.current !== null) {
                window.clearTimeout(debounceRef.current);
            }
        };
    }, []);

    /** Applies a partial filter change, keeping the other active filters. */
    const applyFilters = (partial: Partial<AdminMenuFilters>) => {
        router.get(
            '/admin/menu',
            toParams({ ...filters, ...partial }),
            { preserveScroll: true },
        );
    };

    const handleSearch = (value: string) => {
        setQ(value);

        if (debounceRef.current !== null) {
            window.clearTimeout(debounceRef.current);
        }

        debounceRef.current = window.setTimeout(() => {
            debounceRef.current = null;
            applyFilters({ q: value });
        }, SEARCH_DEBOUNCE_MS);
    };

    const goToPage = (page: number) => {
        router.get(
            '/admin/menu',
            { ...toParams(filters), page: String(page) },
            { preserveScroll: true },
        );
    };

    return (
        <>
            <Head title="Menu List">
                <meta name="robots" content="noindex, nofollow" />
            </Head>

            <div className="grid gap-6 bg-slate-50 px-4 py-6 dark:bg-slate-950 md:px-6 lg:px-8">
                <div className="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                    <div>
                        <h1 className="text-2xl font-bold tracking-tight text-slate-900 dark:text-slate-100">
                            Menu List
                        </h1>
                        <p className="mt-1 text-sm text-slate-600 dark:text-slate-400">
                            Every dish across the menu — active, inactive and
                            archived.
                        </p>
                    </div>
                    <Button
                        asChild
                        className="min-h-11 rounded-full bg-slate-900 text-white hover:bg-slate-700 dark:bg-slate-800 dark:hover:bg-slate-700"
                    >
                        <Link href="/admin/menu/create">
                            <Plus className="size-4" aria-hidden="true" />
                            Add dish
                        </Link>
                    </Button>
                </div>

                {status !== null && (
                    <div
                        role="status"
                        className="rounded-2xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm font-medium text-emerald-800 dark:border-emerald-500/30 dark:bg-emerald-500/10 dark:text-emerald-300"
                    >
                        {STATUS_MESSAGES[status]}
                    </div>
                )}

                {/* Stat chips double as status filters. */}
                <div className="grid grid-cols-2 gap-3 lg:grid-cols-4">
                    <StatChip
                        label="Total dishes"
                        value={stats.total}
                        status="all"
                        currentStatus={filters.status}
                        onSelect={() => applyFilters({ status: 'all' })}
                        icon={
                            <UtensilsCrossed
                                className="size-4 text-slate-500"
                                aria-hidden="true"
                            />
                        }
                    />
                    <StatChip
                        label="Active"
                        value={stats.active}
                        status="active"
                        currentStatus={filters.status}
                        onSelect={() => applyFilters({ status: 'active' })}
                        icon={
                            <CheckCircle2
                                className="size-4 text-emerald-600"
                                aria-hidden="true"
                            />
                        }
                    />
                    <StatChip
                        label="Inactive"
                        value={stats.inactive}
                        status="inactive"
                        currentStatus={filters.status}
                        onSelect={() => applyFilters({ status: 'inactive' })}
                        icon={
                            <MinusCircle
                                className="size-4 text-slate-400"
                                aria-hidden="true"
                            />
                        }
                    />
                    <StatChip
                        label="Archived"
                        value={stats.archived}
                        status="archived"
                        currentStatus={filters.status}
                        onSelect={() => applyFilters({ status: 'archived' })}
                        icon={
                            <Archive
                                className="size-4 text-red-500"
                                aria-hidden="true"
                            />
                        }
                    />
                </div>

                {/* Toolbar: search + status + category. */}
                <div className="flex flex-col gap-3 md:flex-row md:items-center">
                    <div className="relative w-full md:flex-1">
                        <Search
                            className="pointer-events-none absolute top-1/2 left-3.5 size-4 -translate-y-1/2 text-slate-400 dark:text-slate-500"
                            aria-hidden="true"
                        />
                        <Input
                            type="search"
                            value={q}
                            onChange={(event) => handleSearch(event.target.value)}
                            placeholder="Search dishes by name..."
                            aria-label="Search dishes by name"
                            className="h-11 bg-white pr-4 pl-10 text-slate-900 dark:bg-slate-900 dark:text-slate-100"
                        />
                    </div>

                    <div className="flex gap-3">
                        <Select
                            value={filters.status}
                            onValueChange={(value) =>
                                applyFilters({ status: value })
                            }
                        >
                            <SelectTrigger
                                aria-label="Filter by status"
                                className="h-11 flex-1 rounded-xl bg-white text-slate-900 dark:bg-slate-900 dark:text-slate-100 md:w-44 md:flex-none"
                            >
                                <SelectValue />
                            </SelectTrigger>
                            <SelectContent className="border-slate-200 bg-white dark:border-slate-800 dark:bg-slate-900">
                                {STATUS_OPTIONS.map((option) => (
                                    <SelectItem key={option.value} value={option.value}>
                                        {option.label}
                                    </SelectItem>
                                ))}
                            </SelectContent>
                        </Select>

                        <Select
                            value={
                                filters.category === null
                                    ? 'all'
                                    : String(filters.category)
                            }
                            onValueChange={(value) =>
                                applyFilters({
                                    category: value === 'all' ? null : Number(value),
                                })
                            }
                        >
                            <SelectTrigger
                                aria-label="Filter by category"
                                className="h-11 flex-1 rounded-xl bg-white text-slate-900 dark:bg-slate-900 dark:text-slate-100 md:w-44 md:flex-none"
                            >
                                <SelectValue placeholder="All categories" />
                            </SelectTrigger>
                            <SelectContent className="border-slate-200 bg-white dark:border-slate-800 dark:bg-slate-900">
                                <SelectItem value="all">
                                    All categories
                                </SelectItem>
                                {categories.map((category) => (
                                    <SelectItem
                                        key={category.id}
                                        value={String(category.id)}
                                    >
                                        {category.name}
                                    </SelectItem>
                                ))}
                            </SelectContent>
                        </Select>
                    </div>
                </div>

                {dishes.data.length === 0 ? (
                    <div className="rounded-2xl border border-dashed border-slate-300 bg-white p-10 text-center dark:border-slate-700 dark:bg-slate-900">
                        <UtensilsCrossed
                            className="mx-auto size-8 text-slate-300 dark:text-slate-600"
                            aria-hidden="true"
                        />
                        <p className="mt-3 font-semibold text-slate-900 dark:text-slate-100">
                            No dishes found
                        </p>
                        <p className="mt-1 text-sm text-slate-500 dark:text-slate-400">
                            {filters.q !== null ||
                            filters.category !== null ||
                            filters.status !== 'all'
                                ? 'Try removing a filter or two.'
                                : 'Add your first dish to get started.'}
                        </p>
                    </div>
                ) : (
                    <>
                        {/* Desktop table */}
                        <div className="hidden overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm md:block dark:border-slate-800 dark:bg-slate-900">
                            <DragScrollContainer className="px-0.5 py-1">
                            <table className="w-full min-w-[52rem] text-sm">
                                <thead>
                                    <tr className="border-b border-slate-200 bg-slate-50 text-left text-xs font-bold tracking-wide text-slate-500 uppercase dark:border-slate-800 dark:bg-slate-800/50 dark:text-slate-400">
                                        <th scope="col" className="px-4 py-3 font-bold">
                                            Dish
                                        </th>
                                        <th scope="col" className="px-4 py-3 font-bold">
                                            Category
                                        </th>
                                        <th scope="col" className="px-4 py-3 font-bold">
                                            Price
                                        </th>
                                        <th scope="col" className="px-4 py-3 font-bold">
                                            Nutrition
                                        </th>
                                        <th scope="col" className="px-4 py-3 font-bold">
                                            Status
                                        </th>
                                        <th scope="col" className="px-4 py-3 text-right font-bold">
                                            <span className="sr-only">
                                                Actions
                                            </span>
                                        </th>
                                    </tr>
                                </thead>
                                <tbody>
                                    {dishes.data.map((dish) => (
                                        <tr
                                            key={dish.id}
                                            className="border-b border-slate-100 transition-colors last:border-0 hover:bg-slate-50 dark:border-slate-800 dark:hover:bg-slate-800/50"
                                        >
                                            <td className="px-4 py-3">
                                                <span className="flex items-center gap-3">
                                                    <DishThumb dish={dish} />
                                                    <span className="min-w-0">
                                                        <span className="block max-w-56 truncate font-semibold text-slate-900 dark:text-slate-100" title={dish.name}>
                                                            {dish.name}
                                                        </span>
                                                        <span className="block max-w-56 truncate text-xs text-slate-500 dark:text-slate-400" title={dish.slug}>
                                                            {dish.slug}
                                                        </span>
                                                    </span>
                                                </span>
                                            </td>
                                            <td className="px-4 py-3 text-slate-600 dark:text-slate-400">
                                                {dish.category ?? '—'}
                                            </td>
                                            <td className="px-4 py-3 font-semibold tabular-nums text-slate-900 dark:text-slate-100">
                                                ₱{dish.price.toFixed(2)}
                                            </td>
                                            <td className="px-4 py-3 text-slate-600 tabular-nums dark:text-slate-400">
                                                {dish.calories} kcal ·{' '}
                                                {dish.protein}g protein
                                            </td>
                                            <td className="px-4 py-3">
                                                <DishBadges dish={dish} />
                                            </td>
                                            <td className="px-4 py-3 text-right">
                                                <EditButton dish={dish} />
                                            </td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </DragScrollContainer>
                        </div>

                        {/* Mobile cards */}
                        <ul className="flex flex-col gap-3 md:hidden">
                            {dishes.data.map((dish) => (
                                <li
                                    key={dish.id}
                                    className="rounded-2xl border border-slate-200 bg-white p-4 shadow-sm dark:border-slate-800 dark:bg-slate-900"
                                >
                                    <div className="flex items-start gap-3">
                                        <DishThumb dish={dish} />
                                        <div className="min-w-0 flex-1">
                                            <p className="truncate font-semibold text-slate-900 dark:text-slate-100">
                                                {dish.name}
                                            </p>
                                            <p className="mt-0.5 text-xs text-slate-500 dark:text-slate-400">
                                                {dish.category ?? 'No category'}{' '}
                                                · ₱{dish.price.toFixed(2)}
                                            </p>
                                            <p className="mt-0.5 text-xs text-slate-500 tabular-nums dark:text-slate-400">
                                                {dish.calories} kcal ·{' '}
                                                {dish.protein}g protein
                                            </p>
                                        </div>
                                        <EditButton dish={dish} />
                                    </div>
                                    <div className="mt-3">
                                        <DishBadges dish={dish} />
                                    </div>
                                </li>
                            ))}
                        </ul>

                        {/* Pagination */}
                        {dishes.last_page > 1 && (
                            <nav
                                aria-label="Dish list pages"
                                className="flex items-center justify-between gap-3"
                            >
                                <Button
                                    variant="outline"
                                    size="sm"
                                    disabled={dishes.current_page <= 1}
                                    onClick={() =>
                                        goToPage(dishes.current_page - 1)
                                    }
                                    className="min-h-11 rounded-full md:min-h-9 dark:border-slate-700 dark:bg-slate-900 dark:hover:bg-slate-800"
                                >
                                    <ChevronLeft
                                        className="size-4"
                                        aria-hidden="true"
                                    />
                                    Previous
                                </Button>
                                <p className="text-sm text-slate-500 tabular-nums dark:text-slate-400">
                                    Page {dishes.current_page} of{' '}
                                    {dishes.last_page} · {dishes.total}{' '}
                                    {dishes.total === 1 ? 'dish' : 'dishes'}
                                </p>
                                <Button
                                    variant="outline"
                                    size="sm"
                                    disabled={
                                        dishes.current_page >= dishes.last_page
                                    }
                                    onClick={() =>
                                        goToPage(dishes.current_page + 1)
                                    }
                                    className="min-h-11 rounded-full md:min-h-9 dark:border-slate-700 dark:bg-slate-900 dark:hover:bg-slate-800"
                                >
                                    Next
                                    <ChevronRight
                                        className="size-4"
                                        aria-hidden="true"
                                    />
                                </Button>
                            </nav>
                        )}
                    </>
                )}
            </div>
        </>
    );
}
