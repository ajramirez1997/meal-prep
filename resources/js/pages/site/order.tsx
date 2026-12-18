import { router } from '@inertiajs/react';
import {
    CalendarDays,
    Check,
    CheckCircle2,
    Copy,
    Landmark,
    Loader2,
    RefreshCw,
    Smartphone,
    Sparkles,
    Truck,
    UtensilsCrossed,
    Wallet,
} from 'lucide-react';
import { useEffect, useMemo, useRef, useState } from 'react';
import InputError from '@/components/input-error';
import DishImage from '@/components/public/dish-image';
import DishPicker from '@/components/public/order/dish-picker';
import type {
    DaySelection,
    MealSelectionValue,
    MealSlotValue,
    OrderArea,
    OrderDish,
    OrderErrors,
    OrderModeValue,
    OrderTier,
    OrderTiers,
    OrderTypeValue,
    PaymentMethodValue,
    PreviewResponse,
    SelectionMap,
    SlotTab,
    WizardState,
} from '@/components/public/order/types';
import {
    autoFillPlan,
    countEmptySlots,
    dayIsFilled,
    dishesForSlot,
    formatDayLabel,
    formatPeso,
    initialWizardState,
    ORDER_STEPS,
    ORDER_STEP_COUNT,
    perSlotTarget,
    slotsOf,
    swapAlternatives,
    withPreselectedDish,
    withSlotDish,
    wizardStorageKey,
} from '@/components/public/order/types';
import SiteHead from '@/components/public/site-head';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { useSite } from '@/hooks/use-site';
import { formatCutoffTime } from '@/lib/format';
import { isDarkColor, siteStyleVars } from '@/lib/site-style';
import { cn } from '@/lib/utils';

/**
 * Error/success text partner classes for dark storefronts: the shared red
 * and green utility shades are tuned for light surfaces, so Onyx swaps in
 * their lighter counterparts via the site-dark variant (see app.css).
 */
const FIELD_ERROR_CLASS = 'site-dark:text-red-400';
const DISCOUNT_CLASS = 'font-semibold text-green-700 site-dark:text-green-400';

type Props = {
    dishes: OrderDish[];
    tiers: OrderTiers;
    areas: OrderArea[];
    deliveryWindows: string[];
    subscriptionDayOptions: number[];
    cutoffTime: string;
    suggestStart: string;
    mode: 'menu' | 'calorie' | 'hybrid';
    user: {
        name: string;
        phone: string;
        address: string | null;
        landmark: string | null;
        allergies: string | null;
        delivery_area_id: number | null;
        delivery_window: string | null;
    };
};

type PaymentOption = {
    value: PaymentMethodValue;
    label: string;
    hint: string;
    icon: typeof Wallet;
};

/** Payment choices in spec order; "online" is reserved for a gateway later. */
const PAYMENT_OPTIONS: PaymentOption[] = [
    {
        value: 'cod',
        label: 'Cash on Delivery',
        hint: 'Pay in cash when your first delivery arrives.',
        icon: Truck,
    },
    {
        value: 'gcash',
        label: 'GCash',
        hint: 'Upload your proof of payment after ordering.',
        icon: Smartphone,
    },
    {
        value: 'bank_transfer',
        label: 'Bank Transfer',
        hint: 'Upload your proof of payment after ordering.',
        icon: Landmark,
    },
];

const MEAL_CHOICES: {
    value: MealSelectionValue;
    label: string;
    hint: string;
}[] = [
    { value: 'lunch', label: 'Lunch', hint: 'One meal a day' },
    { value: 'dinner', label: 'Dinner', hint: 'One meal a day' },
    { value: 'both', label: 'Lunch & Dinner', hint: 'Two meals a day' },
];

/** Reads the CSRF cookie the same way Inertia's own requests do. */
function readXsrfToken(): string | null {
    const match = document.cookie.match(/(?:^|;\s*)XSRF-TOKEN=([^;]*)/);

    return match ? decodeURIComponent(match[1]) : null;
}

function clamp(value: number, min: number, max: number): number {
    return Math.min(max, Math.max(min, value));
}

/**
 * Rehydrates a stored draft defensively: every field falls back to the
 * fresh defaults when its type is wrong, so an old or corrupted draft can
 * never break the wizard. Selections are per day ("Y-m-d" -> {lunch,
 * dinner}); anything else (including pre-rework flat "date|slot" drafts)
 * is discarded.
 */
function hydrateState(current: WizardState, raw: Record<string, unknown>): WizardState {
    const selections: SelectionMap = {};

    if (typeof raw.selections === 'object' && raw.selections !== null) {
        for (const [date, rawSlots] of Object.entries(
            raw.selections as Record<string, unknown>,
        )) {
            if (
                !/^\d{4}-\d{2}-\d{2}$/.test(date) ||
                typeof rawSlots !== 'object' ||
                rawSlots === null
            ) {
                continue;
            }

            const day: DaySelection = {};

            for (const slot of ['lunch', 'dinner'] as const) {
                const value = (rawSlots as Record<string, unknown>)[slot];

                if (typeof value === 'number') {
                    day[slot] = value;
                }
            }

            if (day.lunch !== undefined || day.dinner !== undefined) {
                selections[date] = day;
            }
        }
    }

    const contact = {
        ...current.contact,
        ...(typeof raw.contact === 'object' && raw.contact !== null
            ? (raw.contact as Partial<WizardState['contact']>)
            : {}),
    };

    const mode: OrderModeValue =
        raw.mode === 'calorie' || raw.mode === 'menu' ? raw.mode : current.mode;

    const type: OrderTypeValue =
        raw.type === 'subscription' ? 'subscription' : 'single';

    const meals: MealSelectionValue =
        raw.meals === 'dinner' || raw.meals === 'both' ? raw.meals : 'lunch';

    return {
        step: clamp(
            typeof raw.step === 'number' ? Math.trunc(raw.step) : 0,
            0,
            ORDER_STEP_COUNT - 1,
        ),
        type,
        mode,
        days:
            typeof raw.days === 'number' && raw.days >= 1
                ? Math.trunc(raw.days)
                : current.days,
        startDate:
            typeof raw.startDate === 'string' &&
            /^\d{4}-\d{2}-\d{2}$/.test(raw.startDate)
                ? raw.startDate
                : current.startDate,
        meals,
        tierId: typeof raw.tierId === 'number' ? raw.tierId : null,
        areaId: typeof raw.areaId === 'number' ? raw.areaId : null,
        selections,
        contact,
        promo: typeof raw.promo === 'string' ? raw.promo : '',
        promoApplied: typeof raw.promoApplied === 'string' ? raw.promoApplied : '',
        paymentMethod:
            raw.paymentMethod === 'cod' ||
            raw.paymentMethod === 'gcash' ||
            raw.paymentMethod === 'bank_transfer'
                ? raw.paymentMethod
                : '',
    };
}

/**
 * The storefront ordering wizard: one step per screen on mobile (spec), a
 * desktop stepper with a live summary, and every price/date computed by the
 * /order/preview endpoint. Progress is mirrored to sessionStorage so a
 * refresh or login never loses the order.
 */
