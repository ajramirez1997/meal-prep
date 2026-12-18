<?php

namespace App\Http\Controllers;

use App\Enums\DeliveryStatus;
use App\Enums\MealSelection;
use App\Enums\MealSlot;
use App\Enums\Storefront;
use App\Models\BusinessClosure;
use App\Models\Delivery;
use App\Models\Dish;
use App\Models\Order;
use App\Models\User;
use App\Support\Site;
use Carbon\CarbonInterface;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The customer "My Orders" area: order history for the current storefront,
 * the day-by-day delivery timeline with tracking links, and the
 * client-approved skip-and-credit feature for pending slots: skipping a
 * delivery at least 48 hours out earns a meal credit, and a credit can be
 * spent to put that meal back on the plan on any future day and slot.
 *
 * Ownership is enforced through App\Policies\OrderPolicy (auto-discovered
 * for the Order model). A failed check aborts with 404 — the same behavior
 * as the ordering flow's success page — so the existence of other
 * customers' order numbers is never revealed.
 *
 * @phpstan-type ProgressData array{completed: int, total: int, day: int, days: int}
 * @phpstan-type PaymentSummary array{method_label: string, status: string, status_label: string, amount: string}
 * @phpstan-type OrderSummary array{order_number: string, storefront: string, storefront_label: string, type_label: string, mode_label: string|null, status: string, status_label: string, meals_label: string, days: int, start_date: string, end_date: string, total: string, placed_at_label: string, progress: ProgressData, next_delivery_date: string|null, payment: PaymentSummary|null}
 * @phpstan-type DishOption array{id: int, name: string, price_label: string}
 * @phpstan-type DeliveryItemSummary array{dish_id: int|null, name: string, quantity: int, price: string, calories: int, image_path: string|null}
 * @phpstan-type DeliverySummary array{id: int, date: string, meal: string, meal_label: string, status: string, status_label: string, skip_credit: bool, tracking_link: string|null, items: list<DeliveryItemSummary>}
 * @phpstan-type OrderDetail array{order_number: string, placed_at_label: string, status: string, status_label: string, type_label: string, mode_label: string|null, meals_label: string, days: int, start_date: string, end_date: string, total: string, meal_credits: int, progress: ProgressData, payment: PaymentSummary|null, deliveries: list<DeliverySummary>}
 */
class MyOrdersController extends Controller
{
    /**
     * Order history for the signed-in customer, for the storefront they are
     * browsing, newest first. Progress ("Day 3 of 7"), the next pending
     * delivery and the latest payment are computed server-side so the
     * client only displays values.
     */
    public function index(Request $request): Response
    {
        $site = Site::current();

        abort_if($site === null, 404);

        $user = $request->user();

        abort_unless($user instanceof User, 403);

        $orders = Order::query()
            ->where('user_id', $user->getKey())
            ->forStorefront(Storefront::from($site->key()))
            ->with(['deliveries', 'payments'])
            ->orderByDesc('created_at')
            ->paginate(10)
            ->through(fn (Order $order): array => $this->summary($order));

        return Inertia::render('site/orders', [
            'orders' => $orders,
        ]);
    }

    /**
     * One order in full: header, payment summary and the day-by-day
     * delivery timeline with item snapshots and tracking links. Owner-only;
     * anyone else gets a 404.
     */
    public function show(Request $request, string $orderNumber): Response
    {
        $site = Site::current();

        abort_if($site === null, 404);

        $user = $request->user();

        abort_unless($user instanceof User, 403);

        $order = Order::query()
            ->where('order_number', $orderNumber)
            ->with(['deliveries.items.dish', 'payments'])
            ->first();

        abort_if($order === null, 404);

        // The policy decides ownership; 404 instead of 403 so foreign order
        // numbers look like any other missing page.
        abort_unless($user->can('view', $order), 404);

        return Inertia::render('site/order-show', [
            'order' => $this->detail($order),
            'dishes' => $this->dishOptions(),
        ]);
    }

