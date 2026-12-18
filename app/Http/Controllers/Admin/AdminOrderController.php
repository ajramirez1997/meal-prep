<?php

namespace App\Http\Controllers\Admin;

use App\Enums\DeliveryStatus;
use App\Enums\MealSelection;
use App\Enums\MealSlot;
use App\Enums\OrderStatus;
use App\Enums\OrderType;
use App\Enums\PaymentStatus;
use App\Enums\Storefront;
use App\Http\Controllers\Controller;
use App\Models\Delivery;
use App\Models\Order;
use App\Models\OrderStatusLog;
use App\Models\Payment;
use App\Models\User;
use App\Support\SettingsRepository;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * The admin Order List: every order across all three storefronts with the
 * server-enforced status transitions (confirm payment → ongoing, all
 * deliveries finished → completed, cancel), per-delivery delivery-status
 * controls (customers edit their own deliveries now — the admin operates
 * the same field), a day-by-day expandable delivery view,
 * filters/search/today view, printable kitchen and delivery sheets, a
 * formula-injection-safe CSV export and manual courier tracking links.
 *
 * Every status change is logged through order_status_logs with the acting
 * admin, exactly like the checkout does for its initial "Order placed"
 * entry. The client only renders server-computed values; the action
 * buttons mirror but never replace the server-side rules.
 *
 * @phpstan-type ProgressData array{done: int, total: int, day: int, days: int}
 * @phpstan-type PaymentSummary array{method_label: string, status: string, status_label: string, amount: string, reference: string|null}
 * @phpstan-type DeliveryItemSummary array{name: string, quantity: int, unit_price: string, line_total: string, calories: int}
 * @phpstan-type DeliveryRow array{id: int, date: string, meal: string, meal_label: string, status: string, status_label: string, delivered_at_label: string|null, tracking_link: string|null, items: list<DeliveryItemSummary>}
 * @phpstan-type OrderRow array{id: int, order_number: string, customer: string, email: string|null, storefront: string, storefront_label: string, type: string, type_label: string, days: int, start_date: string, end_date: string, meals: string, meals_label: string, status: string, status_label: string, total: string, placed_at_label: string, progress: ProgressData, payment: PaymentSummary|null, can_confirm_payment: bool, can_complete: bool, can_cancel: bool, deliveries: list<DeliveryRow>}
 * @phpstan-type StatusCounts array{all: int, unpaid: int, ongoing: int, completed: int, cancelled: int}
 * @phpstan-type FilterState array{status: string|null, storefront: string|null, type: string|null, meal: string|null, payment: string|null, view: string|null, q: string}
 * @phpstan-type StatusLogRow array{from: string|null, to: string, by: string|null, note: string|null, at: string|null}
 * @phpstan-type CustomerBlock array{name: string, email: string|null, phone: string, address: string, landmark: string|null, delivery_window: string|null, notes: string|null, allergies: string|null}
 * @phpstan-type OrderDetail array{id: int, order_number: string, status: string, status_label: string, placed_at_label: string, type: string, type_label: string, meals: string, meals_label: string, days: int, start_date: string, end_date: string, total: string, progress: ProgressData, customer: CustomerBlock, payment: PaymentSummary|null, can_confirm_payment: bool, can_complete: bool, can_cancel: bool, deliveries: list<DeliveryRow>, status_logs: list<StatusLogRow>}
 * @phpstan-type SheetRow array{name: string, quantity: int}
 * @phpstan-type KitchenGroup array{meal: string, meal_label: string, deliveries: int, rows: list<SheetRow>}
 * @phpstan-type KitchenSheetData array{date: string, date_label: string, generated_at_label: string, groups: list<KitchenGroup>}
 * @phpstan-type DeliverySheetRow array{order_number: string, meal_label: string, customer: string, phone: string, address: string, landmark: string|null, delivery_window: string|null, notes: string|null, items: list<SheetRow>}
 * @phpstan-type DeliverySheetData array{date: string, date_label: string, generated_at_label: string, rows: list<DeliverySheetRow>}
 */
class AdminOrderController extends Controller
{
    /**
     * Orders per page on the admin list.
     */
    private const PER_PAGE = 15;

    /**
     * Deliveries that still need kitchen or courier work. An order may
     * only be completed once none of these remain (delivered, skipped and
     * cancelled slots are all finished).
     *
     * @var list<DeliveryStatus>
     */
    private const ACTIVE_DELIVERY_STATUSES = [
        DeliveryStatus::Pending,
        DeliveryStatus::Preparing,
        DeliveryStatus::OutForDelivery,
    ];