export default function SiteOrder(props: Props) {
    const site = useSite();
    /** Dark storefronts (Onyx) need the site-dark partner shades. */
    const siteDark = isDarkColor(site.palette.bg);

    // The profile's saved delivery area prefills the wizard only when the
    // current storefront actually serves it (profile areas are shared,
    // order areas are per-storefront) — otherwise the server would reject
    // the area on submit.
    const profileAreaId = useMemo(
        () =>
            props.user.delivery_area_id !== null &&
            props.areas.some((area) => area.id === props.user.delivery_area_id)
                ? props.user.delivery_area_id
                : null,
        [props.areas, props.user.delivery_area_id],
    );

    const [state, setState] = useState<WizardState>(() =>
        initialWizardState({
            mode: props.mode,
            suggestStart: props.suggestStart,
            subscriptionDayOptions: props.subscriptionDayOptions,
            userName: props.user.name,
            userPhone: props.user.phone,
            userAddress: props.user.address ?? '',
            userLandmark: props.user.landmark ?? '',
            userAreaId: profileAreaId,
            userDeliveryWindow: props.user.delivery_window ?? '',
            userAllergies: props.user.allergies ?? '',
        }),
    );
    const [preview, setPreview] = useState<PreviewResponse | null>(null);
    const [previewLoading, setPreviewLoading] = useState(false);
    const [errors, setErrors] = useState<OrderErrors>({});
    const [proofFile, setProofFile] = useState<File | null>(null);
    const [proofPreview, setProofPreview] = useState<string | null>(null);
    const [pickerSlot, setPickerSlot] = useState<SlotTab | null>(null);
    const [activeTabIndex, setActiveTabIndex] = useState(0);
    const [submitting, setSubmitting] = useState(false);
    const [promoChecking, setPromoChecking] = useState(false);
    const [promoFieldError, setPromoFieldError] = useState<string | undefined>(
        undefined,
    );

    const restoredRef = useRef(false);
    const previewAbortRef = useRef<AbortController | null>(null);
    /** ?dish= dish id waiting for the schedule (null = none / already used). */
    const preselectDishRef = useRef<number | null>(null);

    // ---- sessionStorage persistence (spec: keep progress on refresh) ----
    useEffect(() => {
        try {
            const raw = window.sessionStorage.getItem(wizardStorageKey(site.path));

            if (raw !== null) {
                const parsed: unknown = JSON.parse(raw);

                if (typeof parsed === 'object' && parsed !== null) {
                    setState((current) =>
                        hydrateState(current, parsed as Record<string, unknown>),
                    );
                }
            }
        } catch {
            // A corrupted draft is simply discarded; the wizard starts fresh.
        }

        restoredRef.current = true;
    }, [site.path]);

    // ---- ?dish= preselect (dish page's Order Now) ----
    // An explicit dish param always wins: it is remembered even when a
    // stored draft was restored, then seeded into the plan's first slot
    // (overwriting whatever that slot held) as soon as the schedule is
    // known. The calorie tolerance band is advisory, so the dish lands
    // there regardless of mode.
    useEffect(() => {
        const slug = new URLSearchParams(window.location.search).get('dish');

        if (slug === null) {
            return;
        }

        const dish =
            props.dishes.find((candidate) => candidate.slug === slug) ?? null;

        preselectDishRef.current = dish?.id ?? null;
    }, [props.dishes]);

    useEffect(() => {
        if (!restoredRef.current) {
            return;
        }

        try {
            window.sessionStorage.setItem(
                wizardStorageKey(site.path),
                JSON.stringify(state),
            );
        } catch {
            // Storage unavailable — progress still lives in memory.
        }
    }, [state, site.path]);

    // ---- derived values ----
    const modeChoices: OrderModeValue[] = useMemo(
        () =>
            props.mode === 'hybrid' ? ['menu', 'calorie'] : [props.mode],
        [props.mode],
    );

    const tiers = props.tiers[state.meals];

    const tier: OrderTier | null = useMemo(
        () => tiers.find((option) => option.id === state.tierId) ?? null,
        [tiers, state.tierId],
    );

    const deliveryDates = preview?.deliveryDates ?? [];

    // Tabs are one per delivery day; the meal slots live inside the day view.
    const activeDate: string | null = deliveryDates[activeTabIndex] ?? null;

    const deliveryDays = deliveryDates.length;

    // Keep the active tab in range whenever the schedule shrinks.
    useEffect(() => {
        setActiveTabIndex((current) =>
            deliveryDays === 0 ? 0 : clamp(current, 0, deliveryDays - 1),
        );
    }, [deliveryDays]);

    const slotsPerDay = state.meals === 'both' ? 2 : 1;

    // Per-day totals: lunch + dinner combined.
    const dayTotals = useMemo(() => {
        if (activeDate === null) {
            return null;
        }

        let calories = 0;
        let protein = 0;

        for (const slot of slotsOf(state.meals)) {
            const dish = props.dishes.find(
                (candidate) => candidate.id === state.selections[activeDate]?.[slot],
            );

            if (dish) {
                calories += dish.calories;
                protein += dish.protein;
            }
        }

        return { calories, protein };
    }, [activeDate, state.meals, props.dishes, state.selections]);

    // ---- live preview (debounced) ----
    // The draft promo input is NOT priced here — only a code the customer
    // explicitly applied on the review step (see applyPromo).
    useEffect(() => {
        if (!restoredRef.current) {
            return;
        }

        const controller = new AbortController();
        previewAbortRef.current = controller;

        const id = window.setTimeout(() => {
            void (async () => {
                setPreviewLoading(true);

                try {
                    const token = readXsrfToken();

                    const response = await fetch(`/${site.path}/order/preview`, {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/json',
                            Accept: 'application/json',
                            'X-Requested-With': 'XMLHttpRequest',
                            ...(token === null
                                ? {}
                                : { 'X-XSRF-TOKEN': token }),
                        },
                        body: JSON.stringify({
                            type: state.type,
                            mode: state.mode,
                            meals: state.meals,
                            days: state.type === 'single' ? 1 : state.days,
                            start_date: state.startDate,
                            delivery_area_id: state.areaId,
                            promo_code:
                                state.promoApplied.trim() === ''
                                    ? null
                                    : state.promoApplied.trim(),
                            selections: state.selections,
                        }),
                        signal: controller.signal,
                    });

                    if (!response.ok) {
                        return;
                    }

                    const data = (await response.json()) as PreviewResponse;
                    setPreview(data);
                } catch {
                    // Aborted or offline — keep the last good numbers.
                } finally {
                    setPreviewLoading(false);
                }
            })();
        }, 350);

        return () => {
            window.clearTimeout(id);
            controller.abort();
        };
    }, [
        state.type,
        state.mode,
        state.meals,
        state.days,
        state.startDate,
        state.areaId,
        state.promoApplied,
        state.selections,
        site.path,
    ]);

    // ---- apply the ?dish= preselect into the plan's first slot ----
    // Always overwrites the first slot — a restored draft or a calorie
    // auto-fill never beats the dish the customer explicitly chose. The
    // calorie auto-fill effect below only fills empty slots, so once the
    // preselect has landed nothing takes it back out.
    useEffect(() => {
        if (preselectDishRef.current === null || deliveryDates.length === 0) {
            return;
        }

        const dishId = preselectDishRef.current;
        preselectDishRef.current = null;

        setState((current) => ({
            ...current,
            selections: withPreselectedDish(
                current.selections,
                deliveryDates,
                current.meals,
                dishId,
            ),
        }));

        // Strip the param so a refresh does not re-force the preselect.
        const url = new URL(window.location.href);
        url.searchParams.delete('dish');
        window.history.replaceState(window.history.state, '', url);
    }, [deliveryDates]);

    // ---- calorie auto-fill: fill empty slots with varied suggestions ----
    useEffect(() => {
        if (state.mode !== 'calorie' || tier === null) {
            return;
        }

        setState((current) => {
            const currentTier =
                current.tierId === null
                    ? null
                    : (props.tiers[current.meals].find(
                          (option) => option.id === current.tierId,
                      ) ?? null);

            if (currentTier === null) {
                return current;
            }

            const next = autoFillPlan({
                selections: current.selections,
                deliveryDates: preview?.deliveryDates ?? [],
                meals: current.meals,
                dishes: props.dishes,
                mode: current.mode,
                tier: currentTier,
            });

            return next === current.selections
                ? current
                : { ...current, selections: next };
        });
    }, [
        state.mode,
        state.meals,
        tier,
        preview?.deliveryDates,
        props.dishes,
    ]);

    // ---- preview file thumbnail lifecycle ----
    useEffect(() => {
        if (proofFile === null) {
            setProofPreview(null);

            return;
        }

        const url = URL.createObjectURL(proofFile);
        setProofPreview(url);

        return () => URL.revokeObjectURL(url);
    }, [proofFile]);

    // ---- state helpers ----
    const update = (patch: Partial<WizardState>) => {
        setState((current) => ({ ...current, ...patch }));
    };

    const updateContact = (patch: Partial<WizardState['contact']>) => {
        setState((current) => ({
            ...current,
            contact: { ...current.contact, ...patch },
        }));
    };

    const chooseDish = (date: string, slot: MealSlotValue, dishId: number) => {
        setState((current) => ({
            ...current,
            selections: withSlotDish(current.selections, date, slot, dishId),
        }));
    };

    const swapCurrent = (date: string, slot: MealSlotValue) => {
        if (tier === null) {
            return;
        }

        const target = perSlotTarget(tier, state.meals);
        const pool = dishesForSlot(props.dishes, slot);
        const currentId = state.selections[date]?.[slot] ?? null;
        const alternatives = swapAlternatives(pool, target, currentId);

        if (alternatives.length === 0) {
            return;
        }

        const currentIndex = alternatives.findIndex(
            (dish) => dish.id === currentId,
        );
        const nextDish =
            alternatives[
                (currentIndex + 1 + alternatives.length) % alternatives.length
            ] ?? alternatives[0];

        chooseDish(date, slot, nextDish.id);
    };

    const copyDay = (fromDate: string) => {
        setState((current) => {
            const source = current.selections[fromDate];

            if (source === undefined) {
                return current;
            }

            const selections = { ...current.selections };

            for (const date of deliveryDates) {
                if (date !== fromDate) {
                    selections[date] = { ...source };
                }
            }

            return { ...current, selections };
        });
    };

    const repeatWeek = () => {
        setState((current) => {
            const selections = { ...current.selections };

            for (let index = 7; index < deliveryDates.length; index++) {
                const source = selections[deliveryDates[index - 7]];

                if (source !== undefined) {
                    selections[deliveryDates[index]] = { ...source };
                }
            }

            return { ...current, selections };
        });
    };

    const autoFill = () => {
        setState((current) => {
            const currentTier =
                current.tierId === null
                    ? null
                    : (props.tiers[current.meals].find(
                          (option) => option.id === current.tierId,
                      ) ?? null);

            return {
                ...current,
                selections: autoFillPlan({
                    selections: current.selections,
                    deliveryDates,
                    meals: current.meals,
                    dishes: props.dishes,
                    mode: current.mode,
                    tier: currentTier,
                }),
            };
        });
    };

    // ---- promo code (review step): explicit Apply, field-level errors ----
    const applyPromo = async () => {
        const code = state.promo.trim();

        if (code === '') {
            setPromoFieldError('Enter a promo code first.');

            return;
        }

        // Price this code immediately (the debounced preview stays out of it).
        previewAbortRef.current?.abort();

        const controller = new AbortController();
        previewAbortRef.current = controller;
        setPromoChecking(true);
        setPromoFieldError(undefined);

        try {
            const token = readXsrfToken();

            const response = await fetch(`/${site.path}/order/preview`, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    Accept: 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                    ...(token === null ? {} : { 'X-XSRF-TOKEN': token }),
                },
                body: JSON.stringify({
                    type: state.type,
                    mode: state.mode,
                    meals: state.meals,
                    days: state.type === 'single' ? 1 : state.days,
                    start_date: state.startDate,
                    delivery_area_id: state.areaId,
                    promo_code: code,
                    selections: state.selections,
                }),
                signal: controller.signal,
            });

            if (!response.ok) {
                setPromoFieldError(
                    'Could not check that code right now — please try again.',
                );

                return;
            }

            const data = (await response.json()) as PreviewResponse;

            if (controller.signal.aborted) {
                return;
            }

            if (data.promoError !== null && data.promoError !== undefined) {
                // Failure: field-level error only — the applied code and the
                // last good totals stay untouched.
                setPromoFieldError(data.promoError);

                return;
            }

            setPreview(data);
            update({ promoApplied: code });
        } catch {
            if (!controller.signal.aborted) {
                setPromoFieldError(
                    'Could not check that code right now — please try again.',
                );
            }
        } finally {
            setPromoChecking(false);
        }
    };

    const removePromo = () => {
        update({ promoApplied: '' });
        setPromoFieldError(undefined);
    };

    // ---- step gating ----
    const missingSlots = preview?.missingSlots ?? null;

    const canAdvance = (): boolean => {
        switch (state.step) {
            case 0:
                return modeChoices.length > 0;
            case 1:
                if (state.type === 'single') {
                    return state.startDate >= props.suggestStart;
                }

                return (
                    props.subscriptionDayOptions.includes(state.days) &&
                    state.startDate >= props.suggestStart
                );
            case 2:
                if (state.mode === 'calorie') {
                    return state.tierId !== null;
                }

                return true;
            case 3:
                return missingSlots !== null && missingSlots === 0;
            case 4:
                return (
                    state.contact.contactName.trim() !== '' &&
                    state.contact.phone.trim() !== '' &&
                    state.contact.address.trim() !== ''
                );
            default:
                return true;
        }
    };

    const next = () => {
        if (!canAdvance()) {
            return;
        }

        setErrors({});

        setState((current) => ({
            ...current,
            step: clamp(current.step + 1, 0, ORDER_STEP_COUNT - 1),
        }));
    };

    const back = () => {
        setErrors({});

        setState((current) => ({
            ...current,
            step: clamp(current.step - 1, 0, ORDER_STEP_COUNT - 1),
        }));
    };

    // ---- submit ----
    const canSubmit =
        state.paymentMethod !== '' &&
        (state.paymentMethod === 'cod' || proofFile !== null) &&
        !submitting;

    const submit = () => {
        if (!canSubmit) {
            return;
        }

        setSubmitting(true);

        const data = new FormData();
        data.append('type', state.type);
        data.append('mode', state.mode);
        data.append('meals', state.meals);
        data.append('days', String(state.type === 'single' ? 1 : state.days));
        data.append('start_date', state.startDate);
        data.append('contact_name', state.contact.contactName.trim());
        data.append('phone', state.contact.phone.trim());
        data.append('address', state.contact.address.trim());

        if (state.contact.landmark.trim() !== '') {
            data.append('landmark', state.contact.landmark.trim());
        }
        if (state.contact.deliveryWindow !== '') {
            data.append('delivery_window', state.contact.deliveryWindow);
        }
        if (state.contact.notes.trim() !== '') {
            data.append('notes', state.contact.notes.trim());
        }
        if (state.contact.allergies.trim() !== '') {
            data.append('allergies', state.contact.allergies.trim());
        }
        if (state.areaId !== null) {
            data.append('delivery_area_id', String(state.areaId));
        }
        if (state.mode === 'calorie' && state.tierId !== null) {
            data.append('calorie_tier_id', String(state.tierId));
        }
        if (state.promoApplied.trim() !== '') {
            data.append('promo_code', state.promoApplied.trim());
        }

        data.append('payment_method', state.paymentMethod);

        for (const [date, slots] of Object.entries(state.selections)) {
            for (const [slot, dishId] of Object.entries(slots)) {
                data.append(`selections[${date}][${slot}]`, String(dishId));
            }
        }

        if (proofFile !== null) {
            data.append('proof', proofFile);
        }

        router.post(`/${site.path}/order`, data, {
            onError: (responseErrors) => {
                setErrors(responseErrors as OrderErrors);
                setSubmitting(false);
            },
            onFinish: () => setSubmitting(false),
        });
    };

    const breakdown = preview?.breakdown ?? null;
    const warnings = preview?.warnings ?? [];
    const selectionError =
        errors.selections ?? Object.entries(errors).find(([key]) => key.startsWith('selections'))?.[1];

    const stepTitle = ORDER_STEPS[clamp(state.step, 0, ORDER_STEP_COUNT - 1)];

    return (
        <>
            <SiteHead title={`Order · ${site.name}`} />

            <div
                data-site-dark={siteDark ? 'true' : undefined}
                className="mx-auto w-full max-w-5xl px-4 pt-8 pb-20 md:px-6 md:pt-12 md:pb-16"
            >
                <div className="flex flex-wrap items-end justify-between gap-3">
                    <div>
                        <p className="text-xs font-bold tracking-[0.2em] text-site-muted uppercase">
                            {site.name}
                        </p>
                        <h1 className="font-site-display mt-1 text-2xl font-bold text-site-text md:text-3xl">
                            Build your order
                        </h1>
                    </div>
                    <p className="text-sm text-site-muted">
                        Order by{' '}
                        <span className="font-semibold text-site-text">
                            {formatCutoffTime(props.cutoffTime)}
                        </span>{' '}
                        for delivery as soon as{' '}
                        <span className="font-semibold text-site-text">
                            {formatDayLabel(props.suggestStart)}
                        </span>
                        .
                    </p>
                </div>

                {/* Progress bar (spec: step-by-step with a progress bar). */}
                <div className="mt-6">
                    <div className="flex items-center justify-between text-xs font-semibold text-site-muted">
                        <span aria-current="step">
                            Step {state.step + 1} of {ORDER_STEP_COUNT} ·{' '}
                            {stepTitle}
                        </span>
                        <span>
                            {Math.round(
                                ((state.step + 1) / ORDER_STEP_COUNT) * 100,
                            )}
                            %
                        </span>
                    </div>
                    <div
                        role="progressbar"
                        aria-valuemin={1}
                        aria-valuemax={ORDER_STEP_COUNT}
                        aria-valuenow={state.step + 1}
                        className={cn(
                            'mt-2 h-2 overflow-hidden rounded-full',
                            siteDark ? 'bg-site-muted/30' : 'bg-site-cream',
                        )}
                    >
                        <div
                            className="h-full rounded-full bg-site-accent transition-[width] duration-300"
                            style={{
                                width: `${((state.step + 1) / ORDER_STEP_COUNT) * 100}%`,
                            }}
                        />
                    </div>
                </div>

                <div className="mt-6 grid gap-8 lg:grid-cols-[15rem_1fr]">
                    {/* Desktop stepper + live summary (mobile gets a sticky bar). */}
                    <aside className="hidden lg:block">
                        <ol className="space-y-1">
                            {ORDER_STEPS.map((label, index) => {
                                const done = index < state.step;
                                const active = index === state.step;

                                return (
                                    <li key={label}>
                                        <span
                                            aria-current={active ? 'step' : undefined}
                                            className={cn(
                                                'flex min-h-9 items-center gap-2.5 rounded-xl px-3 py-2 text-sm',
                                                active &&
                                                    'bg-site-accent/10 font-bold text-site-accent',
                                                !active &&
                                                    !done &&
                                                    'text-site-muted',
                                                done && 'text-site-text',
                                            )}
                                        >
                                            <span
                                                className={cn(
                                                    'flex size-6 shrink-0 items-center justify-center rounded-full border text-[11px] font-bold',
                                                    active &&
                                                        'border-site-accent bg-site-accent text-site-on-accent',
                                                    done &&
                                                        'border-site-accent text-site-accent',
                                                    !active &&
                                                        !done &&
                                                        'border-site-muted/40',
                                                )}
                                            >
                                                {done ? (
                                                    <Check
                                                        className="size-3.5"
                                                        aria-hidden="true"
                                                    />
                                                ) : (
                                                    index + 1
                                                )}
                                            </span>
                                            {label}
                                        </span>
                                    </li>
                                );
                            })}
                        </ol>

                        <SummaryPanel
                            breakdown={breakdown}
                            loading={previewLoading}
                            deliveryDays={deliveryDays}
                            slotsPerDay={slotsPerDay}
                        />
                    </aside>

                    <section className="min-w-0">
                        {warnings.length > 0 && state.step === 5 && (
                            <div
                                role="status"
                                className="mb-4 rounded-2xl border border-amber-200 bg-amber-50 p-4 text-sm text-amber-800"
                            >
                                {warnings.map((warning) => (
                                    <p key={warning}>{warning}</p>
                                ))}
                            </div>
                        )}

                        {selectionError !== undefined && state.step >= 3 && (
                            <div
                                role="alert"
                                className="mb-4 rounded-2xl border border-red-200 bg-red-50 p-4 text-sm font-semibold text-red-700"
                            >
                                {selectionError}
                            </div>
                        )}

                        <div className="rounded-3xl bg-site-surface p-5 shadow-sm md:p-7">
                            {state.step === 0 && (
                                <StepType
                                    state={state}
                                    update={update}
                                    hybrid={props.mode === 'hybrid'}
                                />
                            )}

                            {state.step === 1 && (
                                <StepSchedule
                                    state={state}
                                    update={update}
                                    dayOptions={props.subscriptionDayOptions}
                                    suggestStart={props.suggestStart}
                                    cutoffTime={props.cutoffTime}
                                    error={errors.start_date ?? errors.days}
                                />
                            )}

                            {state.step === 2 && (
                                <StepMeals
                                    state={state}
                                    update={update}
                                    tierOptions={tiers}
                                    calorie={state.mode === 'calorie'}
                                    error={errors.meals ?? errors.calorie_tier_id}
                                />
                            )}

                            {state.step === 3 && (
                                <StepFood
                                    state={state}
                                    dates={deliveryDates}
                                    activeDate={activeDate}
                                    activeIndex={activeTabIndex}
                                    onSelectTab={setActiveTabIndex}
                                    dishes={props.dishes}
                                    tier={tier}
                                    dayTotals={dayTotals}
                                    onChoose={chooseDish}
                                    onSwap={swapCurrent}
                                    onCopyDay={() => {
                                        if (activeDate !== null) {
                                            copyDay(activeDate);
                                        }
                                    }}
                                    onRepeatWeek={repeatWeek}
                                    onAutoFill={autoFill}
                                    pickerSlot={pickerSlot}
                                    onPickerOpen={setPickerSlot}
                                />
                            )}

                            {state.step === 4 && (
                                <StepDetails
                                    state={state}
                                    updateContact={updateContact}
                                    update={update}
                                    areas={props.areas}
                                    deliveryWindows={props.deliveryWindows}
                                    errors={errors}
                                />
                            )}

                            {state.step === 5 && (
                                <StepReview
                                    state={state}
                                    dates={deliveryDates}
                                    dishes={props.dishes}
                                    breakdown={breakdown}
                                    loading={previewLoading}
                                    areas={props.areas}
                                    promo={state.promo}
                                    promoApplied={state.promoApplied !== ''}
                                    promoChecking={promoChecking}
                                    onPromoInput={(promo) => update({ promo })}
                                    onApplyPromo={() => void applyPromo()}
                                    onRemovePromo={removePromo}
                                    promoError={promoFieldError ?? errors.promo_code}
                                />
                            )}

                            {state.step === 6 && (
                                <StepPayment
                                    state={state}
                                    update={update}
                                    breakdown={breakdown}
                                    proofPreview={proofPreview}
                                    proofName={proofFile?.name ?? null}
                                    onProof={(file) => setProofFile(file)}
                                    error={errors.proof ?? errors.payment_method}
                                />
                            )}
                        </div>

                        <div className="mt-4 flex items-center gap-3">
                            {state.step > 0 && (
                                <Button
                                    type="button"
                                    variant="outline"
                                    onClick={back}
                                    className="min-h-11 flex-1 rounded-full border-site-muted/30 bg-transparent text-site-text hover:border-site-accent hover:bg-site-accent/10 sm:flex-none sm:px-8"
                                >
                                    Back
                                </Button>
                            )}

                            {state.step < ORDER_STEP_COUNT - 1 ? (
                                <Button
                                    type="button"
                                    onClick={next}
                                    disabled={!canAdvance()}
                                    className="min-h-11 flex-1 rounded-full bg-site-accent text-site-on-accent hover:bg-site-accent-strong sm:flex-none sm:px-10"
                                >
                                    Next
                                </Button>
                            ) : (
                                <Button
                                    type="button"
                                    onClick={submit}
                                    disabled={!canSubmit}
                                    className="min-h-11 flex-1 rounded-full bg-site-accent text-site-on-accent hover:bg-site-accent-strong sm:flex-none sm:px-10"
                                >
                                    {submitting && (
                                        <Loader2
                                            className="size-4 animate-spin"
                                            aria-hidden="true"
                                        />
                                    )}
                                    Place order
                                </Button>
                            )}
                        </div>
                    </section>
                </div>
            </div>

            {/* Mobile sticky summary bar: total + Next (spec: sticky total). */}
            <div className="fixed inset-x-0 bottom-[calc(5.5rem+env(safe-area-inset-bottom))] z-30 px-4 md:hidden">
                <div className="flex items-center gap-3 rounded-2xl bg-site-surface p-3 shadow-lg ring-1 ring-site-muted/20">
                    <div className="min-w-0 flex-1">
                        {previewLoading ? (
                            <span className="block h-6 w-24 animate-pulse rounded-md bg-site-cream" />
                        ) : breakdown !== null ? (
                            <>
                                <span className="block text-[11px] font-semibold text-site-muted">
                                    Total
                                </span>
                                <span className="block text-lg leading-tight font-extrabold text-site-text">
                                    {formatPeso(breakdown.total)}
                                </span>
                            </>
                        ) : (
                            <span className="block text-sm text-site-muted">
                                Calculating…
                            </span>
                        )}
                    </div>

                    {state.step < ORDER_STEP_COUNT - 1 ? (
                        <Button
                            type="button"
                            onClick={next}
                            disabled={!canAdvance()}
                            className="min-h-11 min-w-28 rounded-full bg-site-accent text-site-on-accent hover:bg-site-accent-strong"
                        >
                            Next
                        </Button>
                    ) : (
                        <Button
                            type="button"
                            onClick={submit}
                            disabled={!canSubmit}
                            className="min-h-11 min-w-28 rounded-full bg-site-accent text-site-on-accent hover:bg-site-accent-strong"
                        >
                            Place order
                        </Button>
                    )}
                </div>
            </div>
        </>
    );
}

