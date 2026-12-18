<?php

namespace App\Http\Controllers\Admin;

use App\Enums\DeliveryStatus;
use App\Enums\MealSlot;
use App\Enums\OrderStatus;
use App\Enums\OrderType;
use App\Enums\PaymentStatus;
use App\Http\Controllers\Controller;
use App\Models\Delivery;
use App\Models\Order;
use App\Models\Payment;
use App\Models\Promotion;
use App\Support\SettingsRepository;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The admin dashboard. Every number is computed on the server (Asia/Manila
 * business time) so the page only renders values; nothing here trusts the
 * client. All four widgets link their cards to the matching filtered
 * admin list.
 *
 * Card definitions (client-approved spec — no extra widgets):
 * - Ongoing orders: orders with the "ongoing" status (paid, still delivering).
 * - Unclosed orders: anything not completed or cancelled (unpaid + ongoing).
 * - Orders to deliver today: pending-and-onward deliveries dated today for
 *   ongoing orders, split by meal slot.
 * - Subscriptions ending soon: ongoing subscription orders with 1..N
 *   remaining pending delivery days, where N is the configurable
 *   "ending_soon_days" setting (default 3). An order with no pending days
 *   left has ended — completing it is the admin's job, not "ending soon".
 * - Revenue: confirmed payment amounts only, per chart range, on orders
 *   whose status counts as revenue (cancelled orders are refunded, not
 *   revenue). The chart prop buckets the same confirmed payments per
 *   month (per day for "this month") across a selectable window, chosen
 *   via the "range" query string.
 * - Orders by dish: top dishes by delivered quantity across revenue orders.
 * - Subscription picks: top dishes by quantity in upcoming (pending)
 *   deliveries of ongoing subscription orders.
 * - Deliveries today & tomorrow: kitchen-active slots (pending, preparing,
 *   out for delivery) on ongoing orders, grouped by day — delivered,
 *   skipped and cancelled slots are finished, not "to deliver".
 * - Ending-soon rows: the orders behind the "subscriptions ending soon"
 *   card, with their customer, remaining days and end date.
 * - Promotions: running (active + started + not ended) and upcoming
 *   (active + starts in the future), each with its scope line ("All
 *   sites") and a date range.
 *
 * @phpstan-type StatCard array{label: string, count: int, href: string}
 * @phpstan-type Cards array{ongoingOrders: StatCard, unclosedOrders: StatCard, todayLunch: StatCard, todayDinner: StatCard, subscriptionsEndingSoon: StatCard}
 * @phpstan-type RevenuePoint array{label: string, total: float}
 * @phpstan-type ChartBucket array{label: string, total: float}
 * @phpstan-type Chart array{range: string, buckets: list<ChartBucket>}
 * @phpstan-type DishBreakdown array{name: string, quantity: int}
 * @phpstan-type DashboardDelivery array{id: int, order_number: string, customer: string, address: string, meal: string, meal_label: string, status: string, status_label: string}
 * @phpstan-type TodayTomorrow array{today: list<DashboardDelivery>, tomorrow: list<DashboardDelivery>}
 * @phpstan-type EndingSoonOrder array{order_number: string, customer: string, days_left: int, end_date: string}
 * @phpstan-type PromotionRow array{title: string, storefronts: list<string>, starts_at_label: string, ends_at_label: string}
 * @phpstan-type PromotionGroups array{running: list<PromotionRow>, upcoming: list<PromotionRow>}
 */
class DashboardController extends Controller
{
    /**
     * Settings key for the "subscriptions ending soon" window, in delivery days.
     */
    private const ENDING_SOON_KEY = 'ending_soon_days';

    /**
     * Fallback window when the setting row is missing.
     */
    private const DEFAULT_ENDING_SOON_DAYS = 3;

    /**
     * Rows shown in the "orders by dish" breakdown.
     */
    private const DISH_BREAKDOWN_LIMIT = 8;

    /**
     * Rows shown in the "subscription picks" list.
     */
    private const SUBSCRIPTION_PICKS_LIMIT = 6;

    /**
     * Chart ranges the revenue chart accepts, via the "range" query
     * parameter. Anything else falls back to the default.
     */
    private const CHART_RANGES = ['this_month', '3m', '6m', '12m', 'this_year'];

    /**
     * Chart range used when the query string omits or sends an unknown one.
     */
    private const DEFAULT_CHART_RANGE = '3m';

    public function __construct(private readonly SettingsRepository $settings) {}

    public function index(Request $request): Response
    {
        $today = now('Asia/Manila')->toDateString();

        return Inertia::render('admin/dashboard', [
            'cards' => $this->cards($today),
            'revenue' => $this->revenue(),
            'chart' => $this->chart($this->chartRange($request)),
            'ordersByDish' => $this->ordersByDish(),
            'subscriptionPicks' => $this->subscriptionPicks($today),
            'todayTomorrow' => $this->todayTomorrow(),
            'endingSoonOrders' => $this->subscriptionsEndingSoonRows($today),
            'promotions' => $this->promotions(),
        ]);
    }

    /**
     * The allowlisted chart range from the query string; anything unknown
     * (including garbage) falls back to the default window.
     *
     * @return non-empty-string
     */
    private function chartRange(Request $request): string
    {
        $range = (string) $request->query('range', self::DEFAULT_CHART_RANGE);

        return in_array($range, self::CHART_RANGES, true)
            ? $range
            : self::DEFAULT_CHART_RANGE;
    }

    /**
     * The revenue chart: confirmed-payment totals per bucket across the
     * selected window. Monthly buckets except "this month", which is
     * daily from the 1st through today. The same query discipline as the
     * revenue summary applies: confirmed payments on revenue-counting
     * orders only.
     *
     * @param  non-empty-string  $range
     * @return Chart
     */
    private function chart(string $range): array
    {
        $buckets = $this->chartBuckets($range);

        // One fetch for the whole window, bucketed in PHP — keeps the
        // grouping identical across SQLite (tests) and MySQL (prod).
        $payments = Payment::query()
            ->where('status', PaymentStatus::Confirmed->value)
            ->whereNotNull('confirmed_at')
            ->where('confirmed_at', '>=', $buckets[0]['start'])
            ->whereHas('order', fn (Builder $query) => $query->whereIn(
                'status',
                array_column(OrderStatus::revenueStatuses(), 'value'),
            ))
            ->get(['amount', 'confirmed_at']);

        $totals = array_fill(0, count($buckets), 0.0);

        foreach ($payments as $payment) {
            foreach ($buckets as $index => $bucket) {
                if ($payment->confirmed_at->between($bucket['start'], $bucket['end'])) {
                    $totals[$index] += (float) $payment->amount;

                    break;
                }
            }
        }

        $points = [];

        foreach ($buckets as $index => $bucket) {
            $points[] = [
                'label' => $bucket['label'],
                'total' => $totals[$index],
            ];
        }

        return [
            'range' => $range,
            'buckets' => $points,
        ];
    }

    /**
     * The buckets behind the chart: label plus window, oldest first.
     * Monthly ranges cover the trailing months ending with the current
     * one ("this year" starts at January); "this month" is daily.
     *
     * @param  non-empty-string  $range
     * @return list<array{label: string, start: CarbonInterface, end: CarbonInterface}>
     */
    private function chartBuckets(string $range): array
    {
        $now = now('Asia/Manila');

        if ($range === 'this_month') {
            $buckets = [];

            for ($day = 1; $day <= $now->day; $day++) {
                $start = $now->copy()->startOfMonth()->addDays($day - 1)->startOfDay();
                $buckets[] = [
                    'label' => $start->format('M j'),
                    'start' => $start,
                    'end' => $start->copy()->endOfDay(),
                ];
            }

            return $buckets;
        }

        $count = match ($range) {
            'this_year' => (int) $now->format('n'),
            '6m' => 6,
            '12m' => 12,
            default => 3,
        };

        $buckets = [];

        for ($offset = $count - 1; $offset >= 0; $offset--) {
            $start = $now->copy()->subMonths($offset)->startOfMonth();
            $buckets[] = [
                'label' => $start->format('M Y'),
                'start' => $start,
                'end' => $start->copy()->endOfMonth(),
            ];
        }

        return $buckets;
    }

    /**
     * The five headline stat cards, each with its count and the filtered
     * admin list it links to.
     *
     * @return Cards
     */
    private function cards(string $today): array
    {
        return [
            'ongoingOrders' => [
                'label' => 'Ongoing orders',
                'count' => Order::query()
                    ->where('status', OrderStatus::Ongoing->value)
                    ->count(),
                'href' => '/admin/orders?status=ongoing',
            ],
            'unclosedOrders' => [
                'label' => 'Unclosed orders',
                'count' => Order::query()
                    ->whereNotIn('status', [OrderStatus::Completed->value, OrderStatus::Cancelled->value])
                    ->count(),
                'href' => '/admin/orders?status=unclosed',
            ],
            'todayLunch' => [
                'label' => 'Lunch to deliver today',
                'count' => $this->todayDeliveries(MealSlot::Lunch),
                'href' => '/admin/orders?view=today&meal=lunch',
            ],
            'todayDinner' => [
                'label' => 'Dinner to deliver today',
                'count' => $this->todayDeliveries(MealSlot::Dinner),
                'href' => '/admin/orders?view=today&meal=dinner',
            ],
            'subscriptionsEndingSoon' => [
                'label' => 'Subscriptions ending soon',
                'count' => $this->subscriptionsEndingSoon($today),
                'href' => '/admin/orders?type=subscription&view=ending-soon',
            ],
        ];
    }

    /**
     * Today's deliveries for one meal slot on ongoing orders.
     */
    private function todayDeliveries(MealSlot $meal): int
    {
        return Delivery::query()
            ->today()
            ->whereHas('order', fn (Builder $query) => $query->where(
                'status',
                OrderStatus::Ongoing->value,
            ))
            ->where('meal', $meal->value)
            ->count();
    }

    /**
     * Ongoing subscription orders with 1..N remaining pending delivery
     * days (distinct dates, today or later). N comes from the
     * "ending_soon_days" setting. One grouped query returns each matching
     * order's pending-day count; the grouping itself guarantees at least
     * one pending day.
     */
    private function subscriptionsEndingSoon(string $today): int
    {
        return count($this->subscriptionsEndingSoonRows($today));
    }

    /**
     * The rows behind the "subscriptions ending soon" card: one entry per
     * ongoing subscription order still inside the window, with the
     * customer, remaining pending delivery days and the plan's end date —
     * soonest ending first.
     *
     * @return list<EndingSoonOrder>
     */
    private function subscriptionsEndingSoonRows(string $today): array
    {
        $threshold = max(0, (int) $this->settings->get(
            self::ENDING_SOON_KEY,
            null,
            self::DEFAULT_ENDING_SOON_DAYS,
        ));

        $pendingDaysPerOrder = Delivery::query()
            ->join('orders', 'orders.id', '=', 'deliveries.order_id')
            ->where('orders.status', OrderStatus::Ongoing->value)
            ->where('orders.type', OrderType::Subscription->value)
            ->where('deliveries.status', DeliveryStatus::Pending->value)
            ->whereDate('deliveries.delivery_date', '>=', $today)
            ->groupBy('orders.id')
            ->select('orders.id', DB::raw('count(distinct deliveries.delivery_date) as pending_days'))
            ->pluck('pending_days', 'orders.id');

        $rows = [];

        foreach (Order::query()->whereIn('id', $pendingDaysPerOrder->keys())->get() as $order) {
            $daysLeft = (int) $pendingDaysPerOrder->get($order->getKey(), 0);

            if ($daysLeft < 1 || $daysLeft > $threshold) {
                continue;
            }

            $rows[] = [
                'order_number' => $order->order_number,
                'customer' => $order->contact_name,
                'days_left' => $daysLeft,
                'end_date' => Carbon::parse($order->end_date)->toDateString(),
            ];
        }

        usort($rows, fn (array $a, array $b): int => [$a['end_date'], $a['order_number']] <=> [$b['end_date'], $b['order_number']]);

        return $rows;
    }

    /**
     * Confirmed-payment revenue per chart range, in the fixed order of the
     * chart. Cancelled orders are excluded: their payments are refunded,
     * not revenue. Each range start is derived from a fresh "now" so the
     * entries never depend on each other.
     *
     * @return list<RevenuePoint>
     */
    private function revenue(): array
    {
        $ranges = [
            ['label' => 'This month', 'start' => now('Asia/Manila')->startOfMonth()],
            ['label' => 'Last 3 months', 'start' => now('Asia/Manila')->subMonths(3)->startOfDay()],
            ['label' => 'Last 6 months', 'start' => now('Asia/Manila')->subMonths(6)->startOfDay()],
            ['label' => 'This year', 'start' => now('Asia/Manila')->startOfYear()],
        ];

        $points = [];

        foreach ($ranges as $range) {
            $points[] = [
                'label' => $range['label'],
                'total' => $this->confirmedRevenue($range['start']),
            ];
        }

        return $points;
    }

    /**
     * Sum of confirmed payment amounts from the range start until now,
     * across orders whose status counts as revenue.
     */
    private function confirmedRevenue(CarbonInterface $start): float
    {
        return (float) Payment::query()
            ->where('status', PaymentStatus::Confirmed->value)
            ->whereNotNull('confirmed_at')
            ->where('confirmed_at', '>=', $start)
            ->whereHas('order', fn (Builder $query) => $query->whereIn(
                'status',
                array_column(OrderStatus::revenueStatuses(), 'value'),
            ))
            ->sum('amount');
    }

    /**
     * Top dishes by delivered quantity across orders with a confirmed
     * payment (revenue statuses only), grouped by the dish-name snapshot.
     *
     * @return list<DishBreakdown>
     */
    private function ordersByDish(): array
    {
        $rows = DB::table('delivery_items')
            ->join('deliveries', 'deliveries.id', '=', 'delivery_items.delivery_id')
            ->join('orders', 'orders.id', '=', 'deliveries.order_id')
            ->whereIn('orders.status', array_column(OrderStatus::revenueStatuses(), 'value'))
            ->whereExists(fn (QueryBuilder $query) => $query
                ->selectRaw('1')
                ->from('payments')
                ->whereColumn('payments.order_id', 'orders.id')
                ->where('payments.status', PaymentStatus::Confirmed->value))
            ->groupBy('delivery_items.dish_name')
            ->select('delivery_items.dish_name as name', DB::raw('sum(delivery_items.quantity) as quantity'))
            ->orderByDesc('quantity')
            ->orderBy('name')
            ->limit(self::DISH_BREAKDOWN_LIMIT)
            ->get();

        $breakdown = [];

        foreach ($rows as $row) {
            $breakdown[] = [
                'name' => (string) $row->name,
                'quantity' => (int) $row->quantity,
            ];
        }

        return $breakdown;
    }

    /**
     * Top dishes by quantity in upcoming (today or later, pending)
     * deliveries of ongoing subscription orders.
     *
     * @return list<DishBreakdown>
     */
    private function subscriptionPicks(string $today): array
    {
        $rows = DB::table('delivery_items')
            ->join('deliveries', 'deliveries.id', '=', 'delivery_items.delivery_id')
            ->join('orders', 'orders.id', '=', 'deliveries.order_id')
            ->where('orders.status', OrderStatus::Ongoing->value)
            ->where('orders.type', OrderType::Subscription->value)
            ->where('deliveries.status', DeliveryStatus::Pending->value)
            ->whereDate('deliveries.delivery_date', '>=', $today)
            ->groupBy('delivery_items.dish_name')
            ->select('delivery_items.dish_name as name', DB::raw('sum(delivery_items.quantity) as quantity'))
            ->orderByDesc('quantity')
            ->orderBy('name')
            ->limit(self::SUBSCRIPTION_PICKS_LIMIT)
            ->get();

        $picks = [];

        foreach ($rows as $row) {
            $picks[] = [
                'name' => (string) $row->name,
                'quantity' => (int) $row->quantity,
            ];
        }

        return $picks;
    }

    /**
     * Deliveries to hand over today and tomorrow, grouped by day: kitchen-
     * active slots (pending, preparing, out for delivery) on ongoing
     * orders — delivered, skipped and cancelled slots are finished, not
     * "to deliver".
     *
     * @return TodayTomorrow
     */
    private function todayTomorrow(): array
    {
        $manila = now('Asia/Manila');

        return [
            'today' => $this->deliveriesToHandOver($manila->toDateString()),
            'tomorrow' => $this->deliveriesToHandOver($manila->copy()->addDay()->toDateString()),
        ];
    }

    /**
     * One day's active delivery slots on ongoing orders, lunch before
     * dinner, with the order number, customer, short address and slot
     * status for the widget rows.
     *
     * @return list<DashboardDelivery>
     */
    private function deliveriesToHandOver(string $date): array
    {
        $deliveries = Delivery::query()
            ->with('order.user')
            ->onDate($date)
            ->whereIn('status', $this->statusValues([
                DeliveryStatus::Pending,
                DeliveryStatus::Preparing,
                DeliveryStatus::OutForDelivery,
            ]))
            ->whereHas('order', fn (Builder $query) => $query->where(
                'status',
                OrderStatus::Ongoing->value,
            ))
            ->get();

        $slotOrder = array_flip(array_map(
            fn (MealSlot $slot): string => $slot->value,
            MealSlot::cases(),
        ));

        $rows = [];

        foreach ($deliveries
            ->sortBy(fn (Delivery $delivery): array => [
                $slotOrder[$delivery->meal->value],
                $delivery->getKey(),
            ]) as $delivery) {
            $rows[] = [
                'id' => (int) $delivery->getKey(),
                'order_number' => $delivery->order->order_number,
                'customer' => $delivery->order->contact_name,
                'address' => $this->shortAddress((string) $delivery->order->address),
                'meal' => $delivery->meal->value,
                'meal_label' => $delivery->meal->label(),
                'status' => $delivery->status->value,
                'status_label' => $delivery->status->label(),
            ];
        }

        return $rows;
    }

    /**
     * The first address line only — the widget row stays scannable and the
     * full address lives on the order page.
     */
    private function shortAddress(string $address): string
    {
        return mb_strimwidth($address, 0, 64, '…');
    }

    /**
     * Promotions split into running (active, started, not yet ended — the
     * model's own scope) and upcoming (active, starts in the future),
     * excluding ended and inactive rows from both groups.
     *
     * @return PromotionGroups
     */
    private function promotions(): array
    {
        return [
            'running' => $this->promotionRows(Promotion::query()->running()->get()),
            'upcoming' => $this->promotionRows(
                Promotion::query()
                    ->where('active', true)
                    ->where('starts_at', '>', now())
                    ->orderBy('starts_at')
                    ->get(),
            ),
        ];
    }

    /**
     * Widget rows for a promotion collection: title, a single "All sites"
     * scope line (promotions are never storefront-scoped) and the date
     * range.
     *
     * @param  Collection<int, Promotion>  $promotions
     * @return list<PromotionRow>
     */
    private function promotionRows(Collection $promotions): array
    {
        $rows = [];

        foreach ($promotions as $promotion) {
            $rows[] = [
                'title' => $promotion->title,
                'storefronts' => ['All sites'],
                'starts_at_label' => $promotion->starts_at->format('M j, Y'),
                'ends_at_label' => $promotion->ends_at->format('M j, Y'),
            ];
        }

        return $rows;
    }

    /**
     * Backed values of delivery statuses, for query where clauses.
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
}