    /**
     * Slots that still produce food on their scheduled day. Skipped and
     * cancelled deliveries are left off the kitchen and delivery sheets.
     *
     * @var list<DeliveryStatus>
     */
    private const COOKED_DELIVERY_STATUSES = [
        DeliveryStatus::Pending,
        DeliveryStatus::Preparing,
        DeliveryStatus::OutForDelivery,
        DeliveryStatus::Delivered,
    ];

    /**
     * Valid status filter values. "unclosed" (not completed/cancelled) is
     * included because the dashboard card links to it.
     *
     * @var list<string>
     */
    private const STATUS_FILTERS = ['unpaid', 'ongoing', 'completed', 'cancelled', 'unclosed'];

    /**
     * @var list<string>
     */
    private const TYPE_FILTERS = ['single', 'subscription'];

    /**
     * @var list<string>
     */
    private const MEAL_FILTERS = ['lunch', 'dinner'];

    /**
     * @var list<string>
     */
    private const PAYMENT_FILTERS = ['pending', 'confirmed'];

    /**
     * @var list<string>
     */
    private const VIEW_FILTERS = ['today', 'ending-soon'];

    /**
     * Settings key for the "subscriptions ending soon" window, in delivery
     * days — the same key the dashboard card uses.
     */
    private const ENDING_SOON_KEY = 'ending_soon_days';

    /**
     * Fallback window when the setting row is missing.
     */
    private const DEFAULT_ENDING_SOON_DAYS = 3;

    /**
     * First characters a spreadsheet app interprets as a formula. Exported
     * cells starting with one are neutralized with a leading apostrophe.
     *
     * @var list<string>
     */
    private const RISKY_CELL_PREFIXES = ['=', '+', '-', '@'];

    public function __construct(private readonly SettingsRepository $settings) {}

    /**
     * The filtered, paginated order list. All orders on the page carry
     * their deliveries (with item snapshots) eagerly, so the expandable
     * day-by-day rows need no extra round trip.
     */
    public function index(Request $request): Response
    {
        $filters = $this->filters($request);

        $orders = $this->filteredOrders($filters)
            ->with(['user', 'payments', 'deliveries.items'])
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate(self::PER_PAGE)
            ->withQueryString()
            ->through(fn (Order $order): array => $this->orderRow($order));

        return Inertia::render('admin/orders', [
            'orders' => $orders,
            'counts' => $this->counts($filters),
            'filters' => $filters,
        ]);
    }

    /**
     * One order in full: the customer block, payment summary, every
     * delivery with its item snapshots and tracking link, and the status
     * log history. This is where the confirm/complete/cancel/tracking
     * actions live.
     */
    public function show(Request $request, Order $order): Response
    {
        $order->load(['user', 'payments', 'deliveries.items', 'statusLogs.user']);

        return Inertia::render('admin/order-show', [
            'order' => $this->orderDetail($order),
        ]);
    }