/**
 * The desktop live summary panel: server-computed numbers only.
 */
function SummaryPanel({
    breakdown,
    loading,
    deliveryDays,
    slotsPerDay,
}: {
    breakdown: PreviewResponse['breakdown'] | null;
    loading: boolean;
    deliveryDays: number;
    slotsPerDay: number;
}) {
    return (
        <div className="mt-6 rounded-2xl border border-site-muted/20 p-4">
            <h2 className="text-xs font-bold tracking-wide text-site-muted uppercase">
                Live summary
            </h2>
            <dl className="mt-3 space-y-2 text-sm">
                <div className="flex items-center justify-between gap-2">
                    <dt className="text-site-muted">Delivery days</dt>
                    <dd className="font-semibold text-site-text">
                        {deliveryDays > 0
                            ? `${deliveryDays} × ${slotsPerDay} meal${slotsPerDay > 1 ? 's' : ''}`
                            : '—'}
                    </dd>
                </div>
                <div className="flex items-center justify-between gap-2">
                    <dt className="text-site-muted">Subtotal</dt>
                    <dd className="font-semibold text-site-text">
                        {loading ? (
                            <span className="inline-block h-4 w-16 animate-pulse rounded bg-site-cream" />
                        ) : (
                            breakdown !== null && formatPeso(breakdown.subtotal)
                        )}
                    </dd>
                </div>
                <div className="flex items-center justify-between gap-2">
                    <dt className="text-site-muted">Delivery fee</dt>
                    <dd className="font-semibold text-site-text">
                        {loading ? (
                            <span className="inline-block h-4 w-16 animate-pulse rounded bg-site-cream" />
                        ) : (
                            breakdown !== null &&
                            formatPeso(breakdown.deliveryFee)
                        )}
                    </dd>
                </div>
                {breakdown !== null && breakdown.discount > 0 && (
                    <div className="flex items-center justify-between gap-2">
                        <dt className="text-site-muted">Discount</dt>
                        <dd className={DISCOUNT_CLASS}>
                            −{formatPeso(breakdown.discount)}
                        </dd>
                    </div>
                )}
                <div className="flex items-center justify-between gap-2 border-t border-site-muted/20 pt-2">
                    <dt className="font-bold text-site-text">Total</dt>
                    <dd className="text-base font-extrabold text-site-accent">
                        {loading ? (
                            <span className="inline-block h-5 w-20 animate-pulse rounded bg-site-cream" />
                        ) : (
                            breakdown !== null && formatPeso(breakdown.total)
                        )}
                    </dd>
                </div>
            </dl>
        </div>
    );
}

