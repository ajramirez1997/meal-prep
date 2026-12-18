import { Form, Link, router } from '@inertiajs/react';
import {
    ArrowLeft,
    CalendarDays,
    Gift,
    Loader2,
    Moon,
    Pencil,
    ReceiptText,
    RotateCcw,
    Sun,
    Truck,
} from 'lucide-react';
import { useMemo, useState } from 'react';
import DishImage from '@/components/public/dish-image';
import { formatDayLabel } from '@/components/public/order/types';
import SiteHead from '@/components/public/site-head';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { useSite } from '@/hooks/use-site';
import { cn } from '@/lib/utils';

type OrderStatusValue = 'unpaid' | 'ongoing' | 'completed' | 'cancelled';

type DeliveryStatusValue =
    | 'pending'
    | 'preparing'
    | 'out_for_delivery'
    | 'delivered'
    | 'skipped'
    | 'cancelled';

type OrderProgress = {
    completed: number;
    total: number;
    day: number;
    days: number;
};

type OrderPaymentSummary = {
    method_label: string;
    status: 'pending' | 'confirmed' | 'rejected';
    status_label: string;
    amount: string;
};

type DeliveryItemSummary = {
    dish_id: number | null;
    name: string;
    quantity: number;
    price: string;
    calories: number;
    image_path: string | null;
};

type DeliverySummary = {
    id: number;
    date: string;
    meal: 'lunch' | 'dinner';
    meal_label: string;
    status: DeliveryStatusValue;
    status_label: string;
    /** True when this skipped delivery holds a spendable meal credit. */
    skip_credit: boolean;
    tracking_link: string | null;
    items: DeliveryItemSummary[];
};

type OrderDetail = {
    order_number: string;
    placed_at_label: string;
    status: OrderStatusValue;
    status_label: string;
    type_label: string;
    mode_label: string | null;
    meals_label: string;
    days: number;
    start_date: string;
    end_date: string;
    total: string;
    /** Skipped deliveries currently holding a spendable meal credit. */
    meal_credits: number;
    progress: OrderProgress;
    payment: OrderPaymentSummary | null;
    deliveries: DeliverySummary[];
};

/** A dish offered for the change-dish editor, as served by the controller. */
type DishOption = {
    id: number;
    name: string;
    /** Server-formatted price, e.g. "₱195.00". */
    price_label: string;
};

type Props = {
    order: OrderDetail;
    dishes: DishOption[];
};

/**
 * Status chips: light background + dark ink on every palette
 * (dark-ink-on-light-chips rule), readable on Onyx's dark surface and the
 * light Leaf/Sunny ones alike.
 */
const ORDER_STATUS_BADGE: Record<OrderStatusValue, string> = {
    unpaid: 'bg-amber-100 text-amber-900',
    ongoing: 'bg-blue-100 text-blue-900',
    completed: 'bg-green-100 text-green-900',
    cancelled: 'bg-neutral-200 text-neutral-700',
};

const DELIVERY_STATUS_BADGE: Record<DeliveryStatusValue, string> = {
    pending: 'bg-amber-100 text-amber-900',
    preparing: 'bg-blue-100 text-blue-900',
    out_for_delivery: 'bg-violet-100 text-violet-900',
    delivered: 'bg-green-100 text-green-900',
    skipped: 'bg-neutral-200 text-neutral-600',
    cancelled: 'bg-neutral-200 text-neutral-700',
};

const PAYMENT_STATUS_BADGE: Record<OrderPaymentSummary['status'], string> = {
    pending: 'bg-amber-100 text-amber-900',
    confirmed: 'bg-green-100 text-green-900',
    rejected: 'bg-rose-100 text-rose-900',
};

/** Native select with the unified slate treatment (min 44px target). */
const DISH_SELECT_CLASS =
    'min-h-11 w-full appearance-none rounded-xl border border-site-muted/30 bg-site-bg px-3 py-2 text-base text-site-text focus:border-site-accent focus:outline-none md:text-base';

/**
 * Tomorrow as a YYYY-MM-DD string, built from local date parts (not
 * toISOString, which shifts near-midnight dates through UTC). Only a
 * client-side hint for the date input's min — the server enforces the
 * real "tomorrow or later" rule.
 */
