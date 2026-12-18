import { useEffect, useMemo, useState } from 'react';
import type { UIEvent } from 'react';
import { CheckCircle2, Search } from 'lucide-react';
import DishImage from '@/components/public/dish-image';
import type { OrderDish, OrderModeValue } from '@/components/public/order/types';
import { swapAlternatives } from '@/components/public/order/types';
import { Input } from '@/components/ui/input';
import {
    Sheet,
    SheetContent,
    SheetDescription,
    SheetTitle,
} from '@/components/ui/sheet';
import { useSite } from '@/hooks/use-site';
import { siteStyleVars } from '@/lib/site-style';
import { cn } from '@/lib/utils';

/** How many dishes the list shows per page of scroll pagination. */
const PAGE_SIZE = 8;

type DishPickerProps = {
    open: boolean;
    onOpenChange: (open: boolean) => void;
    /** Dishes orderable for the active meal slot. */
    dishes: OrderDish[];
    mode: OrderModeValue;
    /** Calorie target for the slot (calorie mode), null in menu mode. */
    target: number | null;
    /** "Mon, Jan 5 · Lunch" for the sheet title. */
    title: string;
    selectedId: number | null;
    onSelect: (dishId: number) => void;
};

/**
 * The bottom-sheet dish picker used by the food-selection step (spec: dishes
 * are picked from a bottom sheet on mobile). Menu mode lists every dish for
 * the slot with search; calorie mode leads with dishes inside the ±25%
 * tolerance band around the slot's target.
 *
 * The sheet renders in a portal over ANY storefront palette (dark Onyx,
 * light Leaf/Sunny) and system dark mode, so every surface and text token
 * here is an explicit neutral pair — never site-text/site-cream, which pair
 * white-on-white on Onyx. Only the accent border/tint on the selected card
 * stays on-brand; it sits on a neutral surface so it reads everywhere.
 */
