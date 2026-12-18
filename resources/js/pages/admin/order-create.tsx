import { Head, router, usePage } from '@inertiajs/react';
import {
    Banknote,
    Check,
    ChevronLeft,
    ClipboardList,
    Copy,
    Loader2,
    RefreshCw,
    Truck,
    UserRound,
    Wallet,
} from 'lucide-react';
import { useEffect, useMemo, useRef, useState } from 'react';
import type { AdminOrderCustomer } from '@/components/admin/customer-types';
import DishPickerSheet from '@/components/admin/dish-picker-sheet';
import type {
    MealSelectionValue,
    MealSlotValue,
    OrderArea,
    OrderDish,
    OrderTypeValue,
    PaymentMethodValue,
    PreviewResponse,
    SelectionMap,
} from '@/components/public/order/types';
import {
    autoFillPlan,
    dishesForSlot,
    formatDayLabel,
    formatPeso,
    slotsOf,
    withSlotDish,
} from '@/components/public/order/types';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { cn } from '@/lib/utils';

type StorefrontOption = {
    value: string;
    label: string;
    order_style: string;
};

type Props = {
    customers: AdminOrderCustomer[];
    dishes: OrderDish[];
    tiers: Record<'lunch' | 'dinner' | 'both', Array<{ id: number; label: string; calories: number; protein_target: number | null }>>;
    areas: Record<string, OrderArea[]>;
    deliveryWindows: Record<string, string[]>;
    subscriptionDayOptions: Record<string, number[]>;
    cutoffTimes: Record<string, string>;
    storefronts: StorefrontOption[];
    suggestStart: string;
};

/**
 * The storefront payment choices plus the walk-in "cash" method only
 * the admin wizard offers (stored as the PaymentMethod::Cash enum case
 * server-side).
 */
type AdminPaymentMethodValue = PaymentMethodValue | 'cash';

type WizardState = {
    step: number;
    storefront: string;
    customerId: number | null;
    type: OrderTypeValue;
    days: number;
    startDate: string;
    meals: MealSelectionValue;
    areaId: number | null;
    selections: SelectionMap;
    contact: {
        contactName: string;
        phone: string;
        address: string;
        landmark: string;
        deliveryWindow: string;
        notes: string;
        allergies: string;
    };
    promo: string;
    promoApplied: string;
    paymentMethod: AdminPaymentMethodValue | '';
    alreadyPaid: boolean;
};

const STEPS = [
    'Customer',
    'Schedule',
    'Meals',
    'Food',
    'Details',
    'Review',
    'Payment',
] as const;

const PAYMENT_CHOICES: Array<{ value: AdminPaymentMethodValue; label: string; hint: string }> = [
    { value: 'cod', label: 'Cash on Delivery', hint: 'Customer pays the courier on delivery.' },
    { value: 'cash', label: 'Cash (paid at counter)', hint: 'Walk-in or counter order — marks the payment taken.' },
    { value: 'gcash', label: 'GCash', hint: 'Proof of payment confirmed later.' },
    { value: 'bank_transfer', label: 'Bank Transfer', hint: 'Proof of payment confirmed later.' },
];

