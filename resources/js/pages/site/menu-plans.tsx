import { router } from '@inertiajs/react';
import {
    LayoutGrid,
    List,
    Search,
    SlidersHorizontal,
    UtensilsCrossed,
    X,
} from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import type { PointerEvent as ReactPointerEvent } from 'react';
import DishCard from '@/components/public/menu/dish-card';
import DishListRow from '@/components/public/menu/dish-list-row';
import MenuFilterControls from '@/components/public/menu/menu-filter-controls';
import { EMPTY_FILTER_FORM } from '@/components/public/menu/types';
import type {
    MenuCategory,
    MenuDish,
    MenuFilterForm,
    MenuFilterState,
} from '@/components/public/menu/types';
import SectionHeading from '@/components/public/section-heading';
import SiteHead from '@/components/public/site-head';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import {
    Sheet,
    SheetClose,
    SheetContent,
    SheetDescription,
    SheetFooter,
    SheetTitle,
    SheetTrigger,
} from '@/components/ui/sheet';
import { useCurrentUrl } from '@/hooks/use-current-url';
import { useMediaQuery } from '@/hooks/use-media-query';
import { useSite } from '@/hooks/use-site';
import { siteStyleVars } from '@/lib/site-style';
import { cn } from '@/lib/utils';

type ViewMode = 'grid' | 'list';

/**
 * Radix renders the sheet's close button without padding; give it a 44px
 * touch target without editing the shared ui/sheet primitive.
 */
const SHEET_CLOSE_CLASS =
    '[&>[data-slot=sheet-close]]:grid [&>[data-slot=sheet-close]]:size-11 [&>[data-slot=sheet-close]]:place-items-center [&>[data-slot=sheet-close]]:rounded-full';

type Props = {
    dishes: MenuDish[];
    categories: MenuCategory[];
    filters: MenuFilterState;
};

/** localStorage key for the remembered grid/list choice (spec: grid default). */
const VIEW_MODE_KEY = 'menu-view-mode';

/** Debounce for the search input (ms). */
const APPLY_DEBOUNCE_MS = 300;

/** Debounce for the panel's live result count (ms). */
const COUNT_DEBOUNCE_MS = 250;

const MEAL_OPTIONS: ReadonlyArray<readonly [MenuFilterForm['meal'], string]> = [
    ['', 'Both'],
    ['lunch', 'Lunch'],
    ['dinner', 'Dinner'],
];

/** Builds the local form state from the server-echoed filters. */
function toForm(filters: MenuFilterState): MenuFilterForm {
    return {
        q: filters.q ?? '',
        category: filters.category ?? '',
        meal: (filters.meal ?? '') as MenuFilterForm['meal'],
        calorieMin: filters.calorie_min === null ? '' : String(filters.calorie_min),
        calorieMax: filters.calorie_max === null ? '' : String(filters.calorie_max),
        proteinMin: filters.protein_min === null ? '' : String(filters.protein_min),
        priceMin: filters.price_min === null ? '' : String(filters.price_min),
        priceMax: filters.price_max === null ? '' : String(filters.price_max),
        diet: [...filters.diet],
        allergensExclude: [...filters.allergens_exclude],
    };
}

/** Builds the query params for a visit; empty values are omitted. */
function toParams(
    form: MenuFilterForm,
    sort: string,
): Record<string, string | string[]> {
    const params: Record<string, string | string[]> = { sort };

    if (form.q.trim() !== '') {
        params.q = form.q.trim();
    }
    if (form.category !== '') {
        params.category = form.category;
    }
    if (form.meal !== '') {
        params.meal = form.meal;
    }
    if (form.calorieMin !== '') {
        params.calorie_min = form.calorieMin;
    }
    if (form.calorieMax !== '') {
        params.calorie_max = form.calorieMax;
    }
    if (form.proteinMin !== '') {
        params.protein_min = form.proteinMin;
    }
    if (form.priceMin !== '') {
        params.price_min = form.priceMin;
    }
    if (form.priceMax !== '') {
        params.price_max = form.priceMax;
    }
    if (form.diet.length > 0) {
        params.diet = form.diet;
    }
    if (form.allergensExclude.length > 0) {
        params.allergens_exclude = form.allergensExclude;
    }

    return params;
}