function tomorrowLabel(): string {
    const day = new Date();
    day.setDate(day.getDate() + 1);
    const pad = (value: number): string => String(value).padStart(2, '0');

    return `${day.getFullYear()}-${pad(day.getMonth() + 1)}-${pad(day.getDate())}`;
}

function MealIcon({ meal }: { meal: DeliverySummary['meal'] }) {
    return meal === 'dinner' ? (
        <Moon className="size-4 text-site-accent" aria-hidden="true" />
    ) : (
        <Sun className="size-4 text-site-accent" aria-hidden="true" />
    );
}

/**
 * The actions for one pending delivery: an "Edit delivery" button that
 * opens the inline dish/date editor, and the two-step skip confirm. Both
 * live here so only one panel is ever open on a slot at a time. On success
 * the POST redirects back, the page props refresh and the global Toaster
 * shows the flash message.
 */
function PendingDeliveryActions({
    orderNumber,
    slot,
    dishes,
}: {
    orderNumber: string;
    slot: DeliverySummary;
    dishes: DishOption[];
}) {
    const [mode, setMode] = useState<'menu' | 'edit' | 'skip'>('menu');
    const close = () => setMode('menu');

    if (mode === 'edit') {
        return (
            <EditDeliveryPanel
                orderNumber={orderNumber}
                slot={slot}
                dishes={dishes}
                onDone={close}
            />
        );
    }

    if (mode === 'skip') {
        return (
            <SkipDeliveryConfirm orderNumber={orderNumber} slot={slot} onDone={close} />
        );
    }

    return (
        <div className="mt-3 flex flex-wrap gap-2">
            <Button
                variant="outline"
                size="sm"
                onClick={() => setMode('edit')}
                className="min-h-11 rounded-full border-site-muted/30 bg-transparent text-site-text hover:border-site-accent hover:bg-site-accent/10"
            >
                <Pencil className="size-4" aria-hidden="true" />
                Edit delivery
            </Button>
            <Button
                variant="outline"
                size="sm"
                onClick={() => setMode('skip')}
                className="min-h-11 rounded-full border-site-muted/30 bg-transparent text-site-text hover:border-site-accent hover:bg-site-accent/10"
            >
                Skip this delivery
            </Button>
        </div>
    );
}

/**
 * The skip action for one pending delivery: a two-step inline confirm so a
 * tap can't skip a meal by accident. On success the POST redirects back, the
 * page props refresh and the global Toaster shows the flash message.
 */
function SkipDeliveryConfirm({
    orderNumber,
    slot,
    onDone,
}: {
    orderNumber: string;
    slot: DeliverySummary;
    onDone: () => void;
}) {
    const site = useSite();
    const [processing, setProcessing] = useState(false);

    const skip = () => {
        setProcessing(true);
        router.post(
            `/${site.path}/orders/${orderNumber}/deliveries/${slot.id}/skip`,
            {},
            {
                preserveScroll: true,
                onSuccess: onDone,
                onError: () => setProcessing(false),
                onFinish: () => setProcessing(false),
            },
        );
    };

    return (
        <div className="rounded-2xl border border-site-muted/20 bg-site-cream p-3">
            <p className="text-sm text-site-text">
                Skip this delivery? It won&apos;t be prepared, and the day
                won&apos;t count towards your plan.
            </p>
            <div className="mt-2 flex gap-2">
                <Button
                    size="sm"
                    onClick={skip}
                    disabled={processing}
                    className="min-h-11 rounded-full bg-site-accent px-4 text-site-on-accent hover:bg-site-accent-strong"
                >
                    {processing ? (
                        <Loader2 className="size-4 animate-spin" aria-hidden="true" />
                    ) : null}
                    Yes, skip it
                </Button>
                <Button
                    variant="ghost"
                    size="sm"
                    onClick={onDone}
                    disabled={processing}
                    className="min-h-11 rounded-full px-4 text-site-muted hover:bg-transparent hover:text-site-text"
                >
                    Keep it
                </Button>
            </div>
        </div>
    );
}