export default function DishPicker({
    open,
    onOpenChange,
    dishes,
    mode,
    target,
    title,
    selectedId,
    onSelect,
}: DishPickerProps) {
    const site = useSite();
    const [query, setQuery] = useState('');
    const [showAll, setShowAll] = useState(false);
    const [visibleCount, setVisibleCount] = useState(PAGE_SIZE);

    const inTolerance = useMemo(
        () =>
            target === null
                ? []
                : swapAlternatives(dishes, target, null),
        [dishes, target],
    );

    const visible = useMemo(() => {
        const needle = query.trim().toLowerCase();

        const searchable = needle === ''
            ? dishes
            : dishes.filter(
                  (dish) =>
                      dish.name.toLowerCase().includes(needle) ||
                      dish.description.toLowerCase().includes(needle),
              );

        if (mode === 'calorie' && target !== null && !showAll) {
            const allowed = new Set(inTolerance.map((dish) => dish.id));

            const tolerated = searchable.filter((dish) =>
                allowed.has(dish.id),
            );

            return tolerated.length > 0 ? tolerated : searchable.slice(0, 6);
        }

        return searchable;
    }, [dishes, query, mode, target, showAll, inTolerance]);

    // Pagination applies to the filtered list: a fresh filter, mode or
    // target restarts it from the first page.
    useEffect(() => {
        setVisibleCount(PAGE_SIZE);
    }, [dishes, query, mode, target, showAll, open]);

    const shown = visible.slice(0, visibleCount);
    const hasMore = visible.length > shown.length;

    /** Loads the next page when the list scrolls near its bottom. */
    const onListScroll = (event: UIEvent<HTMLUListElement>) => {
        const list = event.currentTarget;

        if (hasMore && list.scrollTop + list.clientHeight >= list.scrollHeight - 48) {
            setVisibleCount((count) => count + PAGE_SIZE);
        }
    };

    const pick = (dishId: number) => {
        onSelect(dishId);
        onOpenChange(false);
        setQuery('');
        setShowAll(false);
    };

    return (
        <Sheet open={open} onOpenChange={onOpenChange}>
            <SheetContent
                side="bottom"
                style={siteStyleVars(site)}
                className="flex max-h-[85dvh] flex-col gap-4 rounded-t-3xl border-slate-200 bg-white p-5 text-slate-900 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-100 [&>[data-slot=sheet-close]]:grid [&>[data-slot=sheet-close]]:size-11 [&>[data-slot=sheet-close]]:place-items-center [&>[data-slot=sheet-close]]:rounded-full"
            >
                <SheetTitle
                    className={cn(
                        'font-site-display text-lg font-bold',
                        'text-slate-900 dark:text-slate-100',
                    )}
                >
                    {title}
                </SheetTitle>
                <SheetDescription className="-mt-2 text-sm text-slate-500 dark:text-slate-400">
                    {mode === 'calorie' && target !== null
                        ? `Closest to ${Math.round(target)} kcal for this meal.`
                        : 'Tap a dish to fill this meal.'}
                </SheetDescription>

                <div className="relative">
                    <Search
                        className="pointer-events-none absolute top-1/2 left-3.5 size-4 -translate-y-1/2 text-slate-400 dark:text-slate-500"
                        aria-hidden="true"
                    />
                    <Input
                        type="search"
                        value={query}
                        onChange={(event) => setQuery(event.target.value)}
                        placeholder="Search dishes..."
                        aria-label="Search dishes"
                        className="h-11 rounded-full border-slate-300 bg-slate-50 pl-10 text-base text-slate-900 placeholder:text-slate-400 md:text-base dark:border-slate-600 dark:bg-slate-800 dark:text-slate-100 dark:placeholder:text-slate-500"
                    />
                </div>

                <ul
                    onScroll={onListScroll}
                    className="flex min-h-0 flex-1 flex-col gap-3 overflow-y-auto pb-1"
                >
                    {visible.length === 0 && (
                        <li className="rounded-2xl border border-dashed border-slate-300 bg-slate-50 p-6 text-center text-sm text-slate-500 dark:border-slate-600 dark:bg-slate-800/60 dark:text-slate-400">
                            No dishes match your search.
                        </li>
                    )}
                    {shown.map((dish) => {
                        const selected = dish.id === selectedId;

                        return (
                            <li key={dish.id}>
                                <button
                                    type="button"
                                    onClick={() => pick(dish.id)}
                                    aria-pressed={selected}
                                    className={cn(
                                        'flex w-full min-h-20 items-center gap-3 rounded-2xl border-2 p-3 text-left transition-colors',
                                        selected
                                            ? 'border-site-accent bg-site-accent/10'
                                            : 'border-slate-200 bg-white hover:border-site-accent/50 dark:border-slate-700 dark:bg-slate-800/60',
                                    )}
                                >
                                    <DishImage
                                        dish={dish}
                                        className="size-14 shrink-0"
                                    />
                                    <span className="min-w-0 flex-1">
                                        <span className="block truncate text-sm font-bold text-slate-900 dark:text-slate-100">
                                            {dish.name}
                                        </span>
                                        <span className="mt-1 block line-clamp-2 text-xs leading-snug text-slate-500 dark:text-slate-400">
                                            {dish.description}
                                        </span>
                                        <span className="mt-1.5 flex flex-wrap items-center gap-1.5">
                                            <span className="rounded-full bg-slate-100 px-2 py-0.5 text-[11px] font-semibold text-slate-700 dark:bg-slate-700/70 dark:text-slate-200">
                                                {dish.calories} kcal
                                            </span>
                                            <span className="rounded-full bg-slate-100 px-2 py-0.5 text-[11px] font-semibold text-slate-700 dark:bg-slate-700/70 dark:text-slate-200">
                                                {dish.protein}g protein
                                            </span>
                                        </span>
                                    </span>
                                    <span className="flex shrink-0 flex-col items-end gap-1">
                                        <span className="text-sm font-extrabold text-slate-900 dark:text-slate-100">
                                            {dish.price_label}
                                        </span>
                                        {selected && (
                                            <span className="flex items-center gap-1 text-[11px] font-bold text-emerald-700 dark:text-emerald-400">
                                                <CheckCircle2
                                                    className="size-3.5"
                                                    aria-hidden="true"
                                                />
                                                Selected
                                            </span>
                                        )}
                                    </span>
                                </button>
                            </li>
                        );
                    })}
                    {hasMore && (
                        <li
                            aria-hidden="true"
                            className="py-1 text-center text-xs text-slate-400 dark:text-slate-500"
                        >
                            Loading…
                        </li>
                    )}
                </ul>

                {mode === 'calorie' && target !== null && inTolerance.length > 0 && (
                    <button
                        type="button"
                        onClick={() => setShowAll((current) => !current)}
                        className="min-h-11 text-sm font-semibold text-slate-700 hover:underline dark:text-slate-300"
                    >
                        {showAll
                            ? 'Show only dishes near the target'
                            : `Show all dishes (${dishes.length})`}
                    </button>
                )}
            </SheetContent>
        </Sheet>
    );
}