type StepProps = {
    state: WizardState;
    update: (patch: Partial<WizardState>) => void;
};

/** Step 1: order type + (hybrid) pick-my-own vs plan-by-calories. */
function StepType({
    state,
    update,
    hybrid,
}: StepProps & { hybrid: boolean }) {
    const typeCards: {
        value: OrderTypeValue;
        label: string;
        hint: string;
        icon: typeof CalendarDays;
    }[] = [
        {
            value: 'single',
            label: 'Single order',
            hint: 'One delivery day, pay once.',
            icon: UtensilsCrossed,
        },
        {
            value: 'subscription',
            label: 'Subscription',
            hint: 'Several days of meals, one plan.',
            icon: CalendarDays,
        },
    ];

    return (
        <div>
            <h2 className="font-site-display text-xl font-bold text-site-text">
                What kind of order?
            </h2>

            <div className="mt-4 grid gap-3">
                {typeCards.map((card) => {
                    const active = state.type === card.value;

                    return (
                        <button
                            key={card.value}
                            type="button"
                            onClick={() => update({ type: card.value })}
                            aria-pressed={active}
                            className={cn(
                                'flex min-h-16 items-center gap-3 rounded-2xl border-2 p-4 text-left transition-colors',
                                active
                                    ? 'border-site-accent bg-site-accent/10'
                                    : 'border-site-muted/20 hover:border-site-accent/50',
                            )}
                        >
                            <card.icon
                                className={cn(
                                    'size-6 shrink-0',
                                    active
                                        ? 'text-site-accent'
                                        : 'text-site-muted',
                                )}
                                aria-hidden="true"
                            />
                            <span className="flex-1">
                                <span className="block font-bold text-site-text">
                                    {card.label}
                                </span>
                                <span className="block text-sm text-site-muted">
                                    {card.hint}
                                </span>
                            </span>
                            {active && (
                                <Check
                                    className="size-5 text-site-accent"
                                    aria-hidden="true"
                                />
                            )}
                        </button>
                    );
                })}
            </div>

            {hybrid && (
                <div className="mt-6 border-t border-site-muted/20 pt-5">
                    <h3 className="font-bold text-site-text">
                        How do you want to pick your food?
                    </h3>
                    <p className="mt-1 text-sm text-site-muted">
                        You can switch later without losing your other details.
                    </p>

                    <div className="mt-3 grid gap-3 sm:grid-cols-2">
                        {(
                            [
                                {
                                    value: 'menu',
                                    label: 'Pick my own dishes',
                                    hint: 'Choose every meal yourself.',
                                    icon: UtensilsCrossed,
                                },
                                {
                                    value: 'calorie',
                                    label: 'Plan by calories',
                                    hint: 'We suggest meals around a target.',
                                    icon: Sparkles,
                                },
                            ] as const
                        ).map((choice) => {
                            const active = state.mode === choice.value;

                            return (
                                <button
                                    key={choice.value}
                                    type="button"
                                    onClick={() => update({ mode: choice.value })}
                                    aria-pressed={active}
                                    className={cn(
                                        'flex min-h-16 items-start gap-3 rounded-2xl border-2 p-4 text-left transition-colors',
                                        active
                                            ? 'border-site-accent bg-site-accent/10'
                                            : 'border-site-muted/20 hover:border-site-accent/50',
                                    )}
                                >
                                    <choice.icon
                                        className={cn(
                                            'mt-0.5 size-5 shrink-0',
                                            active
                                                ? 'text-site-accent'
                                                : 'text-site-muted',
                                        )}
                                        aria-hidden="true"
                                    />
                                    <span>
                                        <span className="block text-sm font-bold text-site-text">
                                            {choice.label}
                                        </span>
                                        <span className="block text-sm text-site-muted">
                                            {choice.hint}
                                        </span>
                                    </span>
                                </button>
                            );
                        })}
                    </div>
                </div>
            )}
        </div>
    );
}