/**
 * The actions for one skipped delivery: a "Use meal credit" button when the
 * skip earned a credit (opening the day/slot editor), plus the two-step
 * restore confirm. Both live here so only one panel is ever open on a slot
 * at a time. On success the POST redirects back, the page props refresh and
 * the global Toaster shows the flash message.
 */
function SkippedDeliveryActions({
    orderNumber,
    slot,
}: {
    orderNumber: string;
    slot: DeliverySummary;
}) {
    const [mode, setMode] = useState<'menu' | 'credit' | 'restore'>('menu');
    const close = () => setMode('menu');

    if (mode === 'credit') {
        return (
            <UseCreditPanel orderNumber={orderNumber} slot={slot} onDone={close} />
        );
    }

    if (mode === 'restore') {
        return (
            <RestoreDeliveryConfirm
                orderNumber={orderNumber}
                slot={slot}
                onDone={close}
            />
        );
    }

    return (
        <div className="mt-3 flex flex-wrap gap-2">
            {slot.skip_credit ? (
                <Button
                    variant="outline"
                    size="sm"
                    onClick={() => setMode('credit')}
                    className="min-h-11 rounded-full border-site-muted/30 bg-transparent text-site-text hover:border-site-accent hover:bg-site-accent/10"
                >
                    <Gift className="size-4" aria-hidden="true" />
                    Use meal credit
                </Button>
            ) : null}
            <Button
                variant="outline"
                size="sm"
                onClick={() => setMode('restore')}
                className="min-h-11 rounded-full border-site-muted/30 bg-transparent text-site-text hover:border-site-accent hover:bg-site-accent/10"
            >
                <RotateCcw className="size-4" aria-hidden="true" />
                Restore this delivery
            </Button>
        </div>
    );
}

/**
 * The restore action for one skipped delivery: a two-step inline confirm,
 * mirroring the skip flow. Restoring puts the slot back to pending on its
 * original day and slot, and clears any meal credit the skip had earned —
 * restoring is free and consumes nothing.
 */
function RestoreDeliveryConfirm({
    orderNumber,
    slot,
    onDone,
}: {
    orderNumber: string;
    slot: DeliverySummary;
    onDone: () => void;
}) {
    const site = useSite();
    const [processing, setProcessing] = useState(false);

    const restore = () => {
        setProcessing(true);
        router.post(
            `/${site.path}/orders/${orderNumber}/deliveries/${slot.id}/restore`,
            {},
            {
                preserveScroll: true,
                onSuccess: onDone,
                onError: () => setProcessing(false),
                onFinish: () => setProcessing(false),
            },
        );
    };

    return (
        <div className="rounded-2xl border border-site-muted/20 bg-site-cream p-3">
            <p className="text-sm text-site-text">
                Restore this delivery? It goes back onto your plan as pending,
                with the same dish and date.
            </p>
            <div className="mt-2 flex gap-2">
                <Button
                    size="sm"
                    onClick={restore}
                    disabled={processing}
                    className="min-h-11 rounded-full bg-site-accent px-4 text-site-on-accent hover:bg-site-accent-strong"
                >
                    {processing ? (
                        <Loader2 className="size-4 animate-spin" aria-hidden="true" />
                    ) : null}
                    Yes, restore it
                </Button>
                <Button
                    variant="ghost"
                    size="sm"
                    onClick={onDone}
                    disabled={processing}
                    className="min-h-11 rounded-full px-4 text-site-muted hover:bg-transparent hover:text-site-text"
                >
                    Keep it skipped
                </Button>
            </div>
        </div>
    );
}

/**
 * Spend a meal credit on one skipped, credit-holding delivery: pick the day
 * (tomorrow or later) and the meal slot — the slot may differ from the
 * original — then confirm. Posts through an Inertia <Form> so server
 * validation errors land beside the fields they belong to; a success
 * redirects back, refreshes the page props and toasts via the flash
 * message.
 */