const MEAL_CHOICES: Array<{ value: MealSelectionValue; label: string; hint: string }> = [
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
 * Opens the native date picker of a date input when the browser
 * supports showPicker() — older browsers without it simply keep the
 * focused field.
 */
function showNativeDatePicker(input: HTMLInputElement | null): void {
    if (input === null || typeof input.showPicker !== 'function') {
        return;
    }

    try {
        input.showPicker();
    } catch {
        // Some browsers refuse the picker outside a user gesture; the
        // field is already focused, so nothing else is needed.
    }
}

/** Formats an ISO date (2026-12-18) as "Dec 18, 2026". */
function formatDay(iso: string): string {
    return new Date(`${iso}T00:00:00`).toLocaleDateString('en-PH', {
        month: 'short',
        day: 'numeric',
        year: 'numeric',
    });
}

const PANEL =
    'rounded-2xl border border-slate-200 bg-white p-5 shadow-sm dark:border-slate-800 dark:bg-slate-900 md:p-6';

/**
 * Admin order creation on behalf of a customer: a compact wizard with the
 * same per-day dish selection and server-priced review as the storefront
 * checkout. Every price and date on this page comes from the
 * /admin/orders/preview endpoint — the client never computes its own.
 */
export default function AdminOrderCreate(props: Props) {
    const errors = usePage<{ errors: Record<string, string> }>().props.errors;

    const firstStorefront = props.storefronts[0]?.value ?? 'onyx';

    const [state, setState] = useState<WizardState>({
        step: 0,
        storefront: firstStorefront,
        customerId: null,
        type: 'single',
        days: props.subscriptionDayOptions[firstStorefront]?.[0] ?? 7,
        startDate: props.suggestStart,
        meals: 'lunch',
        areaId: null,
        selections: {},
        contact: {
            contactName: '',
            phone: '',
            address: '',
            landmark: '',
            deliveryWindow: '',
            notes: '',
            allergies: '',
        },
        promo: '',
        promoApplied: '',
        paymentMethod: '',
        alreadyPaid: false,
    });

    const [preview, setPreview] = useState<PreviewResponse | null>(null);
    const [previewLoading, setPreviewLoading] = useState(false);
    const [promoFieldError, setPromoFieldError] = useState<string | undefined>(undefined);
    const [promoChecking, setPromoChecking] = useState(false);
    const [submitting, setSubmitting] = useState(false);
    const [pickerSlot, setPickerSlot] = useState<{ date: string; slot: MealSlotValue } | null>(null);
    const [customerQuery, setCustomerQuery] = useState('');
    const previewAbortRef = useRef<AbortController | null>(null);
    const prefillRef = useRef<number | null>(null);
    const startDateInputRef = useRef<HTMLInputElement | null>(null);

    const update = (patch: Partial<WizardState>) => setState((current) => ({ ...current, ...patch }));

    const areas = props.areas[state.storefront] ?? [];
    const deliveryWindows = props.deliveryWindows[state.storefront] ?? [];
    const dayOptions = props.subscriptionDayOptions[state.storefront] ?? [5, 7, 14, 30];
    const cutoff = props.cutoffTimes[state.storefront] ?? '17:00';

    const deliveryDates = preview?.deliveryDates ?? [];
    const slotsPerDay = slotsOf(state.meals).length;
    const missingSlots = preview?.missingSlots ?? null;
    const breakdown = preview?.breakdown ?? null;

    const selectedCustomer = useMemo(
        () =>
            state.customerId === null
                ? null
                : (props.customers.find((option) => option.id === state.customerId) ?? null),
        [props.customers, state.customerId],
    );

    // ---- prefill details from the chosen customer's profile ----
    useEffect(() => {
        if (selectedCustomer === null || prefillRef.current === selectedCustomer.id) {
            return;
        }

        prefillRef.current = selectedCustomer.id;

        const areaStillValid =
            selectedCustomer.delivery_area_id !== null &&
            areas.some((area) => area.id === selectedCustomer.delivery_area_id);

        setState((current) => ({
            ...current,
            areaId: areaStillValid ? selectedCustomer.delivery_area_id : current.areaId,
            contact: {
                ...current.contact,
                contactName: selectedCustomer.name,
                phone: selectedCustomer.phone,
                address: selectedCustomer.address,
                landmark: selectedCustomer.landmark,
                deliveryWindow:
                    selectedCustomer.delivery_window !== '' &&
                    deliveryWindows.includes(selectedCustomer.delivery_window)
                        ? selectedCustomer.delivery_window
                        : current.contact.deliveryWindow,
                allergies: selectedCustomer.allergies,
            },
        }));
        // Areas/windows change with the storefront, which may invalidate
        // the prefill; the ref keeps this from fighting manual edits.
    }, [selectedCustomer, areas, deliveryWindows]);

    // ---- storefront switch: reset the schedule-dependent state ----
    useEffect(() => {
        setState((current) => ({
            ...current,
            days: props.subscriptionDayOptions[current.storefront]?.[0] ?? current.days,
            areaId: null,
            selections: {},
        }));
    }, [state.storefront, props.subscriptionDayOptions]);

    // ---- live preview (debounced) ----
    useEffect(() => {
        const controller = new AbortController();
        previewAbortRef.current = controller;

        const id = window.setTimeout(() => {
            void (async () => {
                setPreviewLoading(true);

                try {
                    const token = readXsrfToken();

                    const response = await fetch('/admin/orders/preview', {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/json',
                            Accept: 'application/json',
                            'X-Requested-With': 'XMLHttpRequest',
                            ...(token === null ? {} : { 'X-XSRF-TOKEN': token }),
                        },
                        body: JSON.stringify({
                            storefront: state.storefront,
                            customer_id: state.customerId,
                            type: state.type,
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

                    setPreview((await response.json()) as PreviewResponse);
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
        state.storefront,
        state.customerId,
        state.type,
        state.meals,
        state.days,
        state.startDate,
        state.areaId,
        state.promoApplied,
        state.selections,
    ]);

    // ---- step gating ----
    const canAdvance = (): boolean => {
        switch (state.step) {
            case 0:
                return state.customerId !== null && state.storefront !== '';
            case 1:
                if (state.type === 'single') {
                    return state.startDate >= props.suggestStart;
                }

                return dayOptions.includes(state.days) && state.startDate >= props.suggestStart;
            case 2:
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

        update({ step: clamp(state.step + 1, 0, STEPS.length - 1) });
    };

    const back = () => {
        update({ step: clamp(state.step - 1, 0, STEPS.length - 1) });
    };

    // ---- food step helpers ----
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

    const autoFill = () => {
        setState((current) => ({
            ...current,
            selections: autoFillPlan({
                selections: current.selections,
                deliveryDates,
                meals: current.meals,
                dishes: props.dishes,
                mode: 'menu',
                tier: null,
            }),
        }));
    };

    // ---- promo (review step): explicit Apply, field-level errors ----
    const applyPromo = async () => {
        const code = state.promo.trim();

        if (code === '') {
            setPromoFieldError('Enter a promo code first.');

            return;
        }

        previewAbortRef.current?.abort();

        const controller = new AbortController();
        previewAbortRef.current = controller;
        setPromoChecking(true);
        setPromoFieldError(undefined);

        try {
            const token = readXsrfToken();

            const response = await fetch('/admin/orders/preview', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    Accept: 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                    ...(token === null ? {} : { 'X-XSRF-TOKEN': token }),
                },
                body: JSON.stringify({
                    storefront: state.storefront,
                    customer_id: state.customerId,
                    type: state.type,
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
                setPromoFieldError('Could not check that code right now — please try again.');

                return;
            }

            const data = (await response.json()) as PreviewResponse;

            if (data.promoError !== null && data.promoError !== undefined) {
                setPromoFieldError(data.promoError);

                return;
            }

            setPreview(data);
            update({ promoApplied: code });
        } catch {
            if (!controller.signal.aborted) {
                setPromoFieldError('Could not check that code right now — please try again.');
            }
        } finally {
            setPromoChecking(false);
        }
    };

    const removePromo = () => {
        update({ promoApplied: '' });
        setPromoFieldError(undefined);
    };

    // ---- submit ----
    const canSubmit =
        state.paymentMethod !== '' &&
        state.customerId !== null &&
        missingSlots !== null &&
        missingSlots === 0 &&
        !submitting;

    const submit = () => {
        if (!canSubmit || state.customerId === null) {
            return;
        }

        setSubmitting(true);

        const data = new FormData();
        data.append('customer_id', String(state.customerId));
        data.append('storefront', state.storefront);
        data.append('type', state.type);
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
        if (state.promoApplied.trim() !== '') {
            data.append('promo_code', state.promoApplied.trim());
        }

        for (const [date, slots] of Object.entries(state.selections)) {
            for (const [slot, dishId] of Object.entries(slots)) {
                if (dishId !== undefined) {
                    data.append(`selections[${date}][${slot}]`, String(dishId));
                }
            }
        }

        data.append('payment_method', state.paymentMethod);
        if (state.alreadyPaid) {
            data.append('already_paid', '1');
        }

        router.post('/admin/orders', data, {
            onFinish: () => setSubmitting(false),
        });
    };

    const activeCustomerQuery = customerQuery.trim().toLowerCase();

    const matchingCustomers = useMemo(() => {
        if (activeCustomerQuery === '') {
            return props.customers.slice(0, 8);
        }

        return props.customers
            .filter(
                (option) =>
                    option.name.toLowerCase().includes(activeCustomerQuery) ||
                    option.email.toLowerCase().includes(activeCustomerQuery),
            )
            .slice(0, 8);
    }, [props.customers, activeCustomerQuery]);

    return (
        <>
            <Head title="New order">
                <meta name="robots" content="noindex, nofollow" />
            </Head>

            <div className="flex flex-1 flex-col gap-6 bg-slate-50 px-4 py-6 dark:bg-slate-950 md:px-6 lg:px-8">
                <div className="flex flex-wrap items-end justify-between gap-3">
                    <div>
                        <h1 className="text-2xl font-semibold tracking-tight text-slate-900 dark:text-slate-100">
                            New order
                        </h1>
                        <p className="mt-1 text-sm text-slate-600 dark:text-slate-400">
                            Place an order for a customer — walk-in, messenger
                            or phone. Prices and dates are computed by the
                            same engine as the storefront checkout.
                        </p>
                    </div>
                    <Button
                        asChild
                        variant="outline"
                        className="min-h-11 rounded-full border-slate-300 bg-white text-slate-700 hover:bg-slate-100 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-300 dark:hover:bg-slate-800 dark:hover:text-slate-100"
                    >
                        <a href="/admin/orders">
                            <ChevronLeft className="size-4" aria-hidden="true" />
                            Back to orders
                        </a>
                    </Button>
                </div>

                {/* Progress */}
                <nav aria-label="Order steps" className={cn(PANEL)}>
                    <ol className="flex flex-wrap items-center gap-2">
                        {STEPS.map((label, index) => (
                            <li key={label} className="flex items-center gap-2">
                                <span
                                    aria-current={index === state.step ? 'step' : undefined}
                                    className={cn(
                                        'inline-flex min-h-8 items-center gap-1.5 rounded-full px-3 text-xs font-semibold',
                                        index === state.step
                                            ? 'bg-indigo-600 text-white'
                                            : index < state.step
                                                ? 'bg-green-100 text-green-800 dark:bg-green-500/10 dark:text-green-400'
                                                : 'bg-slate-100 text-slate-500 dark:bg-slate-800 dark:text-slate-400',
                                    )}
                                >
                                    {index < state.step ? (
                                        <Check className="size-3.5" aria-hidden="true" />
                                    ) : null}
                                    {label}
                                </span>
                                {index < STEPS.length - 1 ? (
                                    <span
                                        aria-hidden="true"
                                        className="text-slate-300 dark:text-slate-700"
                                    >
                                        →
                                    </span>
                                ) : null}
                            </li>
                        ))}
                    </ol>
                </nav>

                {Object.keys(errors).length > 0 ? (
                    <div
                        role="alert"
                        className="rounded-2xl border border-red-200 bg-red-50 px-4 py-3 text-sm font-medium text-red-800 dark:border-red-500/30 dark:bg-red-500/10 dark:text-red-300"
                    >
                        {errors[Object.keys(errors)[0]]}
                    </div>
                ) : null}

                {/* Step 1: Customer */}
                {state.step === 0 ? (
                    <section aria-label="Customer" className={cn(PANEL)}>
                        <h2 className="text-base font-semibold text-slate-900 dark:text-slate-100">
                            Customer &amp; storefront
                        </h2>

                        <div className="mt-4 grid gap-4">
                            <div className="grid gap-1.5">
                                <Label htmlFor="order-storefront">Storefront</Label>
                                <select
                                    id="order-storefront"
                                    value={state.storefront}
                                    onChange={(event) => update({ storefront: event.target.value })}
                                    className="min-h-11 rounded-xl border border-slate-300 bg-white px-3 text-sm text-slate-900 focus:border-indigo-500 focus:ring-2 focus:ring-indigo-600 focus:outline-none dark:border-slate-700 dark:bg-slate-900 dark:text-slate-100"
                                >
                                    {props.storefronts.map((option) => (
                                        <option key={option.value} value={option.value}>
                                            {option.label}
                                        </option>
                                    ))}
                                </select>
                                <p className="text-xs text-slate-500 dark:text-slate-400">
                                    Cut-off {cutoff} · which site the order is recorded under.
                                </p>
                            </div>

                            <div className="grid gap-1.5">
                                <Label htmlFor="customer-search-input">Customer</Label>
                                <Input
                                    id="customer-search-input"
                                    type="search"
                                    value={customerQuery}
                                    onChange={(event) => setCustomerQuery(event.target.value)}
                                    placeholder="Search by name or email…"
                                    className="h-11"
                                />
                            </div>

                            <fieldset>
                                <legend className="sr-only">Choose a customer</legend>
                                <ul className="grid gap-2 sm:grid-cols-2">
                                    {matchingCustomers.map((option) => {
                                        const selected = option.id === state.customerId;

                                        return (
                                            <li key={option.id}>
                                                <button
                                                    type="button"
                                                    disabled={option.blocked}
                                                    aria-pressed={selected}
                                                    onClick={() => {
                                                        update({ customerId: option.id });
                                                        prefillRef.current = null;
                                                    }}
                                                    className={cn(
                                                        'flex w-full min-h-11 items-center gap-3 rounded-xl border-2 p-3 text-left transition-colors disabled:cursor-not-allowed disabled:opacity-50',
                                                        selected
                                                            ? 'border-indigo-600 bg-indigo-50 dark:border-indigo-500 dark:bg-indigo-500/10'
                                                            : 'border-slate-200 bg-white hover:border-indigo-300 dark:border-slate-700 dark:bg-slate-900 dark:hover:border-indigo-700',
                                                    )}
                                                >
                                                    <UserRound
                                                        className="size-5 shrink-0 text-slate-400 dark:text-slate-500"
                                                        aria-hidden="true"
                                                    />
                                                    <span className="min-w-0 flex-1">
                                                        <span className="block truncate text-sm font-semibold text-slate-900 dark:text-slate-100">
                                                            {option.name}
                                                        </span>
                                                        <span className="block truncate text-xs text-slate-500 dark:text-slate-400">
                                                            {option.email}
                                                        </span>
                                                    </span>
                                                    {option.blocked ? (
                                                        <Badge className="shrink-0 bg-amber-100 text-amber-900 dark:bg-amber-500/10 dark:text-amber-400">
                                                            Blocked
                                                        </Badge>
                                                    ) : null}
                                                </button>
                                            </li>
                                        );
                                    })}
                                    {matchingCustomers.length === 0 ? (
                                        <li className="rounded-xl border border-dashed border-slate-300 p-4 text-sm text-slate-500 sm:col-span-2 dark:border-slate-700 dark:text-slate-400">
                                            No customers match — add one from the
                                            Customers page first.
                                        </li>
                                    ) : null}
                                </ul>
                            </fieldset>
                        </div>
                    </section>
                ) : null}

                {/* Step 2: Schedule */}
                {state.step === 1 ? (
                    <section aria-label="Schedule" className={cn(PANEL)}>
                        <h2 className="text-base font-semibold text-slate-900 dark:text-slate-100">
                            Order type &amp; start
                        </h2>

                        <div className="mt-4 grid gap-4">
                            <div className="grid gap-2 sm:grid-cols-2" role="group" aria-label="Order type">
                                {(
                                    [
                                        { value: 'single', label: 'Single order', hint: 'One delivery day' },
                                        { value: 'subscription', label: 'Subscription', hint: 'A plan over several days' },
                                    ] as const
                                ).map((option) => (
                                    <button
                                        key={option.value}
                                        type="button"
                                        aria-pressed={state.type === option.value}
                                        onClick={() => update({ type: option.value })}
                                        className={cn(
                                            'rounded-2xl border-2 p-4 text-left transition-colors',
                                            state.type === option.value
                                                ? 'border-indigo-600 bg-indigo-50 dark:border-indigo-500 dark:bg-indigo-500/10'
                                                : 'border-slate-200 bg-white hover:border-indigo-300 dark:border-slate-700 dark:bg-slate-900 dark:hover:border-indigo-700',
                                        )}
                                    >
                                        <span className="block text-sm font-bold text-slate-900 dark:text-slate-100">
                                            {option.label}
                                        </span>
                                        <span className="mt-0.5 block text-xs text-slate-500 dark:text-slate-400">
                                            {option.hint}
                                        </span>
                                    </button>
                                ))}
                            </div>

                            {/* Days and the first delivery sit on one row;
                                each keeps its own compact width. */}
                            <div className="flex flex-wrap items-end gap-4">
                                {state.type === 'subscription' ? (
                                    <div className="grid gap-1.5">
                                        <Label htmlFor="order-days">Number of days</Label>
                                        <select
                                            id="order-days"
                                            value={String(state.days)}
                                            onChange={(event) => update({ days: Number(event.target.value) })}
                                            className="min-h-11 w-40 rounded-xl border border-slate-300 bg-white px-3 text-sm text-slate-900 focus:border-indigo-500 focus:ring-2 focus:ring-indigo-600 focus:outline-none dark:border-slate-700 dark:bg-slate-900 dark:text-slate-100"
                                        >
                                            {dayOptions.map((option) => (
                                                <option key={option} value={String(option)}>
                                                    {option} days
                                                </option>
                                            ))}
                                        </select>
                                    </div>
                                ) : null}

                                <div className="grid gap-1.5">
                                    <Label htmlFor="order-start">First delivery date</Label>
                                    <Input
                                        id="order-start"
                                        ref={startDateInputRef}
                                        type="date"
                                        min={props.suggestStart}
                                        value={state.startDate}
                                        onChange={(event) => update({ startDate: event.target.value })}
                                        onClick={() => showNativeDatePicker(startDateInputRef.current)}
                                        className="h-11 w-44"
                                    />
                                    {errors['start_date'] ? (
                                        <p className="text-sm font-medium text-red-600 dark:text-red-400">
                                            {errors['start_date']}
                                        </p>
                                    ) : null}
                                    <p className="text-xs text-slate-500 dark:text-slate-400">
                                        Earliest date the kitchen can start (cut-off{' '}
                                        {cutoff}). Closed days are skipped
                                        automatically.
                                    </p>
                                </div>
                            </div>
                        </div>
                    </section>
                ) : null}

                {/* Step 3: Meals */}
                {state.step === 2 ? (
                    <section aria-label="Meals" className={cn(PANEL)}>
                        <h2 className="text-base font-semibold text-slate-900 dark:text-slate-100">
                            Meals
                        </h2>

                        <div className="mt-4 grid gap-2 sm:grid-cols-3" role="group" aria-label="Meals">
                            {MEAL_CHOICES.map((option) => (
                                <button
                                    key={option.value}
                                    type="button"
                                    aria-pressed={state.meals === option.value}
                                    onClick={() => update({ meals: option.value, selections: {} })}
                                    className={cn(
                                        'rounded-2xl border-2 p-4 text-left transition-colors',
                                        state.meals === option.value
                                            ? 'border-indigo-600 bg-indigo-50 dark:border-indigo-500 dark:bg-indigo-500/10'
                                            : 'border-slate-200 bg-white hover:border-indigo-300 dark:border-slate-700 dark:bg-slate-900 dark:hover:border-indigo-700',
                                    )}
                                >
                                    <span className="block text-sm font-bold text-slate-900 dark:text-slate-100">
                                        {option.label}
                                    </span>
                                    <span className="mt-0.5 block text-xs text-slate-500 dark:text-slate-400">
                                        {option.hint}
                                    </span>
                                </button>
                            ))}
                        </div>
                    </section>
                ) : null}

                {/* Step 4: Food */}
                {state.step === 3 ? (
                    <section aria-label="Food" className={cn(PANEL)}>
                        <div className="flex flex-wrap items-center justify-between gap-3">
                            <h2 className="text-base font-semibold text-slate-900 dark:text-slate-100">
                                Food selection
                            </h2>
                            <div className="flex flex-wrap gap-2">
                                <Button
                                    type="button"
                                    variant="outline"
                                    size="sm"
                                    onClick={autoFill}
                                    disabled={deliveryDates.length === 0}
                                    className="min-h-11 rounded-full md:min-h-9 dark:border-slate-700 dark:bg-slate-900 dark:hover:bg-slate-800"
                                >
                                    <RefreshCw className="size-3.5" aria-hidden="true" />
                                    Auto-fill for me
                                </Button>
                            </div>
                        </div>

                        {deliveryDates.length === 0 ? (
                            <p className="mt-4 text-sm text-slate-500 dark:text-slate-400">
                                No delivery days yet — pick a start date first.
                            </p>
                        ) : (
                            <ul className="mt-4 grid gap-3">
                                    {deliveryDates.map((date, index) => (
                                        <li
                                            key={date}
                                            className="rounded-2xl border border-slate-200 p-4 dark:border-slate-800"
                                        >
                                            <div className="flex flex-wrap items-center justify-between gap-2">
                                                <h3 className="text-sm font-bold text-slate-900 dark:text-slate-100">
                                                    Day {index + 1} · {formatDay(date)}
                                                </h3>
                                                <Button
                                                    type="button"
                                                    variant="outline"
                                                    size="sm"
                                                    onClick={() => copyDay(date)}
                                                    className="min-h-11 rounded-full md:min-h-9 dark:border-slate-700 dark:bg-slate-900 dark:hover:bg-slate-800"
                                                >
                                                    <Copy className="size-3.5" aria-hidden="true" />
                                                    Copy to all days
                                                </Button>
                                            </div>

                                            <div
                                                className={cn(
                                                    'mt-3 grid gap-3',
                                                    slotsPerDay === 2 ? 'sm:grid-cols-2' : '',
                                                )}
                                            >
                                                {slotsOf(state.meals).map((slot) => {
                                                    const dishId = state.selections[date]?.[slot] ?? null;
                                                    const dish =
                                                        dishId === null
                                                            ? null
                                                            : (props.dishes.find((d) => d.id === dishId) ?? null);

                                                    return (
                                                        <button
                                                            key={slot}
                                                            type="button"
                                                            onClick={() => setPickerSlot({ date, slot })}
                                                            className={cn(
                                                                'flex min-h-16 items-center gap-3 rounded-xl border-2 p-3 text-left transition-colors',
                                                                dish === null
                                                                    ? 'border-dashed border-slate-300 bg-slate-50 hover:border-indigo-400 dark:border-slate-700 dark:bg-slate-950/50'
                                                                    : 'border-solid border-slate-200 bg-white hover:border-indigo-300 dark:border-slate-700 dark:bg-slate-900',
                                                            )}
                                                        >
                                                            <span className="min-w-0 flex-1">
                                                                <span className="block text-xs font-semibold uppercase text-slate-500 dark:text-slate-400">
                                                                    {slot}
                                                                </span>
                                                                <span
                                                                    className={cn(
                                                                        'block truncate text-sm font-medium',
                                                                        dish === null
                                                                            ? 'text-slate-400 dark:text-slate-500'
                                                                            : 'text-slate-900 dark:text-slate-100',
                                                                    )}
                                                                >
                                                                    {dish === null ? 'Choose a dish…' : dish.name}
                                                                </span>
                                                            </span>
                                                            <span className="shrink-0 text-sm font-semibold text-indigo-600 dark:text-indigo-400">
                                                                {dish?.price_label ?? ''}
                                                            </span>
                                                        </button>
                                                    );
                                                })}
                                            </div>
                                        </li>
                                    ))}
                            </ul>
                        )}

                        {missingSlots !== null && missingSlots > 0 ? (
                            <p className="mt-4 text-sm font-medium text-amber-700 dark:text-amber-400">
                                {missingSlots} {missingSlots === 1 ? 'meal slot is' : 'meal slots are'} still empty.
                            </p>
                        ) : null}
                    </section>
                ) : null}

                {/* Step 5: Details */}
                {state.step === 4 ? (
                    <section aria-label="Details" className={cn(PANEL)}>
                        <h2 className="text-base font-semibold text-slate-900 dark:text-slate-100">
                            Delivery details
                        </h2>
                        {selectedCustomer !== null ? (
                            <p className="mt-1 text-sm text-slate-600 dark:text-slate-400">
                                Prefilled from {selectedCustomer.name}&apos;s
                                profile — adjust for this order only.
                            </p>
                        ) : null}

                        <div className="mt-4 grid gap-4 md:grid-cols-2">
                            <div className="grid gap-1.5">
                                <Label htmlFor="order-contact-name">Contact name</Label>
                                <Input
                                    id="order-contact-name"
                                    value={state.contact.contactName}
                                    onChange={(event) =>
                                        update({ contact: { ...state.contact, contactName: event.target.value } })
                                    }
                                    className="h-11"
                                    maxLength={120}
                                />
                            </div>

                            <div className="grid gap-1.5">
                                <Label htmlFor="order-phone">Phone</Label>
                                <Input
                                    id="order-phone"
                                    type="tel"
                                    value={state.contact.phone}
                                    onChange={(event) =>
                                        update({ contact: { ...state.contact, phone: event.target.value } })
                                    }
                                    className="h-11"
                                    maxLength={32}
                                />
                            </div>

                            <div className="grid gap-1.5 md:col-span-2">
                                <Label htmlFor="order-address">Delivery address</Label>
                                <Input
                                    id="order-address"
                                    value={state.contact.address}
                                    onChange={(event) =>
                                        update({ contact: { ...state.contact, address: event.target.value } })
                                    }
                                    className="h-11"
                                    maxLength={500}
                                />
                            </div>

                            <div className="grid gap-1.5">
                                <Label htmlFor="order-landmark">
                                    Landmark{' '}
                                    <span className="font-normal text-slate-500 dark:text-slate-400">(optional)</span>
                                </Label>
                                <Input
                                    id="order-landmark"
                                    value={state.contact.landmark}
                                    onChange={(event) =>
                                        update({ contact: { ...state.contact, landmark: event.target.value } })
                                    }
                                    className="h-11"
                                    maxLength={255}
                                />
                            </div>

                            <div className="grid gap-1.5">
                                <Label htmlFor="order-window">
                                    Delivery window{' '}
                                    <span className="font-normal text-slate-500 dark:text-slate-400">(optional)</span>
                                </Label>
                                <select
                                    id="order-window"
                                    value={state.contact.deliveryWindow}
                                    onChange={(event) =>
                                        update({ contact: { ...state.contact, deliveryWindow: event.target.value } })
                                    }
                                    className="min-h-11 rounded-xl border border-slate-300 bg-white px-3 text-sm text-slate-900 focus:border-indigo-500 focus:ring-2 focus:ring-indigo-600 focus:outline-none dark:border-slate-700 dark:bg-slate-900 dark:text-slate-100"
                                >
                                    <option value="">No preference</option>
                                    {deliveryWindows.map((option) => (
                                        <option key={option} value={option}>
                                            {option}
                                        </option>
                                    ))}
                                </select>
                            </div>

                            <div className="grid gap-1.5">
                                <Label htmlFor="order-area">
                                    Delivery area{' '}
                                    <span className="font-normal text-slate-500 dark:text-slate-400">(sets the fee)</span>
                                </Label>
                                <select
                                    id="order-area"
                                    value={state.areaId === null ? '' : String(state.areaId)}
                                    onChange={(event) =>
                                        update({
                                            areaId: event.target.value === '' ? null : Number(event.target.value),
                                        })
                                    }
                                    className="min-h-11 rounded-xl border border-slate-300 bg-white px-3 text-sm text-slate-900 focus:border-indigo-500 focus:ring-2 focus:ring-indigo-600 focus:outline-none dark:border-slate-700 dark:bg-slate-900 dark:text-slate-100"
                                >
                                    <option value="">Outside listed zones</option>
                                    {areas.map((area) => (
                                        <option key={area.id} value={String(area.id)}>
                                            {area.name} — {area.fee_label}
                                        </option>
                                    ))}
                                </select>
                            </div>

                            <div className="grid gap-1.5">
                                <Label htmlFor="order-allergies">
                                    Allergies{' '}
                                    <span className="font-normal text-slate-500 dark:text-slate-400">(optional)</span>
                                </Label>
                                <Input
                                    id="order-allergies"
                                    value={state.contact.allergies}
                                    onChange={(event) =>
                                        update({ contact: { ...state.contact, allergies: event.target.value } })
                                    }
                                    className="h-11"
                                    maxLength={500}
                                />
                            </div>

                            <div className="grid gap-1.5 md:col-span-2">
                                <Label htmlFor="order-notes">
                                    Notes for the kitchen{' '}
                                    <span className="font-normal text-slate-500 dark:text-slate-400">(optional)</span>
                                </Label>
                                <Input
                                    id="order-notes"
                                    value={state.contact.notes}
                                    onChange={(event) =>
                                        update({ contact: { ...state.contact, notes: event.target.value } })
                                    }
                                    className="h-11"
                                    maxLength={1000}
                                />
                            </div>
                        </div>
                    </section>
                ) : null}

                {/* Step 6: Review */}
                {state.step === 5 ? (
                    <div className="grid gap-6 xl:grid-cols-[2fr_1fr]">
                        <section aria-label="Review" className={cn(PANEL)}>
                            <h2 className="text-base font-semibold text-slate-900 dark:text-slate-100">
                                Review
                            </h2>
                            <p className="mt-1 text-sm text-slate-600 dark:text-slate-400">
                                {state.type === 'single' ? 'Single order' : `${state.days}-day subscription`} ·{' '}
                                {slotsOf(state.meals)
                                    .map((slot) => slot.charAt(0).toUpperCase() + slot.slice(1))
                                    .join(' & ')}{' '}
                                · {deliveryDates.length}{' '}
                                {deliveryDates.length === 1 ? 'delivery day' : 'delivery days'}
                            </p>

                            <ul className="mt-4 grid gap-2">
                                {deliveryDates.map((date, index) => (
                                    <li
                                        key={date}
                                        className="flex flex-wrap items-center justify-between gap-2 rounded-xl border border-slate-200 px-4 py-2.5 text-sm dark:border-slate-800"
                                    >
                                        <span className="font-medium text-slate-700 dark:text-slate-300">
                                            {formatDay(date)}
                                            <span className="ml-2 text-xs text-slate-500 dark:text-slate-400">
                                                {slotsOf(state.meals).join(' & ')}
                                            </span>
                                        </span>
                                        <span className="text-slate-600 dark:text-slate-400">
                                            {slotsOf(state.meals)
                                                .map((slot) => {
                                                    const dishId = state.selections[date]?.[slot] ?? null;
                                                    const dish =
                                                        dishId === null
                                                            ? null
                                                            : (props.dishes.find((d) => d.id === dishId) ?? null);

                                                    return dish?.name ?? '—';
                                                })
                                                .join(', ')}
                                        </span>
                                    </li>
                                ))}
                            </ul>

                            <div className="mt-6 border-t border-slate-100 pt-4 dark:border-slate-800">
                                <Label htmlFor="order-promo">Promo code (optional)</Label>
                                {state.promoApplied === '' ? (
                                    <div className="mt-1.5 flex gap-2">
                                        <Input
                                            id="order-promo"
                                            value={state.promo}
                                            onChange={(event) => update({ promo: event.target.value })}
                                            className="h-11"
                                            maxLength={40}
                                            placeholder="e.g. WELCOME10"
                                        />
                                        <Button
                                            type="button"
                                            variant="outline"
                                            onClick={() => void applyPromo()}
                                            disabled={promoChecking}
                                            className="min-h-11 rounded-full border-slate-300 bg-white px-4 text-slate-700 hover:bg-slate-100 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-300 dark:hover:bg-slate-800"
                                        >
                                            {promoChecking ? (
                                                <Loader2 className="size-4 animate-spin" aria-hidden="true" />
                                            ) : null}
                                            Apply
                                        </Button>
                                    </div>
                                ) : (
                                    <div className="mt-1.5 flex flex-wrap items-center gap-2">
                                        <Badge className="bg-green-100 text-green-800 dark:bg-green-500/10 dark:text-green-400">
                                            {state.promoApplied}
                                        </Badge>
                                        <button
                                            type="button"
                                            onClick={removePromo}
                                            className="min-h-11 text-sm font-medium text-red-600 hover:underline dark:text-red-400"
                                        >
                                            Remove
                                        </button>
                                    </div>
                                )}
                                {promoFieldError !== undefined ? (
                                    <p className="mt-1 text-sm font-medium text-red-600 dark:text-red-400">
                                        {promoFieldError}
                                    </p>
                                ) : null}
                            </div>
                        </section>

                        <aside
                            aria-label="Live summary"
                            aria-busy={previewLoading}
                            className={cn(PANEL, 'self-start')}
                        >
                            <h2 className="text-xs font-bold tracking-wide text-slate-500 uppercase dark:text-slate-400">
                                Live summary
                            </h2>
                            <dl className="mt-3 space-y-2 text-sm">
                                <div className="flex items-center justify-between gap-2">
                                    <dt className="text-slate-600 dark:text-slate-400">Delivery days</dt>
                                    <dd className="font-semibold text-slate-900 dark:text-slate-100">
                                        {deliveryDates.length > 0
                                            ? `${deliveryDates.length} · ${slotsPerDay} meal${slotsPerDay > 1 ? 's' : ''}`
                                            : '—'}
                                    </dd>
                                </div>
                                <div className="flex items-center justify-between gap-2">
                                    <dt className="text-slate-600 dark:text-slate-400">Subtotal</dt>
                                    <dd className="font-semibold text-slate-900 tabular-nums dark:text-slate-100">
                                        {previewLoading ? (
                                            <span className="inline-block h-4 w-16 animate-pulse rounded bg-slate-100 dark:bg-slate-800" />
                                        ) : (
                                            breakdown !== null && formatPeso(breakdown.subtotal)
                                        )}
                                    </dd>
                                </div>
                                <div className="flex items-center justify-between gap-2">
                                    <dt className="text-slate-600 dark:text-slate-400">Delivery fee</dt>
                                    <dd className="font-semibold text-slate-900 tabular-nums dark:text-slate-100">
                                        {previewLoading ? (
                                            <span className="inline-block h-4 w-16 animate-pulse rounded bg-slate-100 dark:bg-slate-800" />
                                        ) : (
                                            breakdown !== null && formatPeso(breakdown.deliveryFee)
                                        )}
                                    </dd>
                                </div>
                                {breakdown !== null && breakdown.discount > 0 ? (
                                    <div className="flex items-center justify-between gap-2">
                                        <dt className="text-slate-600 dark:text-slate-400">Discount</dt>
                                        <dd className="font-semibold tabular-nums text-green-700 dark:text-green-400">
                                            −{formatPeso(breakdown.discount)}
                                        </dd>
                                    </div>
                                ) : null}
                                <div className="flex items-center justify-between gap-2 border-t border-slate-100 pt-2 dark:border-slate-800">
                                    <dt className="font-bold text-slate-900 dark:text-slate-100">Total</dt>
                                    <dd className="text-base font-extrabold tabular-nums text-indigo-600 dark:text-indigo-400">
                                        {previewLoading ? (
                                            <span className="inline-block h-5 w-20 animate-pulse rounded bg-slate-100 dark:bg-slate-800" />
                                        ) : (
                                            breakdown !== null && formatPeso(breakdown.total)
                                        )}
                                    </dd>
                                </div>
                            </dl>
                        </aside>
                    </div>
                ) : null}

                {/* Step 7: Payment */}
                {state.step === 6 ? (
                    <section aria-label="Payment" className={cn(PANEL)}>
                        <h2 className="text-base font-semibold text-slate-900 dark:text-slate-100">
                            Payment
                        </h2>

                        <div className="mt-4 grid gap-2 sm:grid-cols-2 lg:grid-cols-4" role="group" aria-label="Payment method">
                            {PAYMENT_CHOICES.map((option) => (
                                <button
                                    key={option.value}
                                    type="button"
                                    aria-pressed={state.paymentMethod === option.value}
                                    onClick={() =>
                                        update({
                                            paymentMethod: option.value,
                                            // Counter cash is taken on the spot:
                                            // auto-tick "already taken"; every
                                            // other method starts unticked.
                                            alreadyPaid: option.value === 'cash',
                                        })
                                    }
                                    className={cn(
                                        'rounded-2xl border-2 p-4 text-left transition-colors',
                                        state.paymentMethod === option.value
                                            ? 'border-indigo-600 bg-indigo-50 dark:border-indigo-500 dark:bg-indigo-500/10'
                                            : 'border-slate-200 bg-white hover:border-indigo-300 dark:border-slate-700 dark:bg-slate-900 dark:hover:border-indigo-700',
                                    )}
                                >
                                    <span className="flex items-center gap-2 text-sm font-bold text-slate-900 dark:text-slate-100">
                                        {option.value === 'cod' ? (
                                            <Truck className="size-4" aria-hidden="true" />
                                        ) : option.value === 'cash' ? (
                                            <Banknote className="size-4" aria-hidden="true" />
                                        ) : (
                                            <Wallet className="size-4" aria-hidden="true" />
                                        )}
                                        {option.label}
                                    </span>
                                    <span className="mt-0.5 block text-xs text-slate-500 dark:text-slate-400">
                                        {option.hint}
                                    </span>
                                </button>
                            ))}
                        </div>

                        <label className="mt-4 flex min-h-11 cursor-pointer items-center gap-3 rounded-xl border border-slate-200 p-3 dark:border-slate-800">
                            <input
                                type="checkbox"
                                checked={state.alreadyPaid}
                                onChange={(event) => update({ alreadyPaid: event.target.checked })}
                                className="size-5 rounded border-slate-300 text-indigo-600 focus:ring-indigo-600 dark:border-slate-700"
                            />
                            <span className="text-sm">
                                <span className="font-semibold text-slate-900 dark:text-slate-100">
                                    Payment already taken
                                </span>
                                <span className="block text-xs text-slate-500 dark:text-slate-400">
                                    Walk-in or in-app payment collected in person — the order starts
                                    as ongoing with a confirmed payment.
                                </span>
                            </span>
                        </label>

                        <p className="mt-4 text-sm text-slate-600 dark:text-slate-400">
                            {breakdown !== null ? (
                                <>
                                    Total to collect:{' '}
                                    <span className="font-bold text-slate-900 tabular-nums dark:text-slate-100">
                                        {formatPeso(breakdown.total)}
                                    </span>
                                </>
                            ) : (
                                'Totals appear once the plan is priced.'
                            )}
                        </p>
                    </section>
                ) : null}

                {/* Footer controls */}
                <div className="flex flex-wrap items-center justify-between gap-3">
                    <Button
                        type="button"
                        variant="outline"
                        onClick={back}
                        disabled={state.step === 0 || submitting}
                        className="min-h-11 rounded-full border-slate-300 bg-white px-5 text-slate-700 hover:bg-slate-100 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-300 dark:hover:bg-slate-800 dark:hover:text-slate-100"
                    >
                        <ChevronLeft className="size-4" aria-hidden="true" />
                        Back
                    </Button>

                    {state.step < STEPS.length - 1 ? (
                        <Button
                            type="button"
                            onClick={next}
                            disabled={!canAdvance()}
                            className="min-h-11 rounded-full bg-slate-900 px-6 text-white hover:bg-slate-700 dark:bg-slate-800 dark:hover:bg-slate-700"
                        >
                            Next
                        </Button>
                    ) : (
                        <Button
                            type="button"
                            onClick={submit}
                            disabled={!canSubmit}
                            className="min-h-11 rounded-full bg-indigo-600 px-6 text-white hover:bg-indigo-700"
                        >
                            {submitting ? (
                                <Loader2 className="size-4 animate-spin" aria-hidden="true" />
                            ) : (
                                <ClipboardList className="size-4" aria-hidden="true" />
                            )}
                            Create order
                        </Button>
                    )}
                </div>

                {/* Picker sheet */}
                <DishPickerSheet
                    open={pickerSlot !== null}
                    onOpenChange={(open) => {
                        if (!open) {
                            setPickerSlot(null);
                        }
                    }}
                    dishes={
                        pickerSlot === null
                            ? []
                            : dishesForSlot(props.dishes, pickerSlot.slot)
                    }
                    title={
                        pickerSlot === null
                            ? ''
                            : `${formatDayLabel(pickerSlot.date)} · ${pickerSlot.slot === 'lunch' ? 'Lunch' : 'Dinner'}`
                    }
                    selectedId={
                        pickerSlot === null
                            ? null
                            : (state.selections[pickerSlot.date]?.[pickerSlot.slot] ?? null)
                    }
                    onSelect={(dishId) => {
                        if (pickerSlot === null) {
                            return;
                        }

                        setState((current) => ({
                            ...current,
                            selections: withSlotDish(
                                current.selections,
                                pickerSlot.date,
                                pickerSlot.slot,
                                dishId,
                            ),
                        }));
                    }}
                />
            </div>
        </>
    );
}