/** Step 2: days + start date (subscription) or the delivery date (single). */
function StepSchedule({
    state,
    update,
    dayOptions,
    suggestStart,
    cutoffTime,
    error,
}: StepProps & {
    dayOptions: number[];
    suggestStart: string;
    cutoffTime: string;
            error?: string;
    }) {
        const startDateInputRef = useRef<HTMLInputElement | null>(null);

        return (
            <div>
                <h2 className="font-site-display text-xl font-bold text-site-text">
                    {state.type === 'subscription'
                        ? 'How long, and when do we start?'
                        : 'When should we deliver?'}
                </h2>

            {state.type === 'subscription' && (
                <div className="mt-4">
                    <Label className="text-sm font-semibold">
                        Number of days
                    </Label>
                    <div className="mt-2 flex flex-wrap gap-2">
                        {dayOptions.map((option) => {
                            const active = state.days === option;

                            return (
                                <button
                                    key={option}
                                    type="button"
                                    onClick={() => update({ days: option })}
                                    aria-pressed={active}
                                    className={cn(
                                        'min-h-11 min-w-14 rounded-full border-2 px-4 text-sm font-bold transition-colors',
                                        active
                                            ? 'border-site-accent bg-site-accent text-site-on-accent'
                                            : 'border-site-muted/30 text-site-text hover:border-site-accent/50',
                                    )}
                                >
                                    {option} days
                                </button>
                            );
                        })}
                    </div>
                </div>
            )}

            <div className="mt-5 grid gap-1.5">
                <Label htmlFor="order-start-date" className="text-sm font-semibold">
                    {state.type === 'subscription'
                        ? 'Start date'
                        : 'Delivery date'}
                </Label>
                <Input
                    id="order-start-date"
                    ref={startDateInputRef}
                    type="date"
                    value={state.startDate}
                    min={suggestStart}
                    onClick={(event) => {
                        // Clicking anywhere in the field opens the native
                        // date picker (not just the small calendar icon).
                        try {
                            event.currentTarget.showPicker();
                        } catch {
                            // Browsers without showPicker() — the field is
                            // still fully typeable.
                        }
                    }}
                    onChange={(event) =>
                        update({
                            startDate:
                                event.target.value === ''
                                    ? suggestStart
                                    : event.target.value,
                        })
                    }
                    className="h-11 max-w-48 rounded-xl border-site-muted/30 bg-site-bg text-base md:text-base"
                />
                <InputError message={error} className={FIELD_ERROR_CLASS} />
                <p className="text-sm text-site-muted">
                    Orders placed after {formatCutoffTime(cutoffTime)} start the
                    day after next. Closed kitchen days are skipped
                    automatically.
                </p>
            </div>
        </div>
    );
}

/** Step 3: meals (lunch/dinner/both) + the calorie target in calorie mode. */
function StepMeals({
    state,
    update,
    tierOptions,
    calorie,
    error,
}: StepProps & {
    tierOptions: OrderTier[];
    calorie: boolean;
    error?: string;
}) {
    return (
        <div>
            <h2 className="font-site-display text-xl font-bold text-site-text">
                Which meals?
            </h2>

            <div className="mt-4 grid gap-3 sm:grid-cols-3">
                {MEAL_CHOICES.map((choice) => {
                    const active = state.meals === choice.value;

                    return (
                        <button
                            key={choice.value}
                            type="button"
                            onClick={() => update({ meals: choice.value })}
                            aria-pressed={active}
                            className={cn(
                                'min-h-16 rounded-2xl border-2 p-4 text-left transition-colors',
                                active
                                    ? 'border-site-accent bg-site-accent/10'
                                    : 'border-site-muted/20 hover:border-site-accent/50',
                            )}
                        >
                            <span className="block font-bold text-site-text">
                                {choice.label}
                            </span>
                            <span className="block text-sm text-site-muted">
                                {choice.hint}
                            </span>
                        </button>
                    );
                })}
            </div>

            {calorie && (
                <div className="mt-6 border-t border-site-muted/20 pt-5">
                    <h3 className="font-bold text-site-text">
                        Daily calorie target
                    </h3>
                    <p className="mt-1 text-sm text-site-muted">
                        For guidance only — this is not medical advice. We
                        suggest meals close to the target for each meal slot.
                    </p>

                    {tierOptions.length === 0 ? (
                        <p className="mt-3 rounded-2xl border border-dashed border-site-muted/40 p-4 text-sm text-site-muted">
                            No calorie targets are configured for this meal
                            selection yet — please pick a different meal.
                        </p>
                    ) : (
                        <div className="mt-3 flex flex-wrap gap-2">
                            {tierOptions.map((option) => {
                                const active = state.tierId === option.id;

                                return (
                                    <button
                                        key={option.id}
                                        type="button"
                                        onClick={() =>
                                            update({ tierId: option.id })
                                        }
                                        aria-pressed={active}
                                        className={cn(
                                            'min-h-11 rounded-full border-2 px-4 text-sm font-bold transition-colors',
                                            active
                                                ? 'border-site-accent bg-site-accent text-site-on-accent'
                                                : 'border-site-muted/30 text-site-text hover:border-site-accent/50',
                                        )}
                                    >
                                        {option.label}
                                        {option.protein_target !== null && (
                                            <span className="ml-1.5 font-normal opacity-80">
                                                · {option.protein_target}g
                                                protein
                                            </span>
                                        )}
                                    </button>
                                );
                            })}
                        </div>
                    )}
                </div>
            )}

            <InputError message={error} className={FIELD_ERROR_CLASS} />
        </div>
    );
}