function UseCreditPanel({
    orderNumber,
    slot,
    onDone,
}: {
    orderNumber: string;
    slot: DeliverySummary;
    onDone: () => void;
}) {
    const site = useSite();

    return (
        <div className="rounded-2xl border border-site-muted/20 bg-site-cream p-3">
            <p className="text-sm font-bold text-site-text">
                Use this meal credit
            </p>
            <p className="mt-0.5 text-xs text-site-muted">
                Choose when this meal comes back — any day from tomorrow, at
                lunch or dinner.
            </p>

            <Form
                action={`/${site.path}/orders/${orderNumber}/deliveries/${slot.id}/credit`}
                method="post"
                options={{ preserveScroll: true }}
                onSuccess={onDone}
                className="mt-3 grid gap-1.5"
            >
                {({ processing, errors }) => (
                    <>
                        <Label
                            htmlFor={`credit-date-${slot.id}`}
                            className="text-sm font-semibold text-site-text"
                        >
                            Delivery date
                        </Label>
                        <Input
                            id={`credit-date-${slot.id}`}
                            type="date"
                            name="new_date"
                            required
                            min={tomorrowLabel()}
                            onClick={(event) => {
                                // Clicking anywhere in the field opens the
                                // native date picker.
                                try {
                                    event.currentTarget.showPicker();
                                } catch {
                                    // Browsers without showPicker().
                                }
                            }}
                            className="h-11 max-w-48 rounded-xl border-site-muted/30 bg-site-bg text-base text-site-text md:text-base"
                        />
                        <InputError message={errors.new_date} />

                        <Label
                            htmlFor={`credit-slot-${slot.id}`}
                            className="mt-1 text-sm font-semibold text-site-text"
                        >
                            Meal
                        </Label>
                        <select
                            id={`credit-slot-${slot.id}`}
                            name="slot"
                            required
                            defaultValue={slot.meal}
                            className={DISH_SELECT_CLASS}
                        >
                            <option value="lunch">Lunch</option>
                            <option value="dinner">Dinner</option>
                        </select>
                        <InputError message={errors.slot} />
                        <InputError message={errors.delivery} />

                        <div className="mt-2 flex gap-2">
                            <Button
                                type="submit"
                                size="sm"
                                disabled={processing}
                                className="min-h-11 rounded-full bg-site-accent px-4 text-site-on-accent hover:bg-site-accent-strong"
                            >
                                {processing ? (
                                    <Loader2
                                        className="size-4 animate-spin"
                                        aria-hidden="true"
                                    />
                                ) : null}
                                Use credit
                            </Button>
                            <Button
                                variant="ghost"
                                size="sm"
                                type="button"
                                onClick={onDone}
                                disabled={processing}
                                className="min-h-11 rounded-full px-4 text-site-muted hover:bg-transparent hover:text-site-text"
                            >
                                Cancel
                            </Button>
                        </div>
                    </>
                )}
            </Form>
        </div>
    );
}

/**
 * The inline editor for one pending delivery: swap the dish (select of
 * active dishes, pre-set to the slot's current one) and/or move the date
 * (min = tomorrow; the server rejects closed days and collisions). Each
 * change posts through its own Inertia <Form> so validation errors land
 * under the field they belong to; a success redirects back, refreshes the
 * page props and toasts via the flash message.
 */
