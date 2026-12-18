<?php

use App\Enums\DeliveryStatus;
use App\Enums\MealSelection;
use App\Enums\MealSlot;
use App\Enums\OrderStatus;
use App\Enums\OrderType;
use App\Models\Delivery;
use App\Models\DeliveryItem;
use App\Models\Order;
use App\Models\Payment;
use App\Models\Promotion;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

// Frozen Manila noon so "today"/"tomorrow" are deterministic no matter
// when the suite runs.
beforeEach(function () {
    Carbon::setTestNow('2026-12-16 12:00:00');
});

afterEach(function () {
    Carbon::setTestNow();
});

/**
 * An ongoing order with optional overrides.
 *
 * @param  array<string, mixed>  $overrides
 */
function widgetOrder(User $user, array $overrides = []): Order
{
    return Order::factory()->for($user)->create([
        'status' => OrderStatus::Ongoing,
        ...$overrides,
    ]);
}

/**
 * A delivery on $date (Y-m-d) with one dish item attached.
 */
function widgetDelivery(Order $order, string $date, MealSlot $meal, DeliveryStatus $status): Delivery
{
    $delivery = Delivery::factory()->for($order)->create([
        'delivery_date' => $date,
        'meal' => $meal,
        'status' => $status,
    ]);

    DeliveryItem::factory()->for($delivery)->create();

    return $delivery;
}

/**
 * An ongoing subscription order with $days pending lunch deliveries, one
 * per day starting today, each carrying one dish item.
 */
function pendingSubscription(User $user, int $days): Order
{
    $order = Order::factory()->for($user)->create([
        'type' => OrderType::Subscription,
        'meals' => MealSelection::Lunch,
        'days' => $days,
        'status' => OrderStatus::Ongoing,
        'start_date' => now('Asia/Manila')->toDateString(),
        'end_date' => now('Asia/Manila')->addDays(max(0, $days - 1))->toDateString(),
    ]);

    foreach (range(0, $days - 1) as $offset) {
        $delivery = Delivery::factory()->for($order)->create([
            'delivery_date' => now('Asia/Manila')->addDays($offset)->toDateString(),
            'meal' => MealSlot::Lunch,
            'status' => DeliveryStatus::Pending,
        ]);

        DeliveryItem::factory()->for($delivery)->create();
    }

    return $order;
}

test('deliveries today and tomorrow are grouped and only active slots appear', function () {
    $user = User::factory()->create();

    $ongoing = widgetOrder($user);

    widgetDelivery($ongoing, now('Asia/Manila')->toDateString(), MealSlot::Lunch, DeliveryStatus::Pending);
    widgetDelivery($ongoing, now('Asia/Manila')->toDateString(), MealSlot::Dinner, DeliveryStatus::Preparing);
    widgetDelivery($ongoing, now('Asia/Manila')->addDay()->toDateString(), MealSlot::Lunch, DeliveryStatus::OutForDelivery);

    // Finished slots (delivered/skipped) are never "to deliver", even on
    // otherwise-active orders.
    $finished = widgetOrder($user);
    widgetDelivery($finished, now('Asia/Manila')->toDateString(), MealSlot::Lunch, DeliveryStatus::Delivered);
    widgetDelivery($finished, now('Asia/Manila')->addDay()->toDateString(), MealSlot::Dinner, DeliveryStatus::Skipped);

    // A completed order's slots never appear either.
    $completed = widgetOrder($user, ['status' => OrderStatus::Completed]);
    widgetDelivery($completed, now('Asia/Manila')->toDateString(), MealSlot::Lunch, DeliveryStatus::Pending);

    $this->actingAs(User::factory()->admin()->create())
        ->get('/admin')
        ->assertInertia(
            fn (Assert $page) => $page
                ->has('todayTomorrow.today', 2)
                ->has('todayTomorrow.tomorrow', 1)
                ->where('todayTomorrow.today.0.order_number', $ongoing->order_number)
                ->where('todayTomorrow.today.0.customer', $ongoing->contact_name)
                ->where('todayTomorrow.today.0.meal_label', 'Lunch')
                ->where('todayTomorrow.today.0.status', 'pending')
                ->has('todayTomorrow.today.0.address')
                ->where('todayTomorrow.today.1.meal_label', 'Dinner')
                ->where('todayTomorrow.tomorrow.0.meal', 'lunch')
                ->where('todayTomorrow.tomorrow.0.status_label', 'Out for delivery'),
        );
});

