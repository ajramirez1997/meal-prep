/**
 * Types for the ordering wizard and its server contract. Everything the
 * browser shows about prices and dates comes from the /order/preview
 * endpoint — the client never computes its own money or schedule.
 */

/** One step of the wizard, in spec order. */
export const ORDER_STEPS = [
    'Order type',
    'Schedule',
    'Meals',
    'Food',
    'Details',
    'Review',
    'Payment',
] as const;

/** Total number of wizard screens (used by the progress bar). */
export const ORDER_STEP_COUNT = ORDER_STEPS.length;

export type OrderTypeValue = 'single' | 'subscription';

export type MealSelectionValue = 'lunch' | 'dinner' | 'both';

/** One meal slot inside a delivery day. */
export type MealSlotValue = 'lunch' | 'dinner';

export type OrderModeValue = 'menu' | 'calorie';

export type PaymentMethodValue = 'cod' | 'gcash' | 'bank_transfer';

/** A dish as sent to the ordering wizard (numeric price for calorie math). */
export type OrderDish = {
    id: number;
    name: string;
    slug: string;
    description: string;
    price: number;
    price_label: string;
    calories: number;
    protein: number;
    carbs: number;
    fat: number;
    available_for: string[];
    diet_tags: string[];
    image_path: string | null;
};

/** An admin-defined calorie tier for the calorie planning mode. */
export type OrderTier = {
    id: number;
    label: string;
    calories: number;
    protein_target: number | null;
};

/** Tiers grouped by the meals selection they cover. */
export type OrderTiers = {
    lunch: OrderTier[];
    dinner: OrderTier[];
    both: OrderTier[];
};

/** A delivery area with its numeric fee (for local math) and label. */
export type OrderArea = {
    id: number;
    name: string;
    province: string | null;
    fee: number;
    fee_label: string;
};

/** The server-computed price summary. */
export type PreviewBreakdown = {
    subtotal: number;
    deliveryFee: number;
    discount: number;
    total: number;
};

/** The /order/preview response shape. */
export type PreviewResponse = {
    breakdown: PreviewBreakdown;
    deliveryDates: string[];
    firstMealSlotCount: number;
    missingSlots: number;
    warnings: string[];
    /**
     * Why the promo code on this preview is not priced in, field-level for
     * the review step's promo row. Null when no code was sent or it is valid.
     */
    promoError: string | null;
};

/**
 * The dish ids chosen for one delivery day, keyed by meal slot. This is the
 * wire shape too: selections are per day ("YYYY-MM-DD" -> { lunch, dinner }),
 * never per day-and-meal.
 */
export type DaySelection = Partial<Record<MealSlotValue, number>>;

/** Per-day selections: "YYYY-MM-DD" -> the day's dish ids. */
export type SelectionMap = Record<string, DaySelection>;

/** One scheduled date + meal slot pair (a dish-picker target). */
export type SlotTab = {
    date: string;
    slot: MealSlotValue;
};

/** The wizard's persistent state, mirrored to sessionStorage on change. */
export type WizardState = {
    step: number;
    type: OrderTypeValue;
    mode: OrderModeValue;
    days: number;
    startDate: string;
    meals: MealSelectionValue;
    tierId: number | null;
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
    /** Draft promo input on the review step — only "promoApplied" is priced. */
    promo: string;
    /** The promo code the customer applied; empty when none. */
    promoApplied: string;
    paymentMethod: PaymentMethodValue | '';
};

/** Builds a fresh wizard state from the page props. */
export function initialWizardState(props: {
    mode: string;
    suggestStart: string;
    subscriptionDayOptions: number[];
    userName: string;
    userPhone: string;
    userAddress: string;
    userLandmark: string;
    userAreaId: number | null;
    userDeliveryWindow: string;
    userAllergies: string;
}): WizardState {
    return {
        step: 0,
        type: 'single',
        mode: props.mode === 'calorie' ? 'calorie' : 'menu',
        days: props.subscriptionDayOptions[0] ?? 7,
        startDate: props.suggestStart,
        meals: 'lunch',
        tierId: null,
        areaId: props.userAreaId,
        selections: {},
        contact: {
            contactName: props.userName,
            phone: props.userPhone,
            address: props.userAddress,
            landmark: props.userLandmark,
            deliveryWindow: props.userDeliveryWindow,
            notes: '',
            allergies: props.userAllergies,
        },
        promo: '',
        promoApplied: '',
        paymentMethod: '',
    };
}

/** The storage key for one storefront's in-progress order. */
export function wizardStorageKey(sitePath: string): string {
    return `meal-prep-order-wizard:${sitePath}`;
}

/** Server-side validation errors keyed by field. */
export type OrderErrors = Record<string, string>;

/** The meal slots covered by a meals selection, in plan order. */
export function slotsOf(meals: MealSelectionValue): MealSlotValue[] {
    return meals === 'both' ? ['lunch', 'dinner'] : [meals];
}

/** The dish id picked for one day + slot, or null when empty. */
export function slotDish(
    selections: SelectionMap,
    date: string,
    slot: MealSlotValue,
): number | null {
    return selections[date]?.[slot] ?? null;
}

/**
 * Writes an explicitly requested dish (the ?dish= param on the dish page's
 * "Order now") into the plan's first slot. An explicit customer choice
 * always wins: it overwrites whatever the slot already holds — a restored
 * draft or a calorie auto-fill suggestion — and ignores the calorie
 * tolerance band, which is advisory only.
 */