/** Formats a numeric range chip label, e.g. "Cal 300–600". */
function rangeLabel(prefix: string, min: string, max: string, suffix = ''): string {
    const low = min === '' ? '0' : min;
    const high = max === '' ? '∞' : max;

    return `${prefix} ${low}–${high}${suffix}`;
}

/**
 * One removable active-filter chip in the toolbar's third row.
 */
function FilterChip({
    label,
    onRemove,
}: {
    label: string;
    onRemove: () => void;
}) {
    return (
        <span className="inline-flex min-h-11 items-center gap-1 rounded-full border border-site-muted/30 bg-site-surface pr-1.5 pl-3 text-xs font-semibold text-site-text">
            {label}
            <button
                type="button"
                onClick={onRemove}
                aria-label={`Remove filter: ${label}`}
                className="flex size-10 cursor-pointer items-center justify-center rounded-full text-site-muted transition-colors hover:bg-site-accent/10 hover:text-site-text"
            >
                <X className="size-4" aria-hidden="true" />
            </button>
        </span>
    );
}

/**
 * The shared storefront Menu/Plans page: the full active-dish catalog.
 *
 * Toolbar (always visible): row 1 = search, sort, grid/list toggle;
 * row 2 = meal pills, category, Filters button; row 3 = removable chips
 * for every active filter. The filter panel (right drawer on desktop,
 * bottom sheet on mobile) edits a DRAFT: nothing applies until
 * "Show X dishes", and closing without applying discards the changes.
 * Filters apply via Inertia partial reloads of only the "dishes" prop.
 */