test('ending soon orders list the rows behind the card with customers and days left', function () {
    Setting::factory()->create([
        'storefront' => null,
        'key' => 'ending_soon_days',
        'value' => [3],
    ]);

    $user = User::factory()->create();

    // Three pending delivery days left: inside the window.
    $inside = pendingSubscription($user, 3);
    // Four pending days: outside the window.
    pendingSubscription($user, 4);

    $this->actingAs(User::factory()->admin()->create())
        ->get('/admin')
        ->assertInertia(
            fn (Assert $page) => $page
                ->where('cards.subscriptionsEndingSoon.count', 1)
                ->has('endingSoonOrders', 1)
                ->where('endingSoonOrders.0.order_number', $inside->order_number)
                ->where('endingSoonOrders.0.customer', $inside->contact_name)
                ->where('endingSoonOrders.0.days_left', 3)
                ->where('endingSoonOrders.0.end_date', $inside->end_date->toDateString()),
        );
});

test('promotions are grouped into running and upcoming only', function () {
    // Active, started two days ago, ends in five days: running.
    Promotion::factory()->create([
        'title' => 'Weekend Feast Deal',
        'starts_at' => now()->subDays(2),
        'ends_at' => now()->addDays(5),
    ]);

    // Active, starts next week: upcoming.
    Promotion::factory()->scheduled()->create([
        'title' => 'Christmas Bundle',
    ]);

    // Active but already ended: neither running nor upcoming.
    Promotion::factory()->create([
        'title' => 'Expired Deal',
        'starts_at' => now()->subDays(3),
        'ends_at' => now()->subDay(),
    ]);

    // Inactive and in the future: excluded from upcoming too.
    Promotion::factory()->scheduled()->create([
        'title' => 'Draft Bundle',
        'active' => false,
    ]);

    $this->actingAs(User::factory()->admin()->create())
        ->get('/admin')
        ->assertInertia(
            fn (Assert $page) => $page
                ->has('promotions.running', 1)
                ->where('promotions.running.0.title', 'Weekend Feast Deal')
                ->where('promotions.running.0.storefronts', ['All sites'])
                ->where('promotions.running.0.starts_at_label', now()->subDays(2)->format('M j, Y'))
                ->where('promotions.running.0.ends_at_label', now()->addDays(5)->format('M j, Y'))
                ->has('promotions.upcoming', 1)
                ->where('promotions.upcoming.0.title', 'Christmas Bundle')
                ->where('promotions.upcoming.0.storefronts', ['All sites']),
        );
});

test('the order list, detail and export survive a null created_at', function () {
    $order = Order::factory()->create(['status' => OrderStatus::Ongoing]);

    // Reproduce the legacy seeded rows: created_at explicitly NULL.
    DB::table('orders')->where('id', $order->getKey())->update(['created_at' => null]);

    $admin = User::factory()->admin()->create();

    $this->actingAs($admin)
        ->get('/admin/orders')
        ->assertOk()
        ->assertInertia(
            fn (Assert $page) => $page
                ->where('orders.data.0.order_number', $order->order_number)
                ->where('orders.data.0.placed_at_label', '—'),
        );

    $this->actingAs($admin)
        ->get('/admin/orders/'.$order->getKey())
        ->assertOk()
        ->assertInertia(
            fn (Assert $page) => $page->where('order.placed_at_label', '—'),
        );

    $export = $this->actingAs($admin)->get('/admin/orders/export');

    $export->assertOk();

    // The CSV row renders with an empty "Placed at" cell instead of crashing.
    expect($export->streamedContent())->toContain($order->order_number);
});

test('the demo seeder leaves no order with a null created_at', function () {
    Artisan::call('db:seed', ['--force' => true]);

    // Historical rows without an explicit placement moment are auto-
    // timestamped; the fixed scenarios keep their backdated placement.
    expect(Order::whereNull('created_at')->count())->toBe(0)
        ->and(Order::whereDate('created_at', now('Asia/Manila')->subDays(6)->toDateString())->exists())->toBeTrue()
        ->and(Payment::where('status', 'confirmed')->whereNull('confirmed_at')->count())->toBe(0);
});
