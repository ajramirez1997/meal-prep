import { CheckCircle2, Search } from 'lucide-react';
import { useEffect, useMemo, useState } from 'react';
import type { OrderDish } from '@/components/public/order/types';
import { Input } from '@/components/ui/input';
import {
    Sheet,
    SheetContent,
    SheetDescription,
    SheetTitle,
} from '@/components/ui/sheet';
import { cn } from '@/lib/utils';

type DishPickerSheetProps = {
    open: boolean;
    onOpenChange: (open: boolean) => void;
    /** Dishes orderable for the active meal slot. */
    dishes: OrderDish[];
    /** "Mon, Jan 5 · Lunch" for the sheet title. */
    title: string;
    selectedId: number | null;
    onSelect: (dishId: number) => void;
};

/**
 * The admin dish picker: a bottom sheet with search, reusing the
 * storefront's OrderDish contract but with the admin panel's slate
 * surface (never the storefront palettes).
 */
export default function DishPickerSheet({
    open,
    onOpenChange,
    dishes,
    title,
    selectedId,
    onSelect,
}: DishPickerSheetProps) {
    const [query, setQuery] = useState('');

    // Reset the search each time the sheet opens.
    useEffect(() => {
        if (open) {
            setQuery('');
        }
    }, [open]);

    const visible = useMemo(() => {
        const needle = query.trim().toLowerCase();

        if (needle === '') {
            return dishes;
        }

        return dishes.filter(
            (dish) =>
                dish.name.toLowerCase().includes(needle) ||
                dish.description.toLowerCase().includes(needle),
        );
    }, [dishes, query]);

    const pick = (dishId: number) => {
        onSelect(dishId);
        onOpenChange(false);
    };

    return (
        <Sheet open={open} onOpenChange={onOpenChange}>
            <SheetContent
                side="bottom"
                className="flex max-h-[85dvh] flex-col gap-4 rounded-t-3xl border-slate-200 bg-white p-5 text-slate-900 dark:border-slate-800 dark:bg-slate-900 dark:text-slate-100"
            >
                <SheetTitle className="text-lg font-bold text-slate-900 dark:text-slate-100">
                    {title}
                </SheetTitle>
                <SheetDescription className="-mt-2 text-sm text-slate-500 dark:text-slate-400">
                    Tap a dish to fill this meal.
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
                        className="h-11 rounded-full pl-10 text-base md:text-base"
                    />
                </div>

                <ul className="flex min-h-0 flex-1 flex-col gap-3 overflow-y-auto pb-1">
                    {visible.length === 0 && (
                        <li className="rounded-2xl border border-dashed border-slate-300 p-6 text-center text-sm text-slate-500 dark:border-slate-700 dark:text-slate-400">
                            No dishes match your search.
                        </li>
                    )}
                    {visible.map((dish) => {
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
                                            ? 'border-indigo-600 bg-indigo-50 dark:border-indigo-500 dark:bg-indigo-500/10'
                                            : 'border-slate-200 bg-white hover:border-indigo-300 dark:border-slate-700 dark:bg-slate-900 dark:hover:border-indigo-700',
                                    )}
                                >
                                    <span className="min-w-0 flex-1">
                                        <span className="block truncate text-sm font-bold text-slate-900 dark:text-slate-100">
                                            {dish.name}
                                        </span>
                                        <span className="mt-1 block line-clamp-2 text-xs leading-snug text-slate-500 dark:text-slate-400">
                                            {dish.description}
                                        </span>
                                        <span className="mt-1.5 flex flex-wrap items-center gap-1.5">
                                            <span className="rounded-full bg-slate-100 px-2 py-0.5 text-[11px] font-semibold text-slate-700 dark:bg-slate-800 dark:text-slate-300">
                                                {dish.calories} kcal
                                            </span>
                                            <span className="rounded-full bg-slate-100 px-2 py-0.5 text-[11px] font-semibold text-slate-700 dark:bg-slate-800 dark:text-slate-300">
                                                {dish.protein}g protein
                                            </span>
                                        </span>
                                    </span>
                                    <span className="flex shrink-0 flex-col items-end gap-1">
                                        <span className="text-sm font-extrabold text-indigo-600 dark:text-indigo-400">
                                            {dish.price_label}
                                        </span>
                                        {selected && (
                                            <span className="flex items-center gap-1 text-[11px] font-bold text-indigo-600 dark:text-indigo-400">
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
                </ul>
            </SheetContent>
        </Sheet>
    );
}