export default function SiteMenuPlans({ dishes, categories, filters }: Props) {
    const site = useSite();
    const { currentUrl } = useCurrentUrl();
    const isDesktop = useMediaQuery('(min-width: 768px)');

    // Menu items JSON-LD (Phase 5), built from the dishes prop exactly as
    // the server mapped them (name, description, offer price, nutrition).
    // Demo data: the storefronts stay noindex until one demo site is chosen.
    // "<" is escaped so dish copy can never close the script tag early.
    const menuLd = JSON.stringify({
        '@context': 'https://schema.org',
        '@type': 'ItemList',
        name: `${site.name} menu`,
        itemListElement: dishes.map((dish, index) => ({
            '@type': 'ListItem',
            position: index + 1,
            item: {
                '@type': 'MenuItem',
                name: dish.name,
                ...(dish.description ? { description: dish.description } : {}),
                offers: {
                    '@type': 'Offer',
                    // "₱195.00" -> "195.00"
                    price: dish.price.replace(/[₱,]/g, ''),
                    priceCurrency: 'PHP',
                },
                nutrition: {
                    '@type': 'NutritionInformation',
                    calories: `${dish.calories} kcal`,
                    proteinContent: `${dish.protein} g`,
                },
            },
        })),
    }).replace(/</g, '\\u003c');

    const [applied, setApplied] = useState<MenuFilterForm>(() => toForm(filters));
    const [sort, setSort] = useState<string>(filters.sort);
    const [viewMode, setViewMode] = useState<ViewMode>('grid');
    const [filtersOpen, setFiltersOpen] = useState(false);
    const [draft, setDraft] = useState<MenuFilterForm | null>(null);
    const [panelCount, setPanelCount] = useState<number | null>(null);
    const [isFiltering, setIsFiltering] = useState(false);
    const debounceRef = useRef<number | null>(null);
    const countDebounceRef = useRef<number | null>(null);
    const countAbortRef = useRef<AbortController | null>(null);
    // Mouse drag-to-scroll for the filter panel body (touch uses native
    // scrolling). Only starts from non-interactive targets so inputs and
    // buttons keep working.
    const panelBodyRef = useRef<HTMLDivElement>(null);
    const panelDrag = useRef<{ startY: number; startScrollTop: number } | null>(null);
    const [isPanelDragging, setIsPanelDragging] = useState(false);

    // Restore the remembered view choice after mount (grid stays the
    // default for the first paint, so server and client markup match).
    useEffect(() => {
        try {
            const stored = window.localStorage.getItem(VIEW_MODE_KEY);

            if (stored === 'grid' || stored === 'list') {
                setViewMode(stored);
            }
        } catch {
            // localStorage unavailable (e.g. private mode) — keep the default.
        }
    }, []);

    const cancelDebounce = () => {
        if (debounceRef.current !== null) {
            window.clearTimeout(debounceRef.current);
            debounceRef.current = null;
        }
    };

    const visit = (nextForm: MenuFilterForm, nextSort: string) => {
        router.get(currentUrl, toParams(nextForm, nextSort), {
            preserveState: true,
            preserveScroll: true,
            only: ['dishes'],
            onStart: () => setIsFiltering(true),
            onFinish: () => setIsFiltering(false),
            onError: () => setIsFiltering(false),
        });
    };

    /** Commits a form state to the server and the chip row. */
    const applyNow = (nextForm: MenuFilterForm, nextSort: string) => {
        cancelDebounce();
        setApplied(nextForm);
        setSort(nextSort);
        visit(nextForm, nextSort);
    };

    // Cancel any pending debounced search when the page unmounts.
    useEffect(() => cancelDebounce, []);

    const handleSearch = (value: string) => {
        cancelDebounce();
        setApplied((current) => ({ ...current, q: value }));

        debounceRef.current = window.setTimeout(() => {
            debounceRef.current = null;
            visit({ ...applied, q: value }, sort);
        }, APPLY_DEBOUNCE_MS);
    };

    const setMeal = (meal: MenuFilterForm['meal']) => {
        applyNow({ ...applied, meal }, sort);
    };

    const setCategory = (category: string) => {
        applyNow({ ...applied, category }, sort);
    };

    const clearAll = () => applyNow({ ...EMPTY_FILTER_FORM }, sort);

    // Mouse drag-to-scroll inside the filter panel: grab empty space and
    // pull. Touch scrolling is native and untouched.
    const onPanelPointerDown = (event: ReactPointerEvent<HTMLDivElement>) => {
        if (event.pointerType !== 'mouse' || event.button !== 0) {
            return;
        }

        const target = event.target;

        if (target instanceof Element && target.closest('input, textarea, select, button, a, label')) {
            return;
        }

        const body = panelBodyRef.current;

        if (body === null || body.scrollHeight <= body.clientHeight) {
            return;
        }

        panelDrag.current = { startY: event.clientY, startScrollTop: body.scrollTop };
        setIsPanelDragging(true);
        body.setPointerCapture(event.pointerId);
    };

    const onPanelPointerMove = (event: ReactPointerEvent<HTMLDivElement>) => {
        const drag = panelDrag.current;
        const body = panelBodyRef.current;

        if (drag === null || body === null) {
            return;
        }

        body.scrollTop = drag.startScrollTop - (event.clientY - drag.startY);
    };

    const endPanelDrag = () => {
        panelDrag.current = null;
        setIsPanelDragging(false);
    };

    // Removes exactly one filter chip.
    const removeFilter = (key: keyof MenuFilterForm) => {
        const next = { ...applied };

        if (key === 'diet' || key === 'allergensExclude') {
            next[key] = [];
        } else if (key === 'calorieMin') {
            next.calorieMin = '';
        } else if (key === 'calorieMax') {
            next.calorieMax = '';
        } else if (key === 'priceMin') {
            next.priceMin = '';
        } else if (key === 'priceMax') {
            next.priceMax = '';
        } else {
            next[key] = '' as never;
        }

        applyNow(next, sort);
    };

    const selectViewMode = (mode: ViewMode) => {
        setViewMode(mode);

        try {
            window.localStorage.setItem(VIEW_MODE_KEY, mode);
        } catch {
            // localStorage unavailable — the choice still applies this visit.
        }
    };

    // Opening the panel starts a draft from the applied state, locks the
    // background page scroll, and closes discard the draft. The previous
    // body overflow is saved so closing restores it exactly.
    const bodyOverflowRef = useRef<string>('');

    const openPanel = () => {
        setDraft({ ...applied });
        setPanelCount(null);
        setFiltersOpen(true);
        bodyOverflowRef.current = document.body.style.overflow;
        document.body.style.overflow = 'hidden';
    };

    const closePanel = () => {
        setDraft(null);
        setFiltersOpen(false);
        document.body.style.overflow = bodyOverflowRef.current ?? '';
        countAbortRef.current?.abort();
    };

    /** Applies the draft and closes the panel. */
    const applyDraft = () => {
        if (draft === null) {
            return;
        }

        applyNow(draft, sort);
        closePanel();
    };

    // Live result count for the panel footer, debounced and abortable.
    useEffect(() => {
        if (draft === null || !filtersOpen) {
            return;
        }

        countDebounceRef.current !== null &&
            window.clearTimeout(countDebounceRef.current);

        countDebounceRef.current = window.setTimeout(() => {
            countDebounceRef.current = null;
            countAbortRef.current?.abort();
            const controller = new AbortController();
            countAbortRef.current = controller;

            const query = new URLSearchParams();
            const params = toParams(draft, 'popularity');

            for (const [key, value] of Object.entries(params)) {
                if (key === 'sort') {
                    continue;
                }

                if (Array.isArray(value)) {
                    for (const entry of value) {
                        query.append(`${key}[]`, entry);
                    }
                } else {
                    query.set(key, value);
                }
            }

            fetch(`/${site.path}/menu-plans/count?${query.toString()}`, {
                signal: controller.signal,
                headers: { Accept: 'application/json' },
            })
                .then((response) => response.json())
                .then((data: { count?: number }) => {
                    if (typeof data.count === 'number') {
                        setPanelCount(data.count);
                    }
                })
                .catch(() => {
                    // Aborted or network hiccup — the previous count stays.
                });
        }, COUNT_DEBOUNCE_MS);

        return () => {
            if (countDebounceRef.current !== null) {
                window.clearTimeout(countDebounceRef.current);
                countDebounceRef.current = null;
            }
        };
    }, [draft, filtersOpen, site.path]);

    // How many PANEL-scope filters are active (badge on the Filters button).
    const panelActiveCount =
        (applied.priceMin !== '' ? 1 : 0) +
        (applied.priceMax !== '' ? 1 : 0) +
        (applied.calorieMin !== '' ? 1 : 0) +
        (applied.calorieMax !== '' ? 1 : 0) +
        (applied.proteinMin !== '' ? 1 : 0) +
        applied.diet.length +
        applied.allergensExclude.length;

    // Any active filter at all (drives the chip row).
    const anyActive =
        panelActiveCount > 0 ||
        applied.q.trim() !== '' ||
        applied.category !== '' ||
        applied.meal !== '';

    const toggleClass = (active: boolean) =>
        cn(
            'flex size-11 items-center justify-center rounded-full transition-colors',
            active
                ? 'bg-site-accent text-site-on-accent'
                : 'text-site-muted hover:text-site-accent',
        );

    const draftCount = panelCount ?? dishes.length;

    return (
        <>
            <SiteHead
                title={`${site.nav.menu} · ${site.name}`}
                description={`Every ${site.name} dish with honest macros — search, filter and sort to build your week.`}
                canonicalPath={`/${site.path}/menu-plans`}
            >
                <script
                    type="application/ld+json"
                    dangerouslySetInnerHTML={{ __html: menuLd }}
                />
            </SiteHead>

            <section className="mx-auto w-full max-w-6xl px-4 py-10 pb-16 md:px-6 md:py-16">
                <SectionHeading
                    pre="Our"
                    pill={site.nav.menu}
                    subtitle="Every dish we cook, with honest macros — search, filter and sort to build your week."
                />

                {/* Toolbar: on mobile it stacks into four full-width rows
                    (search / sort+toggle / meal pills / category+filters);
                    on desktop it folds into two rows. Every control is at
                    least 44px tall. */}
                <div className="mt-8 flex flex-col gap-3 md:mt-10">
                    {/* Row 1 (mobile) — search full width; desktop shares
                        this row with sort and the view toggle. */}
                    <div className="flex flex-col gap-3 md:flex-row md:items-center md:flex-1">
                        <div className="relative w-full md:flex-1">
                            <Search
                                className="pointer-events-none absolute top-1/2 left-3.5 size-4 -translate-y-1/2 text-site-muted"
                                aria-hidden="true"
                            />
                            <Input
                                type="search"
                                value={applied.q}
                                onChange={(event) => handleSearch(event.target.value)}
                                placeholder="Search dishes..."
                                aria-label="Search dishes"
                                className="h-11 rounded-full border-site-muted/30 bg-site-surface pr-4 pl-10 text-site-text"
                            />
                        </div>

                        <div className="flex items-center gap-2">
                            <Select
                                value={sort}
                                onValueChange={(value) => applyNow(applied, value)}
                            >
                                <SelectTrigger
                                    aria-label="Sort dishes"
                                    className="h-11 min-w-0 flex-1 rounded-full border-site-muted/30 bg-site-surface text-site-text md:min-w-40 md:flex-none"
                                >
                                    <SelectValue />
                                </SelectTrigger>
                                <SelectContent
                                    style={siteStyleVars(site)}
                                    className="border-site-muted/20 bg-site-bg text-site-text"
                                >
                                    <SelectItem value="popularity">Popularity</SelectItem>
                                    <SelectItem value="price_asc">Price: Low to High</SelectItem>
                                    <SelectItem value="price_desc">Price: High to Low</SelectItem>
                                    <SelectItem value="calories">Calories (low first)</SelectItem>
                                    <SelectItem value="protein">Protein (high first)</SelectItem>
                                </SelectContent>
                            </Select>

                            <div
                                className="flex shrink-0 items-center gap-0.5 rounded-full border border-site-muted/30 bg-site-surface p-1"
                                role="group"
                                aria-label="View mode"
                            >
                                <button
                                    type="button"
                                    onClick={() => selectViewMode('grid')}
                                    aria-pressed={viewMode === 'grid'}
                                    aria-label="Grid view"
                                    className={toggleClass(viewMode === 'grid')}
                                >
                                    <LayoutGrid className="size-4" aria-hidden="true" />
                                </button>
                                <button
                                    type="button"
                                    onClick={() => selectViewMode('list')}
                                    aria-pressed={viewMode === 'list'}
                                    aria-label="List view"
                                    className={toggleClass(viewMode === 'list')}
                                >
                                    <List className="size-4" aria-hidden="true" />
                                </button>
                            </div>
                        </div>
                    </div>

                    {/* Row 3 + 4 (mobile): equal-width meal pills, then
                        category + Filters; one row on desktop, all aligned
                        left with natural widths. */}
                    <div className="flex flex-col gap-3 md:flex-row md:items-center">
                        <div
                            className="grid w-full grid-cols-3 gap-2 md:flex md:w-auto md:items-center md:gap-2"
                            role="group"
                            aria-label="Filter by meal"
                        >
                            {MEAL_OPTIONS.map(([value, label]) => (
                                <button
                                    key={label}
                                    type="button"
                                    onClick={() => setMeal(value)}
                                    aria-pressed={applied.meal === value}
                                    className={cn(
                                        'min-h-11 w-full cursor-pointer rounded-full border px-4 text-sm font-semibold transition-colors md:w-auto',
                                        applied.meal === value
                                            ? 'border-transparent bg-site-accent text-site-on-accent'
                                            : 'border-site-muted/40 bg-site-surface text-site-muted hover:border-site-accent hover:text-site-accent',
                                    )}
                                >
                                    {label}
                                </button>
                            ))}
                        </div>

                        <div className="flex items-center gap-2">
                            <Select
                                value={applied.category === '' ? 'all' : applied.category}
                                onValueChange={(value) => setCategory(value === 'all' ? '' : value)}
                            >
                                <SelectTrigger
                                    aria-label="Filter by category"
                                    className="h-11 min-w-0 flex-1 rounded-full border-site-muted/40 bg-site-surface text-site-text md:w-44 md:flex-none"
                                >
                                    <SelectValue placeholder="All categories" />
                                </SelectTrigger>
                                <SelectContent
                                    style={siteStyleVars(site)}
                                    className="border-site-muted/20 bg-site-bg text-site-text"
                                >
                                    <SelectItem value="all">All categories</SelectItem>
                                    {categories.map((category) => (
                                        <SelectItem key={category.slug} value={category.slug}>
                                            {category.name}
                                        </SelectItem>
                                    ))}
                                </SelectContent>
                            </Select>

                            <Sheet
                                open={filtersOpen}
                                onOpenChange={(open) => (open ? openPanel() : closePanel())}
                            >
                                <SheetTrigger asChild>
                                    <button
                                        type="button"
                                        className="relative inline-flex min-h-11 shrink-0 items-center gap-2 rounded-full border border-site-muted/40 bg-site-surface px-4 text-sm font-semibold text-site-text transition-colors hover:border-site-accent"
                                    >
                                        <SlidersHorizontal className="size-4" aria-hidden="true" />
                                        Filters
                                        {panelActiveCount > 0 && (
                                            <span className="flex size-5 items-center justify-center rounded-full bg-site-accent text-[11px] font-bold text-site-on-accent">
                                                {panelActiveCount}
                                            </span>
                                        )}
                                    </button>
                                </SheetTrigger>
                        <SheetContent
                            side={isDesktop ? 'right' : 'bottom'}
                            style={siteStyleVars(site)}
                            className={
                                isDesktop
                                    ? `flex w-[30rem] flex-col gap-0 border-site-muted/20 bg-site-bg text-site-text sm:max-w-[30rem] ${SHEET_CLOSE_CLASS}`
                                    : `flex max-h-[85dvh] flex-col gap-0 rounded-t-3xl border-site-muted/20 bg-site-bg text-site-text ${SHEET_CLOSE_CLASS}`
                            }
                        >
                            <SheetTitle className="px-6 pt-5 font-site-display text-lg font-bold">
                                Filters
                            </SheetTitle>
                            <SheetDescription className="sr-only">
                                Narrow dishes by price, calories, protein, diet
                                tags and excluded allergens.
                            </SheetDescription>

                            {/* The scrollable body: flex-1 + min-h-0 keeps it
                                inside the 85dvh sheet; overscroll-contain and
                                touch-pan-y keep touch scrolling here instead
                                of the page behind it. Mouse users can also
                                grab empty space and drag. */}
                            <div
                                ref={panelBodyRef}
                                onPointerDown={onPanelPointerDown}
                                onPointerMove={onPanelPointerMove}
                                onPointerUp={endPanelDrag}
                                onPointerCancel={endPanelDrag}
                                className={cn(
                                    'min-h-0 flex-1 overflow-y-auto overscroll-contain px-6 pt-4 pb-5 [-webkit-overflow-scrolling:touch] [touch-action:pan-y]',
                                    isPanelDragging
                                        ? 'cursor-grabbing select-none'
                                        : 'cursor-grab',
                                )}
                            >
                                <MenuFilterControls
                                    form={draft ?? applied}
                                    onChange={setDraft}
                                />
                            </div>

                            {/* Sticky footer: live count + apply. */}
                            <SheetFooter className="sticky bottom-0 border-t border-site-muted/20 bg-site-bg px-6 pt-3 pb-5">
                                <div className="flex w-full gap-2">
                                    <Button
                                        type="button"
                                        variant="outline"
                                        onClick={() => setDraft({ ...EMPTY_FILTER_FORM })}
                                        className="min-h-11 flex-1 rounded-full border-site-muted/30 bg-transparent text-site-text hover:border-site-accent hover:bg-site-accent/10"
                                    >
                                        Clear all
                                    </Button>
                                    <SheetClose asChild>
                                        <Button
                                            type="button"
                                            onClick={applyDraft}
                                            className="min-h-11 flex-[1.4] rounded-full bg-site-accent text-site-on-accent hover:bg-site-accent-strong"
                                        >
                                            Show{' '}
                                            {draftCount === 1 ? '1 dish' : `${draftCount} dishes`}
                                        </Button>
                                    </SheetClose>
                                </div>
                            </SheetFooter>
                        </SheetContent>
                    </Sheet>
                        </div>
                    </div>
                </div>

                {/* Toolbar row 3: removable chips for every active filter. */}
                {anyActive && (
                    <div className="mt-3 flex flex-wrap items-center gap-2">
                        {applied.q.trim() !== '' && (
                            <FilterChip
                                label={`“${applied.q.trim()}”`}
                                onRemove={() => removeFilter('q')}
                            />
                        )}
                        {applied.meal !== '' && (
                            <FilterChip
                                label={MEAL_OPTIONS.find(([value]) => value === applied.meal)?.[1] ?? applied.meal}
                                onRemove={() => removeFilter('meal')}
                            />
                        )}
                        {applied.category !== '' && (
                            <FilterChip
                                label={categories.find((c) => c.slug === applied.category)?.name ?? applied.category}
                                onRemove={() => removeFilter('category')}
                            />
                        )}
                        {(applied.priceMin !== '' || applied.priceMax !== '') && (
                            <FilterChip
                                label={rangeLabel('₱', applied.priceMin, applied.priceMax)}
                                onRemove={() => {
                                    applyNow(
                                        { ...applied, priceMin: '', priceMax: '' },
                                        sort,
                                    );
                                }}
                            />
                        )}
                        {(applied.calorieMin !== '' || applied.calorieMax !== '') && (
                            <FilterChip
                                label={rangeLabel('Cal', applied.calorieMin, applied.calorieMax, ' kcal')}
                                onRemove={() => {
                                    applyNow(
                                        { ...applied, calorieMin: '', calorieMax: '' },
                                        sort,
                                    );
                                }}
                            />
                        )}
                        {applied.proteinMin !== '' && (
                            <FilterChip
                                label={`Protein ≥ ${applied.proteinMin}g`}
                                onRemove={() => removeFilter('proteinMin')}
                            />
                        )}
                        {applied.diet.map((tag) => (
                            <FilterChip
                                key={`diet-${tag}`}
                                label={tag}
                                onRemove={() =>
                                    applyNow(
                                        {
                                            ...applied,
                                            diet: applied.diet.filter((entry) => entry !== tag),
                                        },
                                        sort,
                                    )
                                }
                            />
                        ))}
                        {applied.allergensExclude.map((allergen) => (
                            <FilterChip
                                key={`allergen-${allergen}`}
                                label={`No ${allergen}`}
                                onRemove={() =>
                                    applyNow(
                                        {
                                            ...applied,
                                            allergensExclude:
                                                applied.allergensExclude.filter(
                                                    (entry) => entry !== allergen,
                                                ),
                                        },
                                        sort,
                                    )
                                }
                            />
                        ))}

                        <button
                            type="button"
                            onClick={clearAll}
                            className="min-h-11 cursor-pointer rounded-full px-3 text-xs font-bold text-site-text uppercase underline-offset-2 hover:text-site-accent hover:underline"
                        >
                            Clear all
                        </button>
                    </div>
                )}

                <div
                    aria-busy={isFiltering}
                    aria-live="polite"
                    className={cn(
                        'mt-6 transition-opacity duration-200 md:mt-8',
                        isFiltering && 'pointer-events-none opacity-50',
                    )}
                >
                    <p className="text-sm text-site-muted">
                        {dishes.length} {dishes.length === 1 ? 'dish' : 'dishes'}
                    </p>

                    {dishes.length === 0 ? (
                        <div className="mt-4 rounded-2xl border border-dashed border-site-muted/40 bg-site-surface p-10 text-center">
                            <UtensilsCrossed
                                className="mx-auto size-8 text-site-muted/60"
                                aria-hidden="true"
                            />
                            <p className="mt-3 font-semibold text-site-text">
                                No dishes match your filters
                            </p>
                            <p className="mt-1 text-sm text-site-muted">
                                Try removing a filter or two.
                            </p>
                            <Button
                                type="button"
                                onClick={clearAll}
                                className="mt-5 min-h-11 rounded-full bg-site-accent px-6 text-site-on-accent hover:bg-site-accent-strong"
                            >
                                Clear all filters
                            </Button>
                        </div>
                    ) : viewMode === 'grid' ? (
                        <ul className="mt-4 grid grid-cols-2 gap-3 md:grid-cols-3 md:gap-4 lg:grid-cols-4">
                            {dishes.map((dish, index) => (
                                <li key={dish.id}>
                                    <DishCard
                                        dish={dish}
                                        eager={index < 4}
                                        className="h-full"
                                    />
                                </li>
                            ))}
                        </ul>
                    ) : (
                        <ul className="mt-4 flex flex-col gap-3">
                            {dishes.map((dish) => (
                                <li key={dish.id}>
                                    <DishListRow dish={dish} />
                                </li>
                            ))}
                        </ul>
                    )}
                </div>
            </section>
        </>
    );
}