function EditDeliveryPanel({
    orderNumber,
    slot,
    dishes,
    onDone,
}: {
    orderNumber: string;
    slot: DeliverySummary;
    dishes: DishOption[];
    onDone: () => void;
}) {
    const site = useSite();
    const base = `/${site.path}/orders/${orderNumber}/deliveries/${slot.id}`;
    const currentDishId = slot.items[0]?.dish_id ?? null;

    return (
        <div className="rounded-2xl border border-site-muted/20 bg-site-cream p-3">
            <p className="text-sm font-bold text-site-text">
                Edit this delivery
            </p>
            <p className="mt-0.5 text-xs text-site-muted">
                Swap the dish or move the date — the kitchen gets the update
                right away.
            </p>

            <Form
                action={`${base}/dish`}
                method="post"
                options={{ preserveScroll: true }}
                onSuccess={onDone}
                className="mt-3 grid gap-1.5"
            >
                {({ processing, errors }) => (
                    <>
                        <Label
                            htmlFor={`dish-${slot.id}`}
                            className="text-sm font-semibold text-site-text"
                        >
                            Dish
                        </Label>
                        <select
                            id={`dish-${slot.id}`}
                            name="dish_id"
                            required
                            defaultValue={currentDishId ?? undefined}
                            className={DISH_SELECT_CLASS}
                        >
                            {dishes.map((dish) => (
                                <option key={dish.id} value={dish.id}>
                                    {dish.name} · {dish.price_label}
                                </option>
                            ))}
                        </select>
                        <InputError message={errors.dish_id} />
                        <Button
                            type="submit"
                            size="sm"
                            disabled={processing || dishes.length === 0}
                            className="min-h-11 rounded-full bg-site-accent px-4 text-site-on-accent hover:bg-site-accent-strong"
                        >
                            {processing ? (
                                <Loader2
                                    className="size-4 animate-spin"
                                    aria-hidden="true"
                                />
                            ) : null}
                            Update dish
                        </Button>
                    </>
                )}
            </Form>

            <Form
                action={`${base}/date`}
                method="post"
                options={{ preserveScroll: true }}
                onSuccess={onDone}
                className="mt-3 grid gap-1.5 border-t border-site-muted/20 pt-3"
            >
                {({ processing, errors }) => (
                    <>
                        <Label
                            htmlFor={`date-${slot.id}`}
                            className="text-sm font-semibold text-site-text"
                        >
                            Delivery date
                        </Label>
                        <Input
                            id={`date-${slot.id}`}
                            type="date"
                            name="new_date"
                            required
                            min={tomorrowLabel()}
                            defaultValue={slot.date}
                            onClick={(event) => {
                                // Clicking anywhere in the field opens the
                                // native date picker.
                                try {
                                    event.currentTarget.showPicker();
                                } catch {
                                    // Browsers without showPicker().
                                }
                            }}
                            className="h-11 max-w-48 rounded-xl border-site-muted/30 bg-site-bg text-base text-site-text md:text-base"
                        />
                        <InputError message={errors.new_date} />
                        <Button
                            type="submit"
                            size="sm"
                            disabled={processing}
                            className="min-h-11 rounded-full bg-site-accent px-4 text-site-on-accent hover:bg-site-accent-strong"
                        >
                            {processing ? (
                                <Loader2
                                    className="size-4 animate-spin"
                                    aria-hidden="true"
                                />
                            ) : null}
                            Move delivery
                        </Button>
                    </>
                )}
            </Form>

            <Button
                variant="ghost"
                size="sm"
                onClick={onDone}
                className="mt-3 min-h-11 rounded-full px-4 text-site-muted hover:bg-transparent hover:text-site-text"
            >
                Cancel
            </Button>
        </div>
    );
}

/**
 * One order in full: header, payment summary (plus the meal-credit balance
 * earned by approved skips), and the day-by-day delivery timeline with dish
 * snapshots, tracking links, the edit/skip actions for pending slots and
 * the use-credit/restore actions for skipped ones. Only the order's owner
 * reaches this page.
 */