    /**
     * Confirming the order's pending payment moves it from unpaid to
     * ongoing — the exact rule the spec requires. Only unpaid orders can
     * transition; anything else is a validation error. The payment, the
     * order and the status log are written atomically.
     */
    public function confirmPayment(Request $request, Order $order): RedirectResponse
    {
        $user = $request->user();

        abort_unless($user instanceof User, 403);

        if ($order->status !== OrderStatus::Unpaid) {
            throw ValidationException::withMessages([
                'payment' => 'Only unpaid orders can have their payment confirmed.',
            ]);
        }

        /** @var Payment|null $payment */
        $payment = $order->payments()
            ->where('status', PaymentStatus::Pending->value)
            ->orderByDesc('id')
            ->first();

        if ($payment === null) {
            throw ValidationException::withMessages([
                'payment' => 'This order has no pending payment to confirm.',
            ]);
        }

        DB::transaction(function () use ($payment, $order, $user): void {
            $payment->update([
                'status' => PaymentStatus::Confirmed,
                'confirmed_at' => now(),
                'confirmed_by' => $user->getKey(),
            ]);

            $order->update(['status' => OrderStatus::Ongoing]);

            $this->logTransition($order, OrderStatus::Unpaid, OrderStatus::Ongoing, $user, 'Payment confirmed');
        });

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => sprintf('Payment confirmed — %s is now ongoing.', $order->order_number),
        ]);

        return back();
    }

    /**
     * Mark an order completed: only once every delivery is finished (no
     * pending, preparing or out-for-delivery slots left, and at least one
     * delivery exists). Allowed from ongoing, or from unpaid as the
     * all-done edge case.
     */
    public function complete(Request $request, Order $order): RedirectResponse
    {
        $user = $request->user();

        abort_unless($user instanceof User, 403);

        if (! in_array($order->status, [OrderStatus::Unpaid, OrderStatus::Ongoing], true)) {
            throw ValidationException::withMessages([
                'order' => 'Completed and cancelled orders cannot be marked completed.',
            ]);
        }

        if ($order->deliveries()->doesntExist()) {
            throw ValidationException::withMessages([
                'order' => 'This order has no deliveries yet.',
            ]);
        }

        if ($order->deliveries()
            ->whereIn('status', $this->statusValues(self::ACTIVE_DELIVERY_STATUSES))
            ->exists()) {
            throw ValidationException::withMessages([
                'order' => 'All deliveries must be finished before the order can be completed.',
            ]);
        }

        $from = $order->status;

        DB::transaction(function () use ($order, $user, $from): void {
            $order->update(['status' => OrderStatus::Completed]);

            $this->logTransition($order, $from, OrderStatus::Completed, $user, 'All deliveries finished');
        });

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => sprintf('%s marked completed.', $order->order_number),
        ]);

        return back();
    }

    /**
     * Cancel an order from unpaid or ongoing. Completed orders cannot be
     * cancelled (they were delivered); cancelling twice is rejected too.
     */
    public function cancel(Request $request, Order $order): RedirectResponse
    {
        $user = $request->user();

        abort_unless($user instanceof User, 403);

        if (! in_array($order->status, [OrderStatus::Unpaid, OrderStatus::Ongoing], true)) {
            throw ValidationException::withMessages([
                'order' => 'Only unpaid or ongoing orders can be cancelled.',
            ]);
        }

        $from = $order->status;

        DB::transaction(function () use ($order, $user, $from): void {
            $order->update(['status' => OrderStatus::Cancelled]);

            $this->logTransition($order, $from, OrderStatus::Cancelled, $user, 'Order cancelled by admin');
        });

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => sprintf('%s cancelled.', $order->order_number),
        ]);

        return back();
    }

    /**
     * Save the manual courier tracking link on one of the order's
     * deliveries. Ownership is enforced: a delivery from another order is
     * a 404, exactly like the customer-facing skip flow.
     */
    public function saveTracking(Request $request, Order $order, Delivery $delivery): RedirectResponse
    {
        abort_unless($delivery->order_id === (int) $order->getKey(), 404);

        $data = $request->validate([
            'tracking_link' => ['nullable', 'string', 'max:500', 'url'],
        ]);

        $delivery->update(['tracking_link' => $data['tracking_link'] ?? null]);

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => sprintf(
                'Tracking link saved for the %s delivery on %s.',
                mb_strtolower($delivery->meal->label()),
                Carbon::parse($delivery->delivery_date)->format('M j, Y'),
            ),
        ]);

        return back();
    }

    /**
     * Set the delivery-level status of one of the order's deliveries.
     * Customers edit their own deliveries now, so this is the admin's
     * operating control over the same field: preparing, out for delivery,
     * delivered, skipped or cancelled — "pending" is never set directly,
     * it is simply the state a delivery starts in (and what skipped or
     * cancelled slots are NOT reverted to; a re-activated delivery keeps
     * moving forward through the five settable statuses).
     *
     * Audit trail: the order's own status does not change here, so the
     * delivery transition is written to the same order_status_logs table
     * with both statuses prefixed "delivery:" (from "delivery:pending" to
     * "delivery:delivered"), keeping every status change in the one
     * history timeline the order detail page already renders. The
     * delivered_at timestamp is stamped when a delivery is marked
     * delivered and cleared otherwise.
     */
    public function setDeliveryStatus(Request $request, Order $order, Delivery $delivery): RedirectResponse
    {
        $user = $request->user();

        abort_unless($user instanceof User, 403);
        abort_unless($delivery->order_id === (int) $order->getKey(), 404);

        $data = $request->validate([
            'status' => ['required', 'string', Rule::in([
                DeliveryStatus::Preparing->value,
                DeliveryStatus::OutForDelivery->value,
                DeliveryStatus::Delivered->value,
                DeliveryStatus::Skipped->value,
                DeliveryStatus::Cancelled->value,
            ])],
        ]);

        $to = DeliveryStatus::from($data['status']);

        if ($delivery->status === $to) {
            Inertia::flash('toast', [
                'type' => 'success',
                'message' => sprintf(
                    'The %s delivery on %s is already %s.',
                    mb_strtolower($delivery->meal->label()),
                    Carbon::parse($delivery->delivery_date)->format('M j, Y'),
                    mb_strtolower($to->label()),
                ),
            ]);

            return back();
        }

        $from = $delivery->status;

        DB::transaction(function () use ($delivery, $from, $to, $user): void {
            $delivery->update([
                'status' => $to,
                'delivered_at' => $to === DeliveryStatus::Delivered ? now() : null,
            ]);

            OrderStatusLog::create([
                'order_id' => $delivery->order_id,
                'from_status' => 'delivery:'.$from->value,
                'to_status' => 'delivery:'.$to->value,
                'user_id' => $user->getKey(),
                'note' => sprintf(
                    'Delivery %s %s updated by admin',
                    Carbon::parse($delivery->delivery_date)->format('M j, Y'),
                    mb_strtolower($delivery->meal->label()),
                ),
            ]);
        });

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => sprintf(
                'The %s delivery on %s is now %s.',
                mb_strtolower($delivery->meal->label()),
                Carbon::parse($delivery->delivery_date)->format('M j, Y'),
                mb_strtolower($to->label()),
            ),
        ]);

        return back();
    }

    /**
     * Streamed CSV download of the currently filtered list. Every cell is
     * guarded against spreadsheet formula injection: values starting with
     * "=", "+", "-" or "@" get a leading apostrophe (fputcsv then quotes
     * any field that needs it), so the file is data, never a formula.
     */
    public function export(Request $request): StreamedResponse
    {
        $filters = $this->filters($request);

        $orders = $this->filteredOrders($filters)
            ->with(['user', 'payments', 'deliveries'])
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->get();

        $filename = 'orders-'.now('Asia/Manila')->format('Ymd-His').'.csv';

        return response()->streamDownload(function () use ($orders): void {
            $handle = fopen('php://output', 'w');

            if ($handle === false) {
                return;
            }

            fputcsv($handle, $this->exportHeader(), ',', '"', '\\');

            foreach ($orders as $order) {
                fputcsv($handle, $this->exportRow($order), ',', '"', '\\');
            }

            fclose($handle);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /**
     * Printable kitchen sheet: every cooked-status delivery on the chosen
     * date, grouped by meal slot with dish names and aggregated quantities.
     */
    public function kitchenSheet(Request $request): Response
    {
        $date = $this->sheetDate($request);

        $deliveries = Delivery::query()
            ->with('items')
            ->onDate($date->toDateString())
            ->whereIn('status', $this->statusValues(self::COOKED_DELIVERY_STATUSES))
            ->get();

        /** @var list<KitchenGroup> $groups */
        $groups = [];

        foreach (MealSlot::cases() as $slot) {
            $slotDeliveries = $deliveries->filter(
                fn (Delivery $delivery): bool => $delivery->meal === $slot,
            );

            if ($slotDeliveries->isEmpty()) {
                continue;
            }

            $quantities = [];

            foreach ($slotDeliveries as $delivery) {
                foreach ($delivery->items as $item) {
                    $quantities[$item->dish_name] = ($quantities[$item->dish_name] ?? 0) + $item->quantity;
                }
            }

            ksort($quantities);

            $rows = [];

            foreach ($quantities as $name => $quantity) {
                $rows[] = ['name' => (string) $name, 'quantity' => (int) $quantity];
            }

            $groups[] = [
                'meal' => $slot->value,
                'meal_label' => $slot->label(),
                'deliveries' => $slotDeliveries->count(),
                'rows' => $rows,
            ];
        }

        /** @var KitchenSheetData $sheet */
        $sheet = [
            'date' => $date->toDateString(),
            'date_label' => $date->format('l, M j, Y'),
            'generated_at_label' => now('Asia/Manila')->format('M j, Y g:ia'),
            'groups' => $groups,
        ];

        return Inertia::render('admin/print/kitchen', [
            'sheet' => $sheet,
        ]);
    }

    /**
     * Printable delivery sheet: one row per cooked-status delivery on the
     * chosen date, with the customer, full address, phone, landmark,
     * delivery window, items and a blank signature line.
     */
    public function deliverySheet(Request $request): Response
    {
        $date = $this->sheetDate($request);

        $deliveries = Delivery::query()
            ->with(['items', 'order'])
            ->onDate($date->toDateString())
            ->whereIn('status', $this->statusValues(self::COOKED_DELIVERY_STATUSES))
            ->orderBy('meal')
            ->orderBy('order_id')
            ->get();

        /** @var list<DeliverySheetRow> $rows */
        $rows = [];

        foreach ($deliveries as $delivery) {
            $order = $delivery->order;

            if ($order === null) {
                continue;
            }

            $rows[] = [
                'order_number' => $order->order_number,
                'meal_label' => $delivery->meal->label(),
                'customer' => $order->contact_name,
                'phone' => $order->phone,
                'address' => $order->address,
                'landmark' => $order->landmark,
                'delivery_window' => $order->delivery_window,
                'notes' => $order->notes,
                'items' => $this->sheetItemRows($delivery),
            ];
        }

        /** @var DeliverySheetData $sheet */
        $sheet = [
            'date' => $date->toDateString(),
            'date_label' => $date->format('l, M j, Y'),
            'generated_at_label' => now('Asia/Manila')->format('M j, Y g:ia'),
            'rows' => $rows,
        ];

        return Inertia::render('admin/print/delivery', [
            'sheet' => $sheet,
        ]);
    }

    /**
     * The normalized query-string filters. Unknown values are ignored
     * (never trusted), so a stray param can never break the query.
     *
     * @return FilterState
     */
    private function filters(Request $request): array
    {
        return [
            'status' => $this->allowed($request->query('status'), self::STATUS_FILTERS),
            'storefront' => $this->allowed($request->query('storefront'), Storefront::keys()),
            'type' => $this->allowed($request->query('type'), self::TYPE_FILTERS),
            'meal' => $this->allowed($request->query('meal'), self::MEAL_FILTERS),
            'payment' => $this->allowed($request->query('payment'), self::PAYMENT_FILTERS),
            'view' => $this->allowed($request->query('view'), self::VIEW_FILTERS),
            'q' => trim((string) $request->query('q', '')),
        ];
    }

    /**
     * A query-string value kept only when it is in the allowlist.
     *
     * @param  list<string>  $allowed
     */
    private function allowed(mixed $value, array $allowed): ?string
    {
        return is_string($value) && in_array($value, $allowed, true) ? $value : null;
    }

    /**
     * The base list query with every active filter applied. The status
     * filter can be excluded when the caller applies its own status
     * handling (the tab counts).
     *
     * @param  FilterState  $filters
     * @return Builder<Order>
     */
    private function filteredOrders(array $filters, bool $withStatus = true): Builder
    {
        $query = Order::query();

        if ($withStatus) {
            $this->applyStatusFilter($query, $filters['status']);
        }

        if ($filters['storefront'] !== null) {
            $query->where('storefront', $filters['storefront']);
        }

        if ($filters['type'] !== null) {
            $query->where('type', $filters['type']);
        }

        if ($filters['payment'] !== null) {
            $query->whereHas(
                'payments',
                fn (Builder $payments): Builder => $payments->where('status', $filters['payment']),
            );
        }

        $this->applyViewFilter($query, $filters);

        if ($filters['q'] !== '') {
            // Plain parameterized LIKE: the value is safely bound.
            $like = '%'.$filters['q'].'%';

            $query->where(function (Builder $search) use ($like): void {
                $search->where('order_number', 'like', $like)
                    ->orWhere('contact_name', 'like', $like)
                    ->orWhere('phone', 'like', $like)
                    ->orWhereHas(
                        'user',
                        fn (Builder $user): Builder => $user->where('email', 'like', $like),
                    );
            });
        }

        return $query;
    }

    /**
     * The status filter. "unclosed" is everything not completed or
     * cancelled (unpaid + ongoing), matching the dashboard card.
     */
    /**
     * @param  Builder<Order>  $query
     */
    private function applyStatusFilter(Builder $query, ?string $status): void
    {
        if ($status === 'unclosed') {
            $query->whereNotIn('status', [OrderStatus::Completed->value, OrderStatus::Cancelled->value]);

            return;
        }

        if ($status !== null) {
            $query->where('status', $status);
        }
    }

    /**
     * Special views: "today" narrows to orders with a delivery dated today
     * (optionally for one meal slot), "ending-soon" narrows to the same
     * ongoing subscriptions the dashboard counts.
     *
     * @param  Builder<Order>  $query
     * @param  FilterState  $filters
     */
    private function applyViewFilter(Builder $query, array $filters): void
    {
        if ($filters['view'] === 'today') {
            $today = now('Asia/Manila')->toDateString();

            $query->whereHas(
                'deliveries',
                fn (Builder $deliveries): Builder => $deliveries
                    ->whereDate('delivery_date', $today)
                    ->when(
                        $filters['meal'] !== null,
                        fn (Builder $dated): Builder => $dated->where('meal', $filters['meal']),
                    ),
            );

            return;
        }

        if ($filters['view'] === 'ending-soon') {
            $query->whereIn('id', $this->endingSoonOrderIds());
        }
    }

    /**
     * Ongoing subscription orders with 1..N remaining pending delivery
     * days (distinct dates, today or later), where N is the configurable
     * "ending_soon_days" setting — the same query the dashboard card uses.
     *
     * @return Builder<Delivery>
     */
    private function endingSoonOrderIds(): Builder
    {
        $threshold = max(0, (int) $this->settings->get(
            self::ENDING_SOON_KEY,
            null,
            self::DEFAULT_ENDING_SOON_DAYS,
        ));

        return Delivery::query()
            ->join('orders', 'orders.id', '=', 'deliveries.order_id')
            ->where('orders.status', OrderStatus::Ongoing->value)
            ->where('orders.type', OrderType::Subscription->value)
            ->where('deliveries.status', DeliveryStatus::Pending->value)
            ->whereDate('deliveries.delivery_date', '>=', now('Asia/Manila')->toDateString())
            ->groupBy('orders.id')
            ->select('orders.id')
            ->havingRaw('count(distinct deliveries.delivery_date) <= ?', [$threshold]);
    }

    /**
     * The status-tab counts, each computed with every other filter
     * applied, so the tabs always describe the list currently on screen.
     *
     * @param  FilterState  $filters
     * @return StatusCounts
     */
    private function counts(array $filters): array
    {
        $base = $this->filteredOrders($filters, withStatus: false);

        $perStatus = (clone $base)
            ->selectRaw('status, count(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status');

        return [
            'all' => (clone $base)->count(),
            'unpaid' => (int) ($perStatus['unpaid'] ?? 0),
            'ongoing' => (int) ($perStatus['ongoing'] ?? 0),
            'completed' => (int) ($perStatus['completed'] ?? 0),
            'cancelled' => (int) ($perStatus['cancelled'] ?? 0),
        ];
    }

    /**
     * The lean order card for the list and its expandable rows.
     *
     * @return OrderRow
     */
    private function orderRow(Order $order): array
    {
        $payment = $this->latestPayment($order);

        return [
            'id' => (int) $order->getKey(),
            'order_number' => $order->order_number,
            'customer' => $order->contact_name,
            'email' => $order->user?->email,
            'storefront' => $order->storefront->value,
            'storefront_label' => $order->storefront->label(),
            'type' => $order->type->value,
            'type_label' => $order->type->label(),
            'days' => $order->days,
            'start_date' => Carbon::parse($order->start_date)->toDateString(),
            'end_date' => Carbon::parse($order->end_date)->toDateString(),
            'meals' => $order->meals->value,
            'meals_label' => $order->meals->label(),
            'status' => $order->status->value,
            'status_label' => $order->status->label(),
            'total' => '₱'.number_format((float) $order->total, 2),
            'placed_at_label' => $this->placedAt($order)?->format('M j, Y') ?? '—',
            'progress' => $this->progress($order),
            'payment' => $payment === null ? null : $this->paymentSummary($payment),
            'can_confirm_payment' => $order->status === OrderStatus::Unpaid
                && $this->hasPendingPayment($order),
            'can_complete' => in_array($order->status, [OrderStatus::Unpaid, OrderStatus::Ongoing], true)
                && $this->allDeliveriesDone($order),
            'can_cancel' => in_array($order->status, [OrderStatus::Unpaid, OrderStatus::Ongoing], true),
            'deliveries' => $this->deliveryRows($order),
        ];
    }

    /**
     * The full order payload for the detail page.
     *
     * @return OrderDetail
     */
    private function orderDetail(Order $order): array
    {
        $payment = $this->latestPayment($order);

        return [
            'id' => (int) $order->getKey(),
            'order_number' => $order->order_number,
            'status' => $order->status->value,
            'status_label' => $order->status->label(),
            'placed_at_label' => $this->placedAt($order)?->format('M j, Y g:ia') ?? '—',
            'type' => $order->type->value,
            'type_label' => $order->type->label(),
            'meals' => $order->meals->value,
            'meals_label' => $order->meals->label(),
            'days' => $order->days,
            'start_date' => Carbon::parse($order->start_date)->toDateString(),
            'end_date' => Carbon::parse($order->end_date)->toDateString(),
            'total' => '₱'.number_format((float) $order->total, 2),
            'progress' => $this->progress($order),
            'customer' => [
                'name' => $order->contact_name,
                'email' => $order->user?->email,
                'phone' => $order->phone,
                'address' => $order->address,
                'landmark' => $order->landmark,
                'delivery_window' => $order->delivery_window,
                'notes' => $order->notes,
                'allergies' => $order->allergies,
            ],
            'payment' => $payment === null ? null : $this->paymentSummary($payment),
            'can_confirm_payment' => $order->status === OrderStatus::Unpaid
                && $this->hasPendingPayment($order),
            'can_complete' => in_array($order->status, [OrderStatus::Unpaid, OrderStatus::Ongoing], true)
                && $this->allDeliveriesDone($order),
            'can_cancel' => in_array($order->status, [OrderStatus::Unpaid, OrderStatus::Ongoing], true),
            'deliveries' => $this->deliveryRows($order),
            'status_logs' => $this->statusLogRows($order),
        ];
    }

    /**
     * The newest payment on the order.
     */
    private function latestPayment(Order $order): ?Payment
    {
        return $order->payments->sortByDesc('id')->first();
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
     * Whether the order still has a payment awaiting confirmation.
     */
    private function hasPendingPayment(Order $order): bool
    {
        return $order->payments->contains(
            fn (Payment $payment): bool => $payment->status === PaymentStatus::Pending,
        );
    }

    /**
     * Whether every delivery is finished: at least one exists and none is
     * pending, preparing or out for delivery.
     */
    private function allDeliveriesDone(Order $order): bool
    {
        $deliveries = $order->deliveries;

        return $deliveries->isNotEmpty()
            && $deliveries->every(
                fn (Delivery $delivery): bool => ! in_array(
                    $delivery->status,
                    self::ACTIVE_DELIVERY_STATUSES,
                    true,
                ),
            );
    }

    /**
     * The "Day X of Y" progress: delivery slots progressed (preparing, out
     * for delivery or delivered) against the expected count, with the same
     * number expressed in days (both-meals orders need two slots per day).
     *
     * @return ProgressData
     */
    private function progress(Order $order): array
    {
        $done = $order->deliveries
            ->filter(fn (Delivery $delivery): bool => in_array(
                $delivery->status->value,
                ['preparing', 'out_for_delivery', 'delivered'],
                true,
            ))
            ->count();

        $slotsPerDay = $order->meals === MealSelection::Both ? 2 : 1;

        return [
            'done' => $done,
            'total' => $order->expectedDeliveryCount(),
            'day' => (int) min($order->days, (int) ceil($done / $slotsPerDay)),
            'days' => $order->days,
        ];
    }

    /**
     * The day-by-day delivery rows, ordered by date then meal (the
     * relation's own order).
     *
     * @return list<DeliveryRow>
     */
    private function deliveryRows(Order $order): array
    {
        $rows = [];

        foreach ($order->deliveries as $delivery) {
            $rows[] = [
                'id' => (int) $delivery->getKey(),
                'date' => Carbon::parse($delivery->delivery_date)->toDateString(),
                'meal' => $delivery->meal->value,
                'meal_label' => $delivery->meal->label(),
                'status' => $delivery->status->value,
                'status_label' => $delivery->status->label(),
                'delivered_at_label' => $delivery->delivered_at?->format('M j, Y g:ia'),
                'tracking_link' => $delivery->tracking_link,
                'items' => $this->sheetItemRows($delivery),
            ];
        }

        return $rows;
    }

    /**
     * The dish snapshots of one delivery, as ordered (name, quantity,
     * unit price, line total and calories).
     *
     * @return list<DeliveryItemSummary>
     */
    private function sheetItemRows(Delivery $delivery): array
    {
        $rows = [];

        foreach ($delivery->items as $item) {
            $rows[] = [
                'name' => $item->dish_name,
                'quantity' => $item->quantity,
                'unit_price' => '₱'.number_format((float) $item->unit_price, 2),
                'line_total' => '₱'.number_format((float) $item->line_total, 2),
                'calories' => (int) $item->calories,
            ];
        }

        return $rows;
    }

    /**
     * The latest payment as a display summary.
     *
     * @return PaymentSummary
     */
    private function paymentSummary(Payment $payment): array
    {
        return [
            'method_label' => $payment->method->label(),
            'status' => $payment->status->value,
            'status_label' => $payment->status->label(),
            'amount' => '₱'.number_format((float) $payment->amount, 2),
            'reference' => $payment->reference,
        ];
    }

    /**
     * The status log history: from → to, by user name, note, timestamp.
     *
     * @return list<StatusLogRow>
     */
    private function statusLogRows(Order $order): array
    {
        $rows = [];

        foreach ($order->statusLogs as $log) {
            $rows[] = [
                'from' => $log->from_status,
                'to' => $log->to_status,
                'by' => $log->user?->name,
                'note' => $log->note,
                'at' => $log->created_at?->format('M j, Y g:ia'),
            ];
        }

        return $rows;
    }

    /**
     * Write one status transition to the log, with the acting admin.
     */
    private function logTransition(
        Order $order,
        OrderStatus $from,
        OrderStatus $to,
        User $user,
        string $note,
    ): void {
        OrderStatusLog::create([
            'order_id' => $order->getKey(),
            'from_status' => $from->value,
            'to_status' => $to->value,
            'user_id' => $user->getKey(),
            'note' => $note,
        ]);
    }

    /**
     * Backed values of a set of enum cases, for query where clauses.
     *
     * @param  list<DeliveryStatus>  $statuses
     * @return list<string>
     */
    private function statusValues(array $statuses): array
    {
        return array_map(
            fn (DeliveryStatus $status): string => $status->value,
            $statuses,
        );
    }

    /**
     * The parsed sheet date, defaulting to today (Manila business time).
     */
    private function sheetDate(Request $request): CarbonInterface
    {
        $value = $request->query('date');

        if (is_string($value) && Carbon::hasFormat($value, 'Y-m-d')) {
            $date = Carbon::createFromFormat('Y-m-d', $value);

            if ($date !== null) {
                return $date->startOfDay();
            }
        }

        return now('Asia/Manila')->startOfDay();
    }

    /**
     * The CSV column headers.
     *
     * @return list<string>
     */
    private function exportHeader(): array
    {
        return [
            'Order number',
            'Placed at',
            'Customer',
            'Email',
            'Phone',
            'Storefront',
            'Type',
            'Days',
            'Start',
            'End',
            'Meals',
            'Progress',
            'Payment method',
            'Payment status',
            'Total',
            'Status',
        ];
    }

    /**
     * One CSV data row, every cell passed through the formula guard.
     *
     * @return list<string>
     */
    private function exportRow(Order $order): array
    {
        $payment = $this->latestPayment($order);
        $progress = $this->progress($order);

        $cells = [
            $order->order_number,
            $this->placedAt($order)?->format('Y-m-d H:i') ?? '',
            $order->contact_name,
            // A user cannot be deleted while orders exist (restrict FK), so
            // the relation is always resolved here.
            $order->user->email,
            $order->phone,
            $order->storefront->label(),
            $order->type->label(),
            (string) $order->days,
            Carbon::parse($order->start_date)->toDateString(),
            Carbon::parse($order->end_date)->toDateString(),
            $order->meals->label(),
            sprintf('%d of %d', $progress['done'], $progress['total']),
            $payment?->method->label() ?? '',
            $payment?->status->label() ?? '',
            number_format((float) $order->total, 2),
            $order->status->label(),
        ];

        return array_map(fn (string $cell): string => $this->csvCell($cell), $cells);
    }

    /**
     * Neutralize spreadsheet formula interpretation: a value starting with
     * "=", "+", "-" or "@" gets a leading apostrophe, which makes Excel,
     * LibreOffice and Google Sheets treat the cell as plain text. fputcsv
     * adds quoting around any field that contains delimiters.
     */
    private function csvCell(string $cell): string
    {
        if ($cell !== '' && in_array(mb_substr($cell, 0, 1), self::RISKY_CELL_PREFIXES, true)) {
            return '\''.$cell;
        }

        return $cell;
    }
}