/**
 * Step 4: food selection with ONE tab per delivery day. Inside a day, the
 * day's meal slots sit side by side (Lunch | Dinner columns, stacked on
 * mobile), so a two-meals-a-day plan is one screen per day — never one tab
 * per day AND meal.
 */
function StepFood({
    state,
    dates,
    activeDate,
    activeIndex,
    onSelectTab,
    dishes,
    tier,
    dayTotals,
    onChoose,
    onSwap,
    onCopyDay,
    onRepeatWeek,
    onAutoFill,
    pickerSlot,
    onPickerOpen,
}: {
    state: WizardState;
    dates: string[];
    activeDate: string | null;
    activeIndex: number;
    onSelectTab: (index: number) => void;
    dishes: OrderDish[];
    tier: OrderTier | null;
    dayTotals: { calories: number; protein: number } | null;
    onChoose: (date: string, slot: MealSlotValue, dishId: number) => void;
    onSwap: (date: string, slot: MealSlotValue) => void;
    onCopyDay: () => void;
    onRepeatWeek: () => void;
    onAutoFill: () => void;
    pickerSlot: SlotTab | null;
    onPickerOpen: (slot: SlotTab | null) => void;
}) {
    const daySlots = slotsOf(state.meals);

    const slotTarget =
        tier !== null ? perSlotTarget(tier, state.meals) : null;

    // Memoized so the picker's dish list keeps a stable identity while the
    // same slot is open — the picker restarts its scroll pagination when
    // this list (or the active slot) changes, not on every parent render.
    const pickerDishes = useMemo(
        () =>
            pickerSlot !== null ? dishesForSlot(dishes, pickerSlot.slot) : [],
        [dishes, pickerSlot],
    );

    return (
        <div>
            <h2 className="font-site-display text-xl font-bold text-site-text">
                Choose your food
            </h2>
            <p className="mt-1 text-sm text-site-muted">
                One tab per delivery day
                {daySlots.length > 1
                    ? ' — pick a lunch and a dinner for each day.'
                    : '.'}
            </p>

            {/* Day tabs: one per delivery date, swipeable. */}
            <div
                role="tablist"
                aria-label="Delivery day tabs"
                className="-mx-1 mt-4 flex snap-x gap-2 overflow-x-auto px-1 pb-2"
            >
                {dates.length === 0 && (
                    <p className="py-3 text-sm text-site-muted">
                        Working out your delivery schedule…
                    </p>
                )}
                {dates.map((date, index) => {
                    const active = index === activeIndex;
                    const filled = dayIsFilled(
                        state.selections,
                        date,
                        state.meals,
                    );

                    return (
                        <button
                            key={date}
                            type="button"
                            role="tab"
                            id={`order-day-tab-${index}`}
                            aria-selected={active}
                            aria-controls="order-day-panel"
                            onClick={() => onSelectTab(index)}
                            className={cn(
                                'min-h-11 shrink-0 snap-start rounded-full border-2 px-4 text-sm font-bold whitespace-nowrap transition-colors',
                                active
                                    ? 'border-site-accent bg-site-accent text-site-on-accent'
                                    : 'border-site-muted/30 text-site-text hover:border-site-accent/50',
                            )}
                        >
                            {formatDayLabel(date)}
                            {!filled && (
                                <span
                                    aria-hidden="true"
                                    className="ml-1.5 inline-block size-2 rounded-full bg-amber-400 align-middle"
                                />
                            )}
                        </button>
                    );
                })}
            </div>

            {/* Quick-fill tools; "copy this day" copies BOTH slots of the day. */}
            <div className="mt-2 flex flex-wrap items-center gap-2">
                <Button
                    type="button"
                    variant="outline"
                    onClick={onCopyDay}
                    disabled={activeDate === null}
                    className="min-h-11 rounded-full border-site-muted/30 bg-transparent text-site-text hover:border-site-accent hover:bg-site-accent/10"
                >
                    <Copy className="size-4" aria-hidden="true" />
                    Copy this day to all days
                </Button>
                <Button
                    type="button"
                    variant="outline"
                    onClick={onRepeatWeek}
                    className="min-h-11 rounded-full border-site-muted/30 bg-transparent text-site-text hover:border-site-accent hover:bg-site-accent/10"
                >
                    <RefreshCw className="size-4" aria-hidden="true" />
                    Repeat week
                </Button>
                <Button
                    type="button"
                    variant="outline"
                    onClick={onAutoFill}
                    className="min-h-11 rounded-full border-site-muted/30 bg-transparent text-site-text hover:border-site-accent hover:bg-site-accent/10"
                >
                    <Sparkles className="size-4" aria-hidden="true" />
                    Auto-fill for me
                </Button>
            </div>

            {state.mode === 'calorie' && slotTarget !== null && (
                <p className="mt-3 text-sm text-site-muted">
                    Target per meal:{' '}
                    <span className="font-bold text-site-text">
                        {Math.round(slotTarget)} kcal
                    </span>
                </p>
            )}

            {dayTotals !== null && (
                <p className="mt-1 text-sm text-site-muted">
                    {formatDayLabel(activeDate ?? '')} totals:{' '}
                    <span className="font-bold text-site-text">
                        {dayTotals.calories} kcal
                    </span>{' '}
                    · {dayTotals.protein}g protein
                </p>
            )}

            {/* The day's meal selections, side by side when meals = both. */}
            {activeDate !== null && (
                <div
                    id="order-day-panel"
                    role="tabpanel"
                    aria-labelledby={`order-day-tab-${activeIndex}`}
                    className={cn(
                        'mt-4 grid gap-4',
                        daySlots.length > 1 && 'md:grid-cols-2',
                    )}
                >
                    {daySlots.map((slot) => (
                        <MealColumn
                            key={slot}
                            date={activeDate}
                            slot={slot}
                            dish={
                                dishes.find(
                                    (candidate) =>
                                        candidate.id ===
                                        state.selections[activeDate]?.[slot],
                                ) ?? null
                            }
                            mode={state.mode}
                            target={slotTarget}
                            onChoose={(dishId) =>
                                onChoose(activeDate, slot, dishId)
                            }
                            onSwap={() => onSwap(activeDate, slot)}
                            onPickerOpen={onPickerOpen}
                        />
                    ))}
                </div>
            )}

            <DishPicker
                open={pickerSlot !== null}
                onOpenChange={(open) => {
                    if (!open) {
                        onPickerOpen(null);
                    }
                }}
                dishes={pickerDishes}
                mode={state.mode}
                target={slotTarget}
                title={
                    pickerSlot === null
                        ? 'Choose a dish'
                        : `${formatDayLabel(pickerSlot.date)} · ${pickerSlot.slot === 'lunch' ? 'Lunch' : 'Dinner'}`
                }
                selectedId={
                    pickerSlot !== null
                        ? (state.selections[pickerSlot.date]?.[
                              pickerSlot.slot
                          ] ?? null)
                        : null
                }
                onSelect={(dishId) => {
                    if (pickerSlot !== null) {
                        onChoose(pickerSlot.date, pickerSlot.slot, dishId);
                    }
                }}
            />

            <p className="mt-4 text-sm text-site-muted">
                Meals still empty:{' '}
                <span className="font-bold text-site-text">
                    {countEmptySlots(state.selections, dates, state.meals)}
                </span>
                . Unfilled slots are highlighted with a dot on the tabs above.
            </p>
        </div>
    );
}

/** One meal slot inside a day tab: its current dish + picker trigger. */
function MealColumn({
    date,
    slot,
    dish,
    mode,
    target,
    onChoose,
    onSwap,
    onPickerOpen,
}: {
    date: string;
    slot: MealSlotValue;
    dish: OrderDish | null;
    mode: OrderModeValue;
    target: number | null;
    onChoose: (dishId: number) => void;
    onSwap: () => void;
    onPickerOpen: (slot: SlotTab) => void;
}) {
    return (
        <div className="rounded-2xl border border-site-muted/20 p-4">
            <div className="flex items-center justify-between gap-2">
                <p className="text-xs font-bold tracking-wide text-site-muted uppercase">
                    {slot === 'lunch' ? 'Lunch' : 'Dinner'}
                </p>
                {mode === 'calorie' && target !== null && (
                    <p className="text-xs font-semibold text-site-muted">
                        ≈ {Math.round(target)} kcal
                    </p>
                )}
            </div>

            {dish !== null ? (
                <div className="mt-3 flex items-center gap-3">
                    <DishImage dish={dish} className="size-16 shrink-0" />
                    <div className="min-w-0 flex-1">
                        <p className="truncate font-bold text-site-text">
                            {dish.name}
                        </p>
                        <p className="text-sm text-site-muted">
                            {dish.price_label} · {dish.calories} kcal ·{' '}
                            {dish.protein}g protein
                        </p>
                    </div>
                </div>
            ) : (
                <p className="mt-3 rounded-xl border border-dashed border-site-muted/40 p-3 text-sm text-site-muted">
                    No dish chosen for this meal yet.
                </p>
            )}

            <div className="mt-3 flex flex-wrap gap-2">
                <Button
                    type="button"
                    onClick={() => onPickerOpen({ date, slot })}
                    className="min-h-11 rounded-full bg-site-accent text-site-on-accent hover:bg-site-accent-strong"
                >
                    {dish === null ? 'Choose a dish' : 'Change dish'}
                </Button>

                {mode === 'calorie' && target !== null && (
                    <Button
                        type="button"
                        variant="outline"
                        onClick={onSwap}
                        className="min-h-11 rounded-full border-site-muted/30 bg-transparent text-site-text hover:border-site-accent hover:bg-site-accent/10"
                    >
                        Swap (±25%)
                    </Button>
                )}
            </div>
        </div>
    );
}