    /**
     * The client-approved skip feature: a customer may skip a single
     * upcoming delivery while it is still pending, earning one meal credit.
     * Only the owner can do it, the delivery must belong to the order in
     * the URL, and deliveries that are already preparing / out for delivery
     * / delivered / skipped / cancelled are rejected. The kitchen also
     * needs 48 hours of notice: the delivery date must be at least two
     * days out in store time (Asia/Manila), so last-minute skips are
     * blocked with a pointer to support. Nothing else about the order
     * changes.
     */
    public function skipDelivery(Request $request, string $orderNumber, Delivery $delivery): RedirectResponse
    {
        $this->resolveOwnedOrder($request, $orderNumber, $delivery);

        if ($delivery->status !== DeliveryStatus::Pending) {
            throw ValidationException::withMessages([
                'delivery' => 'Only deliveries that are still pending can be skipped.',
            ]);
        }

        $skipCutoff = now('Asia/Manila')->addDays(2)->startOfDay();

        if (Carbon::parse($delivery->delivery_date)->startOfDay()->lt($skipCutoff)) {
            throw ValidationException::withMessages([
                'delivery' => 'Skips need 48 hours notice — contact us for urgent changes.',
            ]);
        }

        $delivery->update([
            'status' => DeliveryStatus::Skipped,
            'skip_credit' => true,
            'notes' => sprintf(
                'Skipped by the customer on %s — kept as a meal credit.',
                now('Asia/Manila')->format('M j, Y g:ia'),
            ),
        ]);

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => sprintf(
                'Got it — your %s delivery on %s was skipped and saved as a meal credit.',
                mb_strtolower($delivery->meal->label()),
                Carbon::parse($delivery->delivery_date)->format('M j, Y'),
            ),
        ]);

        return back();
    }

    /**
     * Spend a meal credit: put a skipped, credit-holding delivery back on
     * the plan on any future day and either meal slot. Only the owner can
     * do it, the delivery must belong to the order in the URL, and only
     * skipped deliveries that actually hold a credit qualify. The chosen
     * day follows the same rules as a reschedule: tomorrow or later in
     * store time (Asia/Manila), never a kitchen-closed day, and never a
     * date where the same meal slot already has a delivery on this order —
     * the slot may differ from the original (a lunch credit can become a
     * dinner). On success the delivery is pending again, the credit is
     * consumed and the tracking link is cleared; a move past the plan's
     * last day stretches the order's end date, matching the reschedule.
     */
    public function useCredit(Request $request, string $orderNumber, Delivery $delivery): RedirectResponse
    {
        $order = $this->resolveOwnedOrder($request, $orderNumber, $delivery);

        if ($delivery->status !== DeliveryStatus::Skipped || $delivery->skip_credit !== true) {
            throw ValidationException::withMessages([
                'delivery' => 'Only skipped deliveries holding a meal credit can be rescheduled.',
            ]);
        }

        $validated = $request->validate([
            'new_date' => ['required', 'date_format:Y-m-d'],
            'slot' => ['required', 'in:lunch,dinner'],
        ]);

        $newDate = Carbon::parse($validated['new_date'], 'Asia/Manila')->startOfDay();
        $newSlot = MealSlot::from($validated['slot']);

        // The earliest day a credit can be used on is tomorrow in store
        // time; same-day moves would clash with kitchen prep.
        $tomorrow = now('Asia/Manila')->addDay()->startOfDay();

        if ($newDate->lt($tomorrow)) {
            throw ValidationException::withMessages([
                'new_date' => 'The new date must be tomorrow or later.',
            ]);
        }

        $closed = BusinessClosure::query()
            ->whereDate('date', $newDate->toDateString())
            ->where(function ($query) use ($order): void {
                $query->whereNull('storefront')
                    ->orWhere('storefront', $order->storefront->value);
            })
            ->exists();

        if ($closed) {
            throw ValidationException::withMessages([
                'new_date' => 'The kitchen is closed on that date. Please pick another day.',
            ]);
        }

        $collides = $order->deliveries()
            ->where('id', '!=', $delivery->getKey())
            ->whereDate('delivery_date', $newDate->toDateString())
            ->where('meal', $newSlot)
            ->exists();

        if ($collides) {
            throw ValidationException::withMessages([
                'new_date' => 'You already have a delivery for that meal on that date.',
            ]);
        }

        DB::transaction(function () use ($delivery, $newDate, $newSlot): void {
            $delivery->update([
                'delivery_date' => $newDate->toDateString(),
                'meal' => $newSlot,
                'status' => DeliveryStatus::Pending,
                'skip_credit' => false,
                'tracking_link' => null,
                'notes' => sprintf(
                    'Meal credit used by the customer on %s.',
                    now('Asia/Manila')->format('M j, Y g:ia'),
                ),
            ]);
        });

        $lastDate = $order->deliveries()->max('delivery_date');

        if ($lastDate !== null && Carbon::parse($lastDate)->startOfDay()->gt(Carbon::parse($order->end_date)->startOfDay())) {
            $order->update(['end_date' => Carbon::parse($lastDate)->toDateString()]);
        }

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => sprintf(
                'Got it — your meal credit is now a %s delivery on %s.',
                mb_strtolower($newSlot->label()),
                $newDate->format('M j, Y'),
            ),
        ]);

        return back();
    }

    /**
     * Change the dish on one pending delivery: the delivery's item
     * snapshots are replaced with the new dish's current name, price and
     * macros, keeping the ordered quantity. Only the owner can do it, the
     * delivery must belong to the order in the URL, and deliveries that are
     * already preparing / out for delivery / delivered / skipped /
     * cancelled are rejected — their history stays frozen. The order's
     * totals are untouched; the delivery's updated_at tells the story.
     */
    public function changeDish(Request $request, string $orderNumber, Delivery $delivery): RedirectResponse
    {
        $order = $this->resolveOwnedOrder($request, $orderNumber, $delivery);

        if ($delivery->status !== DeliveryStatus::Pending) {
            throw ValidationException::withMessages([
                'delivery' => 'Only deliveries that are still pending can be changed.',
            ]);
        }

        $validated = $request->validate([
            'dish_id' => ['required', 'integer'],
        ]);

        $dish = Dish::query()->active()->find((int) $validated['dish_id']);

        if ($dish === null) {
            throw ValidationException::withMessages([
                'dish_id' => 'The selected dish is no longer available.',
            ]);
        }

        // One dish per delivery slot in this plan; a swap keeps the
        // ordered quantity and reprices the line at the new dish's price.
        $quantity = max(1, (int) $delivery->items()->sum('quantity'));

        DB::transaction(function () use ($delivery, $dish, $quantity): void {
            $delivery->items()->delete();

            $delivery->items()->create([
                'dish_id' => $dish->getKey(),
                'dish_name' => $dish->name,
                'unit_price' => $dish->price,
                'quantity' => $quantity,
                'calories' => (int) $dish->calories,
                'protein' => $dish->protein,
                'carbs' => $dish->carbs,
                'fat' => $dish->fat,
                'line_total' => round($quantity * (float) $dish->price, 2),
            ]);
        });

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => sprintf(
                'Got it — your %s delivery on %s now serves %s.',
                mb_strtolower($delivery->meal->label()),
                Carbon::parse($delivery->delivery_date)->format('M j, Y'),
                $dish->name,
            ),
        ]);

        return back();
    }

    /**
     * Move one pending delivery to another date: tomorrow or later in
     * store time (Asia/Manila), never on a kitchen-closed day (global
     * closures plus this storefront's own), and never onto a date where
     * the same meal slot already has a delivery on this order. A move past
     * the plan's last day stretches the order's end date to match, agreed
     * with the client. Nothing else about the order changes.
     */
    public function reschedule(Request $request, string $orderNumber, Delivery $delivery): RedirectResponse
    {
        $order = $this->resolveOwnedOrder($request, $orderNumber, $delivery);

        if ($delivery->status !== DeliveryStatus::Pending) {
            throw ValidationException::withMessages([
                'delivery' => 'Only deliveries that are still pending can be moved.',
            ]);
        }

        $validated = $request->validate([
            'new_date' => ['required', 'date_format:Y-m-d'],
        ]);

        $newDate = Carbon::parse($validated['new_date'], 'Asia/Manila')->startOfDay();

        // The earliest slot a delivery can move to is tomorrow in store
        // time; same-day moves would clash with kitchen prep.
        $tomorrow = now('Asia/Manila')->addDay()->startOfDay();

        if ($newDate->lt($tomorrow)) {
            throw ValidationException::withMessages([
                'new_date' => 'The new date must be tomorrow or later.',
            ]);
        }

        $closed = BusinessClosure::query()
            ->whereDate('date', $newDate->toDateString())
            ->where(function ($query) use ($order): void {
                $query->whereNull('storefront')
                    ->orWhere('storefront', $order->storefront->value);
            })
            ->exists();

        if ($closed) {
            throw ValidationException::withMessages([
                'new_date' => 'The kitchen is closed on that date. Please pick another day.',
            ]);
        }

        $collides = $order->deliveries()
            ->where('id', '!=', $delivery->getKey())
            ->whereDate('delivery_date', $newDate->toDateString())
            ->where('meal', $delivery->meal)
            ->exists();

        if ($collides) {
            throw ValidationException::withMessages([
                'new_date' => 'You already have a delivery for that meal on that date.',
            ]);
        }

        $delivery->update(['delivery_date' => $newDate->toDateString()]);

        $lastDate = $order->deliveries()->max('delivery_date');

        if ($lastDate !== null && Carbon::parse($lastDate)->startOfDay()->gt(Carbon::parse($order->end_date)->startOfDay())) {
            $order->update(['end_date' => Carbon::parse($lastDate)->toDateString()]);
        }

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => sprintf(
                'Got it — your %s delivery was moved to %s.',
                mb_strtolower($delivery->meal->label()),
                $newDate->format('M j, Y'),
            ),
        ]);

        return back();
    }

    /**
     * Restore a skipped delivery back to pending, so a customer who
     * skipped a meal can put it (or another dish) back on their plan on
     * the original day and slot. Only the owner can do it, the delivery
     * must belong to the order in the URL, and only skipped slots qualify
     * — pending, preparing, out for delivery, delivered and cancelled
     * slots are rejected. Restoring is free and consumes nothing: any
     * meal credit the skip earned is simply cleared, since the delivery
     * is back on the plan where it was.
     */
    public function restore(Request $request, string $orderNumber, Delivery $delivery): RedirectResponse
    {
        $this->resolveOwnedOrder($request, $orderNumber, $delivery);

        if ($delivery->status !== DeliveryStatus::Skipped) {
            throw ValidationException::withMessages([
                'delivery' => 'Only skipped deliveries can be restored.',
            ]);
        }

        $delivery->update([
            'status' => DeliveryStatus::Pending,
            'skip_credit' => false,
            'notes' => sprintf(
                'Restored by the customer on %s.',
                now('Asia/Manila')->format('M j, Y g:ia'),
            ),
        ]);

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => sprintf(
                'Got it — your %s delivery on %s is back on your plan.',
                mb_strtolower($delivery->meal->label()),
                Carbon::parse($delivery->delivery_date)->format('M j, Y'),
            ),
        ]);

        return back();
    }

    /**
     * The order behind a My Orders delivery action, after ownership
     * checks: the order must exist, belong to the customer (via
     * App\Policies\OrderPolicy) and own the delivery from the URL. A
     * failed check aborts with 404 — the same behavior as the ordering
     * flow's success page — so foreign order numbers and guessed delivery
     * ids are indistinguishable from missing pages.
     */
    private function resolveOwnedOrder(Request $request, string $orderNumber, Delivery $delivery): Order
    {
        $site = Site::current();

        abort_if($site === null, 404);

        $user = $request->user();

        abort_unless($user instanceof User, 403);

        $order = Order::query()->where('order_number', $orderNumber)->first();

        abort_if($order === null, 404);

        abort_unless($user->can('view', $order), 404);

        // The delivery must actually be part of this order, not one the
        // customer guessed an id for.
        abort_unless($delivery->order_id === (int) $order->getKey(), 404);

        return $order;
    }

    /**
     * The lean dish list behind the change-dish editor: every active dish,
     * sorted by name and capped so the page payload stays small. Prices
     * are formatted server-side; the client only displays values.
     *
     * @return list<DishOption>
     */
    private function dishOptions(): array
    {
        $dishes = Dish::query()
            ->active()
            ->orderBy('name')
            ->limit(100)
            ->get();

        $options = [];

        foreach ($dishes as $dish) {
            $options[] = [
                'id' => (int) $dish->getKey(),
                'name' => $dish->name,
                'price_label' => '₱'.number_format((float) $dish->price, 2),
            ];
        }

        return $options;
    }

    /**
     * The order's placement moment. Legacy seeded rows carry a NULL
     * created_at, so callers render a fallback instead of crashing.
     */
    private function placedAt(Order $order): ?CarbonInterface
    {
        $value = $order->getAttribute('created_at');

        return $value instanceof CarbonInterface ? $value : null;
    }

    /**
     * The lean order card for the history list.
     *
     * @return OrderSummary
     */
    private function summary(Order $order): array
    {
        return [
            'order_number' => $order->order_number,
            'storefront' => $order->storefront->value,
            'storefront_label' => $order->storefront->label(),
            'type_label' => $order->type->label(),
            'mode_label' => $order->mode?->label(),
            'status' => $order->status->value,
            'status_label' => $order->status->label(),
            'meals_label' => $order->meals->label(),
            'days' => $order->days,
            'start_date' => Carbon::parse($order->start_date)->toDateString(),
            'end_date' => Carbon::parse($order->end_date)->toDateString(),
            'total' => '₱'.number_format((float) $order->total, 2),
            'placed_at_label' => $this->placedAt($order)?->format('M j, Y') ?? '—',
            'progress' => $this->progress($order),
            'next_delivery_date' => $this->nextDeliveryDate($order),
            'payment' => $this->paymentSummary($order),
        ];
    }

    /**
     * The full order payload for the detail page.
     *
     * @return OrderDetail
     */
    private function detail(Order $order): array
    {
        $deliveries = [];

        foreach ($order->deliveries as $delivery) {
            $deliveries[] = [
                'id' => $delivery->getKey(),
                'date' => Carbon::parse($delivery->delivery_date)->toDateString(),
                'meal' => $delivery->meal->value,
                'meal_label' => $delivery->meal->label(),
                'status' => $delivery->status->value,
                'status_label' => $delivery->status->label(),
                'skip_credit' => $delivery->skip_credit,
                'tracking_link' => $delivery->tracking_link,
                'items' => $this->deliveryItems($delivery),
            ];
        }

        return [
            'order_number' => $order->order_number,
            'placed_at_label' => $this->placedAt($order)?->format('M j, Y') ?? '—',
            'status' => $order->status->value,
            'status_label' => $order->status->label(),
            'type_label' => $order->type->label(),
            'mode_label' => $order->mode?->label(),
            'meals_label' => $order->meals->label(),
            'days' => $order->days,
            'start_date' => Carbon::parse($order->start_date)->toDateString(),
            'end_date' => Carbon::parse($order->end_date)->toDateString(),
            'total' => '₱'.number_format((float) $order->total, 2),
            'meal_credits' => $this->mealCredits($order),
            'progress' => $this->progress($order),
            'payment' => $this->paymentSummary($order),
            'deliveries' => $deliveries,
        ];
    }

    /**
     * Delivery progress as "Day X of Y" data: completed delivery slots
     * (preparing, out for delivery or delivered) against the expected
     * count, plus the same number expressed in days.
     *
     * @return ProgressData
     */
    private function progress(Order $order): array
    {
        $completed = $order->deliveries
            ->filter(fn (Delivery $delivery): bool => in_array(
                $delivery->status->value,
                ['preparing', 'out_for_delivery', 'delivered'],
                true,
            ))
            ->count();

        $slotsPerDay = $order->meals === MealSelection::Both ? 2 : 1;

        return [
            'completed' => $completed,
            'total' => $order->expectedDeliveryCount(),
            'day' => (int) min($order->days, (int) ceil($completed / $slotsPerDay)),
            'days' => $order->days,
        ];
    }

    /**
     * The earliest delivery still waiting to be prepared, if any. Compared
     * as "Y-m-d" strings, which sort chronologically.
     */
    private function nextDeliveryDate(Order $order): ?string
    {
        $dates = [];

        foreach ($order->deliveries as $delivery) {
            if ($delivery->status !== DeliveryStatus::Pending) {
                continue;
            }

            $dates[] = Carbon::parse($delivery->delivery_date)->toDateString();
        }

        return $dates === [] ? null : min($dates);
    }

    /**
     * How many meal credits the customer holds on this order: one is
     * earned per approved skip and consumed when the credit is spent or
     * the delivery is restored.
     */
    private function mealCredits(Order $order): int
    {
        return $order->deliveries
            ->filter(fn (Delivery $delivery): bool => $delivery->status === DeliveryStatus::Skipped && $delivery->skip_credit)
            ->count();
    }

    /**
     * The latest payment on the order, as a display summary.
     *
     * @return PaymentSummary|null
     */
    private function paymentSummary(Order $order): ?array
    {
        $payment = $order->payments->sortByDesc('id')->first();

        if ($payment === null) {
            return null;
        }

        return [
            'method_label' => $payment->method->label(),
            'status' => $payment->status->value,
            'status_label' => $payment->status->label(),
            'amount' => '₱'.number_format((float) $payment->amount, 2),
        ];
    }

    /**
     * The dish snapshots of one delivery. Images resolve to the dish's
     * current photo; the snapshot keeps the name and price as ordered.
     *
     * @return list<DeliveryItemSummary>
     */
    private function deliveryItems(Delivery $delivery): array
    {
        $items = [];

        foreach ($delivery->items as $item) {
            $items[] = [
                'dish_id' => $item->dish_id === null ? null : (int) $item->dish_id,
                'name' => $item->dish_name,
                'quantity' => $item->quantity,
                'price' => '₱'.number_format((float) $item->line_total, 2),
                'calories' => (int) $item->calories,
                'image_path' => $item->dish?->image_path === null
                    ? null
                    : Storage::disk('public')->url($item->dish->image_path),
            ];
        }

        return $items;
    }
}