export function withPreselectedDish(
    selections: SelectionMap,
    deliveryDates: string[],
    meals: MealSelectionValue,
    dishId: number,
): SelectionMap {
    const date = deliveryDates[0];

    if (date === undefined) {
        return selections;
    }

    const slot = slotsOf(meals)[0];

    if (slot === undefined) {
        return selections;
    }

    return withSlotDish(selections, date, slot, dishId);
}

/** Writes one day + slot dish id into a fresh selections map. */
export function withSlotDish(
    selections: SelectionMap,
    date: string,
    slot: MealSlotValue,
    dishId: number,
): SelectionMap {
    return {
        ...selections,
        [date]: { ...selections[date], [slot]: dishId },
    };
}

/** How many meal slots of the plan are still empty. */
export function countEmptySlots(
    selections: SelectionMap,
    deliveryDates: string[],
    meals: MealSelectionValue,
): number {
    let empty = 0;

    for (const date of deliveryDates) {
        for (const slot of slotsOf(meals)) {
            if (selections[date]?.[slot] === undefined) {
                empty++;
            }
        }
    }

    return empty;
}

/** Whether every slot of the day already has a dish. */
export function dayIsFilled(
    selections: SelectionMap,
    date: string,
    meals: MealSelectionValue,
): boolean {
    return slotsOf(meals).every(
        (slot) => selections[date]?.[slot] !== undefined,
    );
}

/** Shuffles a copy of the list (Fisher-Yates) for the varied auto-fill. */
function shuffled<T>(items: T[]): T[] {
    const deck = [...items];

    for (let index = deck.length - 1; index > 0; index--) {
        const swap = Math.floor(Math.random() * (index + 1));
        [deck[index], deck[swap]] = [deck[swap], deck[index]];
    }

    return deck;
}

/**
 * Fills every empty slot of the plan with variety: the eligible dishes are
 * shuffled once per slot and dealt round-robin, so no dish repeats until
 * the pool is exhausted (then the deal restarts). In calorie mode the deal
 * is restricted to the ±25% tolerance band around the tier's per-slot
 * target, falling back to the full slot pool when the band is empty.
 * Already-chosen slots are never touched.
 */
export function autoFillPlan(options: {
    selections: SelectionMap;
    deliveryDates: string[];
    meals: MealSelectionValue;
    dishes: OrderDish[];
    mode: OrderModeValue;
    tier: OrderTier | null;
}): SelectionMap {
    const { selections, deliveryDates, meals, dishes, mode, tier } = options;

    const target =
        mode === 'calorie' && tier !== null ? perSlotTarget(tier, meals) : null;

    const decks = new Map<MealSlotValue, OrderDish[]>();
    const cursors = new Map<MealSlotValue, number>();

    let result = selections;

    for (const date of deliveryDates) {
        for (const slot of slotsOf(meals)) {
            if (result[date]?.[slot] !== undefined) {
                continue;
            }

            let pool = dishesForSlot(dishes, slot);

            if (target !== null) {
                const tolerance = target * 0.25;
                const inBand = pool.filter(
                    (dish) => Math.abs(dish.calories - target) <= tolerance,
                );

                if (inBand.length > 0) {
                    pool = inBand;
                }
            }

            if (pool.length === 0) {
                continue;
            }

            if (!decks.has(slot)) {
                decks.set(slot, shuffled(pool));
            }

            const deck = decks.get(slot) as OrderDish[];
            const cursor = cursors.get(slot) ?? 0;

            result = withSlotDish(
                result,
                date,
                slot,
                deck[cursor % deck.length].id,
            );
            cursors.set(slot, cursor + 1);
        }
    }

    return result;
}

/** Which meals selection group a slot's tier target belongs to. */
export function perSlotTarget(tier: OrderTier, meals: MealSelectionValue): number {
    return meals === 'both' ? tier.calories / 2 : tier.calories;
}

/** Dishes orderable for a meal slot (null available_for means both). */
export function dishesForSlot(dishes: OrderDish[], slot: MealSlotValue): OrderDish[] {
    return dishes.filter(
        (dish) =>
            dish.available_for.length === 0 ||
            dish.available_for.includes(slot),
    );
}

/** Alternatives within ±25% of the slot's calorie target, excluding one. */
export function swapAlternatives(
    dishes: OrderDish[],
    target: number,
    excludeId: number | null,
): OrderDish[] {
    const tolerance = target * 0.25;

    return dishes.filter(
        (dish) =>
            dish.id !== excludeId &&
            Math.abs(dish.calories - target) <= tolerance,
    );
}

/** Formats an amount in centavo precision with the peso sign. */
export function formatPeso(amount: number): string {
    return `₱${amount.toLocaleString('en-PH', {
        minimumFractionDigits: 2,
        maximumFractionDigits: 2,
    })}`;
}

/** Formats "2026-01-05" as a short weekday + date label. */
export function formatDayLabel(date: string): string {
    const parsed = new Date(`${date}T00:00:00`);

    if (Number.isNaN(parsed.getTime())) {
        return date;
    }

    return parsed.toLocaleDateString('en-US', {
        weekday: 'short',
        month: 'short',
        day: 'numeric',
    });
}