/** Step 5: contact details, delivery area and time window. */
function StepDetails({
    state,
    updateContact,
    update,
    areas,
    deliveryWindows,
    errors,
}: {
    state: WizardState;
    updateContact: (patch: Partial<WizardState['contact']>) => void;
    update: (patch: Partial<WizardState>) => void;
    areas: OrderArea[];
    deliveryWindows: string[];
    errors: OrderErrors;
}) {
    // The dropdowns render in a portal outside the themed wrapper, so they
    // carry the site's CSS variables themselves (see SelectContent below).
    const site = useSite();

    return (
        <div>
            <h2 className="font-site-display text-xl font-bold text-site-text">
                Delivery details
            </h2>

            <div className="mt-4 grid gap-4">
                <div className="grid gap-1.5">
                    <Label htmlFor="order-contact-name">Full name</Label>
                    <Input
                        id="order-contact-name"
                        type="text"
                        value={state.contact.contactName}
                        autoComplete="name"
                        onChange={(event) =>
                            updateContact({ contactName: event.target.value })
                        }
                        className="h-11 rounded-xl text-base md:text-base"
                    />
                    <InputError
                        message={errors.contact_name}
                        className={FIELD_ERROR_CLASS}
                    />
                </div>

                <div className="grid gap-1.5">
                    <Label htmlFor="order-phone">Phone</Label>
                    <Input
                        id="order-phone"
                        type="tel"
                        inputMode="tel"
                        autoComplete="tel"
                        value={state.contact.phone}
                        placeholder="+63 917 000 0000"
                        onChange={(event) =>
                            updateContact({ phone: event.target.value })
                        }
                        className="h-11 rounded-xl text-base md:text-base"
                    />
                    <InputError
                        message={errors.phone}
                        className={FIELD_ERROR_CLASS}
                    />
                </div>

                <div className="grid gap-1.5">
                    <Label htmlFor="order-address">Delivery address</Label>
                    <Input
                        id="order-address"
                        type="text"
                        inputMode="text"
                        autoComplete="street-address"
                        value={state.contact.address}
                        placeholder="House / unit, street, barangay, city"
                        onChange={(event) =>
                            updateContact({ address: event.target.value })
                        }
                        className="h-11 rounded-xl text-base md:text-base"
                    />
                    <InputError
                        message={errors.address}
                        className={FIELD_ERROR_CLASS}
                    />
                </div>

                <div className="grid gap-1.5">
                    <Label htmlFor="order-landmark">
                        Landmark{' '}
                        <span className="font-normal text-site-muted">
                            (optional)
                        </span>
                    </Label>
                    <Input
                        id="order-landmark"
                        type="text"
                        value={state.contact.landmark}
                        placeholder="Blue gate across the chapel"
                        onChange={(event) =>
                            updateContact({ landmark: event.target.value })
                        }
                        className="h-11 rounded-xl text-base md:text-base"
                    />
                    <InputError
                        message={errors.landmark}
                        className={FIELD_ERROR_CLASS}
                    />
                </div>

                <div className="grid gap-3 sm:grid-cols-2">
                    <div className="grid gap-1.5">
                        <Label htmlFor="order-area">Delivery area</Label>
                        <Select
                            value={
                                state.areaId === null
                                    ? 'outside'
                                    : String(state.areaId)
                            }
                            onValueChange={(value) =>
                                update({
                                    areaId: value === 'outside' ? null : Number(value),
                                })
                            }
                        >
                            <SelectTrigger
                                id="order-area"
                                className="h-11 w-full rounded-xl border-site-muted/30 text-base"
                            >
                                <SelectValue placeholder="Choose an area" />
                            </SelectTrigger>
                            <SelectContent
                                style={siteStyleVars(site)}
                                className="border-site-muted/20 bg-site-bg text-site-text"
                            >
                                {areas.map((area) => (
                                    <SelectItem key={area.id} value={String(area.id)}>
                                        {area.name}
                                        {area.province !== null
                                            ? `, ${area.province}`
                                            : ''}{' '}
                                        — {area.fee_label}
                                    </SelectItem>
                                ))}
                                <SelectItem value="outside">
                                    Outside listed areas
                                </SelectItem>
                            </SelectContent>
                        </Select>
                        <InputError
                            message={errors.delivery_area_id}
                            className={FIELD_ERROR_CLASS}
                        />
                    </div>

                    <div className="grid gap-1.5">
                        <Label htmlFor="order-window">
                            Delivery window{' '}
                            <span className="font-normal text-site-muted">
                                (optional)
                            </span>
                        </Label>
                        <Select
                            value={
                                state.contact.deliveryWindow === ''
                                    ? 'any'
                                    : state.contact.deliveryWindow
                            }
                            onValueChange={(value) =>
                                updateContact({
                                    deliveryWindow: value === 'any' ? '' : value,
                                })
                            }
                        >
                            <SelectTrigger
                                id="order-window"
                                className="h-11 w-full rounded-xl border-site-muted/30 text-base"
                            >
                                <SelectValue placeholder="Any time" />
                            </SelectTrigger>
                            <SelectContent
                                style={siteStyleVars(site)}
                                className="border-site-muted/20 bg-site-bg text-site-text"
                            >
                                <SelectItem value="any">Any time</SelectItem>
                                {deliveryWindows.map((window) => (
                                    <SelectItem key={window} value={window}>
                                        {window}
                                    </SelectItem>
                                ))}
                            </SelectContent>
                        </Select>
                        <InputError
                            message={errors.delivery_window}
                            className={FIELD_ERROR_CLASS}
                        />
                    </div>
                </div>

                <div className="grid gap-1.5">
                    <Label htmlFor="order-notes">
                        Notes{' '}
                        <span className="font-normal text-site-muted">
                            (optional)
                        </span>
                    </Label>
                    <textarea
                        id="order-notes"
                        rows={3}
                        value={state.contact.notes}
                        placeholder="Gate codes, timings, anything we should know"
                        onChange={(event) =>
                            updateContact({ notes: event.target.value })
                        }
                        className="border-input placeholder:text-muted-foreground flex w-full rounded-xl border bg-transparent px-3 py-2 text-base shadow-xs outline-none md:text-base"
                    />
                    <InputError
                        message={errors.notes}
                        className={FIELD_ERROR_CLASS}
                    />
                </div>

                <div className="grid gap-1.5">
                    <Label htmlFor="order-allergies">
                        Allergies{' '}
                        <span className="font-normal text-site-muted">
                            (optional)
                        </span>
                    </Label>
                    <Input
                        id="order-allergies"
                        type="text"
                        value={state.contact.allergies}
                        placeholder="Peanuts, shellfish…"
                        onChange={(event) =>
                            updateContact({ allergies: event.target.value })
                        }
                        className="h-11 rounded-xl text-base md:text-base"
                    />
                    <InputError
                        message={errors.allergies}
                        className={FIELD_ERROR_CLASS}
                    />
                </div>
            </div>
        </div>
    );
}