export default function SiteOrderShow({ order, dishes }: Props) {
    const site = useSite();

    // Deliveries arrive sorted by date then meal; group them for the
    // day-by-day timeline.
    const deliveryDays = useMemo(() => {
        const days: { date: string; slots: DeliverySummary[] }[] = [];

        for (const delivery of order.deliveries) {
            const last = days[days.length - 1];

            if (last && last.date === delivery.date) {
                last.slots.push(delivery);
            } else {
                days.push({ date: delivery.date, slots: [delivery] });
            }
        }

        return days;
    }, [order.deliveries]);

    return (
        <>
            <SiteHead title={`Order ${order.order_number} · ${site.name}`} />

            <div className="mx-auto w-full max-w-2xl px-4 py-10 md:px-6 md:py-14">
                <Link
                    href={`/${site.path}/orders`}
                    className="inline-flex min-h-11 items-center gap-1.5 text-sm font-semibold text-site-muted transition-colors hover:text-site-accent"
                >
                    <ArrowLeft className="size-4" aria-hidden="true" />
                    All my orders
                </Link>

                <section className="mt-4 rounded-2xl bg-site-surface p-5 shadow-sm md:p-6">
                    <div className="flex items-start justify-between gap-3">
                        <div className="min-w-0">
                            <p className="font-mono text-base font-bold tracking-wide text-site-text md:text-lg">
                                {order.order_number}
                            </p>
                            <p className="mt-1 text-sm text-site-muted">
                                Placed {order.placed_at_label}
                            </p>
                        </div>
                        <span
                            className={cn(
                                'inline-flex items-center rounded-full px-2.5 py-1 text-xs font-bold',
                                ORDER_STATUS_BADGE[order.status],
                            )}
                        >
                            {order.status_label}
                        </span>
                    </div>

                    <dl className="mt-4 grid gap-2 text-sm">
                        <div className="flex items-center justify-between gap-3">
                            <dt className="text-site-muted">Order type</dt>
                            <dd className="font-semibold text-site-text">
                                {order.type_label}
                            </dd>
                        </div>
                        {order.mode_label ? (
                            <div className="flex items-center justify-between gap-3">
                                <dt className="text-site-muted">Mode</dt>
                                <dd className="font-semibold text-site-text">
                                    {order.mode_label}
                                </dd>
                            </div>
                        ) : null}
                        <div className="flex items-center justify-between gap-3">
                            <dt className="text-site-muted">Meals</dt>
                            <dd className="font-semibold text-site-text">
                                {order.meals_label} · {order.days}{' '}
                                {order.days === 1 ? 'day' : 'days'}
                            </dd>
                        </div>
                        <div className="flex items-center justify-between gap-3">
                            <dt className="text-site-muted">Schedule</dt>
                            <dd className="flex items-center gap-1.5 font-semibold text-site-text">
                                <CalendarDays
                                    className="size-4 text-site-accent"
                                    aria-hidden="true"
                                />
                                {formatDayLabel(order.start_date)} →{' '}
                                {formatDayLabel(order.end_date)}
                            </dd>
                        </div>
                        {order.days > 1 ? (
                            <div className="flex items-center justify-between gap-3">
                                <dt className="text-site-muted">Progress</dt>
                                <dd className="font-semibold text-site-text">
                                    Day {order.progress.day} of{' '}
                                    {order.progress.days}
                                </dd>
                            </div>
                        ) : null}
                        {order.meal_credits > 0 ? (
                            <div className="flex items-center justify-between gap-3">
                                <dt className="flex items-center gap-1.5 text-site-muted">
                                    <Gift
                                        className="size-4 text-site-accent"
                                        aria-hidden="true"
                                    />
                                    Meal credits
                                </dt>
                                <dd className="font-semibold text-site-text">
                                    You have {order.meal_credits} meal{' '}
                                    {order.meal_credits === 1
                                        ? 'credit'
                                        : 'credits'}
                                </dd>
                            </div>
                        ) : null}
                        <div className="flex items-center justify-between gap-3 border-t border-site-muted/20 pt-2">
                            <dt className="font-bold text-site-text">Total</dt>
                            <dd className="text-lg font-extrabold text-site-accent">
                                {order.total}
                            </dd>
                        </div>
                    </dl>
                </section>

                <section className="mt-4 rounded-2xl bg-site-surface p-5 shadow-sm md:p-6">
                    <h2 className="flex items-center gap-2 text-sm font-bold text-site-text">
                        <ReceiptText
                            className="size-4 text-site-accent"
                            aria-hidden="true"
                        />
                        Payment
                    </h2>
                    {order.payment ? (
                        <div className="mt-3 flex flex-wrap items-center justify-between gap-2 text-sm">
                            <p className="font-semibold text-site-text">
                                {order.payment.method_label}
                            </p>
                            <span
                                className={cn(
                                    'inline-flex items-center rounded-full px-2.5 py-1 text-xs font-bold',
                                    PAYMENT_STATUS_BADGE[
                                        order.payment.status
                                    ],
                                )}
                            >
                                {order.payment.status_label}
                            </span>
                            <p className="font-semibold text-site-text">
                                {order.payment.amount}
                            </p>
                        </div>
                    ) : (
                        <p className="mt-3 text-sm text-site-muted">
                            Payment details to follow.
                        </p>
                    )}
                </section>

                <section className="mt-8">
                    <h2 className="font-site-display text-lg font-bold text-site-text md:text-xl">
                        Deliveries
                    </h2>

                    {order.deliveries.length === 0 ? (
                        <p className="mt-3 rounded-2xl bg-site-surface p-5 text-sm text-site-muted shadow-sm">
                            No deliveries are scheduled on this order yet.
                        </p>
                    ) : (
                        <ol className="mt-4 grid gap-5">
                            {deliveryDays.map((day) => (
                                <li key={day.date}>
                                    <h3 className="text-sm font-bold text-site-text">
                                        {formatDayLabel(day.date)}
                                    </h3>
                                    <ul className="mt-2 grid gap-3">
                                        {day.slots.map((slot) => (
                                            <li
                                                key={slot.id}
                                                className="rounded-2xl bg-site-surface p-4 shadow-sm"
                                            >
                                                <div className="flex items-center justify-between gap-3">
                                                    <p className="inline-flex items-center gap-1.5 text-sm font-bold text-site-text">
                                                        <MealIcon
                                                            meal={slot.meal}
                                                        />
                                                        {slot.meal_label}
                                                    </p>
                                                    <span
                                                        className={cn(
                                                            'inline-flex items-center rounded-full px-2.5 py-1 text-xs font-bold',
                                                            DELIVERY_STATUS_BADGE[
                                                                slot.status
                                                            ],
                                                        )}
                                                    >
                                                        {slot.status_label}
                                                    </span>
                                                </div>

                                                <ul className="mt-3 grid gap-2">
                                                    {slot.items.map(
                                                        (item, index) => (
                                                            <li
                                                                key={`${item.name}-${index}`}
                                                                className="flex items-center gap-3"
                                                            >
                                                                <DishImage
                                                                    dish={{
                                                                        name: item.name,
                                                                        image_path:
                                                                            item.image_path,
                                                                    }}
                                                                    className="size-11 shrink-0"
                                                                />
                                                                <div className="min-w-0 flex-1">
                                                                    <p className="truncate text-sm font-semibold text-site-text">
                                                                        {
                                                                            item.name
                                                                        }
                                                                        {item.quantity >
                                                                        1 ? (
                                                                            <span className="ml-1 font-normal text-site-muted">
                                                                                ×{' '}
                                                                                {
                                                                                    item.quantity
                                                                                }
                                                                            </span>
                                                                        ) : null}
                                                                    </p>
                                                                    <p className="text-xs text-site-muted">
                                                                        {
                                                                            item.calories
                                                                        }{' '}
                                                                        kcal ·{' '}
                                                                        {
                                                                            item.price
                                                                        }
                                                                    </p>
                                                                </div>
                                                            </li>
                                                        ),
                                                    )}
                                                </ul>

                                                {slot.tracking_link ? (
                                                    <a
                                                        href={
                                                            slot.tracking_link
                                                        }
                                                        target="_blank"
                                                        rel="noopener noreferrer"
                                                        className="mt-3 inline-flex min-h-11 items-center gap-1.5 rounded-full bg-site-accent px-4 text-sm font-bold text-site-on-accent transition-colors hover:bg-site-accent-strong focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-site-accent"
                                                    >
                                                        <Truck
                                                            className="size-4"
                                                            aria-hidden="true"
                                                        />
                                                        Track delivery
                                                    </a>
                                                ) : null}

                                                {slot.status ===
                                                'pending' ? (
                                                    <div className="mt-3">
                                                        <PendingDeliveryActions
                                                            orderNumber={
                                                                order.order_number
                                                            }
                                                            slot={slot}
                                                            dishes={dishes}
                                                        />
                                                    </div>
                                                ) : null}

                                                {slot.status ===
                                                'skipped' ? (
                                                    <div className="mt-3">
                                                        <SkippedDeliveryActions
                                                            orderNumber={
                                                                order.order_number
                                                            }
                                                            slot={slot}
                                                        />
                                                    </div>
                                                ) : null}
                                            </li>
                                        ))}
                                    </ul>
                                </li>
                            ))}
                        </ol>
                    )}
                </section>
            </div>
        </>
    );
}