/** Step 6: review — day-by-day summary, promo code row, live totals. */
function StepReview({
    state,
    dates,
    dishes,
    breakdown,
    loading,
    areas,
    promo,
    promoApplied,
    promoChecking,
    onPromoInput,
    onApplyPromo,
    onRemovePromo,
    promoError,
}: {
    state: WizardState;
    dates: string[];
    dishes: OrderDish[];
    breakdown: PreviewResponse['breakdown'] | null;
    loading: boolean;
    areas: OrderArea[];
    promo: string;
    promoApplied: boolean;
    promoChecking: boolean;
    onPromoInput: (promo: string) => void;
    onApplyPromo: () => void;
    onRemovePromo: () => void;
    promoError?: string;
}) {
    return (
        <div>
            <h2 className="font-site-display text-xl font-bold text-site-text">
                Review your order
            </h2>

            <ol className="mt-4 space-y-3">
                {dates.map((date) => (
                    <li
                        key={date}
                        className="rounded-2xl border border-site-muted/20 p-3"
                    >
                        <p className="text-sm font-bold text-site-text">
                            {formatDayLabel(date)}
                        </p>
                        <ul className="mt-2 space-y-1.5">
                            {slotsOf(state.meals).map((slot) => {
                                const dish = dishes.find(
                                    (candidate) =>
                                        candidate.id ===
                                        state.selections[date]?.[slot],
                                );

                                return (
                                    <li
                                        key={slot}
                                        className="flex items-center justify-between gap-2 text-sm"
                                    >
                                        <span className="text-site-muted">
                                            {slot === 'lunch'
                                                ? 'Lunch'
                                                : 'Dinner'}
                                        </span>
                                        <span className="min-w-0 flex-1 truncate text-right font-semibold text-site-text">
                                            {dish?.name ?? '—'}
                                        </span>
                                        <span className="shrink-0 text-site-muted">
                                            {dish?.price_label ?? ''}
                                        </span>
                                    </li>
                                );
                            })}
                        </ul>
                    </li>
                ))}
            </ol>

            {/* Promo code: a separate Apply control, field-level errors. */}
            <div className="mt-5 border-t border-site-muted/20 pt-4">
                {promoApplied ? (
                    <div className="flex flex-wrap items-center justify-between gap-2 rounded-2xl bg-site-cream p-3">
                        <p className="text-sm font-semibold text-site-text">
                            Promo{' '}
                            <span className="uppercase">
                                {state.promoApplied}
                            </span>{' '}
                            applied
                        </p>
                        <button
                            type="button"
                            onClick={onRemovePromo}
                            className="min-h-11 rounded-full border border-site-muted/40 px-4 text-xs font-bold text-site-text transition-colors hover:border-site-accent hover:text-site-accent"
                        >
                            Remove
                        </button>
                    </div>
                ) : (
                    <div className="grid gap-1.5">
                        <Label
                            htmlFor="order-promo"
                            className="text-sm font-semibold"
                        >
                            Promo code{' '}
                            <span className="font-normal text-site-muted">
                                (optional)
                            </span>
                        </Label>
                        <div className="flex gap-2">
                            <Input
                                id="order-promo"
                                type="text"
                                value={promo}
                                autoCapitalize="characters"
                                placeholder="Promo code"
                                aria-invalid={promoError !== undefined}
                                onChange={(event) =>
                                    onPromoInput(event.target.value)
                                }
                                onKeyDown={(event) => {
                                    if (event.key === 'Enter') {
                                        event.preventDefault();
                                        onApplyPromo();
                                    }
                                }}
                                className="h-11 min-w-0 flex-1 rounded-xl text-base uppercase md:text-base"
                            />
                            <Button
                                type="button"
                                onClick={onApplyPromo}
                                disabled={promoChecking}
                                className="min-h-11 shrink-0 rounded-full bg-site-accent px-5 text-site-on-accent hover:bg-site-accent-strong"
                            >
                                {promoChecking && (
                                    <Loader2
                                        className="size-4 animate-spin"
                                        aria-hidden="true"
                                    />
                                )}
                                Apply
                            </Button>
                        </div>
                        <InputError
                            message={promoError}
                            className={cn('mt-0.5', FIELD_ERROR_CLASS)}
                        />
                    </div>
                )}
            </div>

            <dl className="mt-5 space-y-2 border-t border-site-muted/20 pt-4 text-sm">
                <div className="flex items-center justify-between gap-2">
                    <dt className="text-site-muted">Subtotal</dt>
                    <dd className="font-semibold text-site-text">
                        {loading ? (
                            <span className="inline-block h-4 w-20 animate-pulse rounded bg-site-cream" />
                        ) : (
                            breakdown !== null && formatPeso(breakdown.subtotal)
                        )}
                    </dd>
                </div>
                <div className="flex items-center justify-between gap-2">
                    <dt className="text-site-muted">Delivery fee</dt>
                    <dd className="font-semibold text-site-text">
                        {loading ? (
                            <span className="inline-block h-4 w-20 animate-pulse rounded bg-site-cream" />
                        ) : (
                            breakdown !== null &&
                            formatPeso(breakdown.deliveryFee)
                        )}
                    </dd>
                </div>
                {breakdown !== null && breakdown.discount > 0 && (
                    <div className="flex items-center justify-between gap-2">
                        <dt className="text-site-muted">Discount</dt>
                        <dd className={DISCOUNT_CLASS}>
                            −{formatPeso(breakdown.discount)}
                        </dd>
                    </div>
                )}
                <div className="flex items-center justify-between gap-2 border-t border-site-muted/20 pt-2">
                    <dt className="font-bold text-site-text">Total</dt>
                    <dd className="text-lg font-extrabold text-site-accent">
                        {loading ? (
                            <span className="inline-block h-5 w-24 animate-pulse rounded bg-site-cream" />
                        ) : (
                            breakdown !== null && formatPeso(breakdown.total)
                        )}
                    </dd>
                </div>
            </dl>

            <p className="mt-3 text-xs text-site-muted">
                All prices are calculated on the server — the numbers here are
                what you will be charged.{' '}
                {areas.length > 0 && state.areaId === null
                    ? 'No delivery area chosen yet, so the outside-zone fee applies.'
                    : ''}
            </p>
        </div>
    );
}

/** Step 7: payment method + proof-of-payment upload for GCash/bank. */
function StepPayment({
    state,
    update,
    breakdown,
    proofPreview,
    proofName,
    onProof,
    error,
}: StepProps & {
    breakdown: PreviewResponse['breakdown'] | null;
    proofPreview: string | null;
    proofName: string | null;
    onProof: (file: File | null) => void;
    error?: string;
}) {
    return (
        <div>
            <h2 className="font-site-display text-xl font-bold text-site-text">
                Payment
            </h2>

            {breakdown !== null && (
                <p className="mt-1 text-sm text-site-muted">
                    Amount due:{' '}
                    <span className="text-lg font-extrabold text-site-accent">
                        {formatPeso(breakdown.total)}
                    </span>
                </p>
            )}

            <div className="mt-4 grid gap-3">
                {PAYMENT_OPTIONS.map((option) => {
                    const active = state.paymentMethod === option.value;

                    return (
                        <button
                            key={option.value}
                            type="button"
                            onClick={() => update({ paymentMethod: option.value })}
                            aria-pressed={active}
                            className={cn(
                                'flex min-h-16 items-center gap-3 rounded-2xl border-2 p-4 text-left transition-colors',
                                active
                                    ? 'border-site-accent bg-site-accent/10'
                                    : 'border-site-muted/20 hover:border-site-accent/50',
                            )}
                        >
                            <option.icon
                                className={cn(
                                    'size-6 shrink-0',
                                    active
                                        ? 'text-site-accent'
                                        : 'text-site-muted',
                                )}
                                aria-hidden="true"
                            />
                            <span className="flex-1">
                                <span className="block font-bold text-site-text">
                                    {option.label}
                                </span>
                                <span className="block text-sm text-site-muted">
                                    {option.hint}
                                </span>
                            </span>
                            {active && (
                                <CheckCircle2
                                    className="size-5 text-site-accent"
                                    aria-hidden="true"
                                />
                            )}
                        </button>
                    );
                })}
            </div>

            {state.paymentMethod !== '' &&
                state.paymentMethod !== 'cod' && (
                    <div className="mt-5 rounded-2xl border border-site-muted/20 p-4">
                        <Label
                            htmlFor="order-proof"
                            className="text-sm font-semibold"
                        >
                            Proof of payment
                        </Label>
                        <p className="mt-1 text-sm text-site-muted">
                            Take a photo of your receipt or pick one from your
                            gallery. JPG, PNG or WebP, up to 4&nbsp;MB.
                        </p>

                        <input
                            id="order-proof"
                            type="file"
                            name="proof"
                            accept="image/*"
                            capture="environment"
                            onChange={(event) =>
                                onProof(
                                    event.target.files?.[0] ?? null,
                                )
                            }
                            className="mt-3 block w-full rounded-xl border border-site-muted/30 bg-site-bg p-2.5 text-sm text-site-text file:mr-3 file:rounded-full file:border-0 file:bg-site-accent file:px-4 file:py-2 file:text-sm file:font-bold file:text-site-on-accent"
                        />

                        {proofPreview !== null && (
                            <div className="mt-3 flex items-center gap-3">
                                <img
                                    src={proofPreview}
                                    alt="Proof of payment preview"
                                    className="size-20 rounded-xl object-cover"
                                />
                                <p className="min-w-0 flex-1 truncate text-sm text-site-muted">
                                    {proofName}
                                </p>
                            </div>
                        )}

                        <p className="mt-3 text-sm text-site-muted">
                            We confirm payments within a few hours — your order
                            starts as soon as it is confirmed.
                        </p>
                    </div>
                )}

            {state.paymentMethod === 'cod' && (
                <p className="mt-4 rounded-2xl bg-site-accent/10 p-4 text-sm text-site-accent">
                    Pay in cash to our rider when your first delivery arrives.
                    Please have the exact amount ready if possible.
                </p>
            )}

            <InputError message={error} className={FIELD_ERROR_CLASS} />
        </div>
    );
}
