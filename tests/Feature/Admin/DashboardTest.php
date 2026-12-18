<?php

use App\Enums\DeliveryStatus;
use App\Enums\MealSelection;
use App\Enums\MealSlot;
use App\Enums\OrderStatus;
use App\Enums\OrderType;
use App\Models\Delivery;
use App\Models\DeliveryItem;
use App\Models\Dish;
use App\Models\Order;
use App\Models\Payment;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

// Frozen Manila noon so "today", month/year buckets and range math are
// deterministic no matter when the suite runs.
beforeEach(function () {
    Carbon::setTestNow('2026-12-16 12:00:00');
});

afterEach(function () {
    Carbon::setTestNow();
});

/**
 * A numeric assertion tolerant of the int/float ambiguity of JSON numbers
 * (a whole-peso total may arrive as 500 or 500.0 over the wire).
 */
function pesoAmount(float $expected): Closure
{
    return fn (mixed $actual): bool => abs((float) $actual - $expected) < 0.005;
}

/**
 * An ongoing order with a confirmed payment — the minimal "paid order".
 *
 * @param  array<string, mixed>  $orderOverrides
 * @param  array<string, mixed>  $paymentOverrides
 */
function paidOrder(User $user, array $orderOverrides = [], array $paymentOverrides = []): Order
{
    $order = Order::factory()->create([
        'user_id' => $user->id,
        'status' => OrderStatus::Ongoing,
        ...$orderOverrides,
    ]);

    Payment::factory()->for($order)->confirmed()->create($paymentOverrides);

    return $order;
}

/**
 * An ongoing subscription order with $days pending lunch deliveries, one
 * per day starting today, each carrying one dish item.
 *
 * @param  array<string, mixed>  $overrides
 */
function subscriptionWithPendingDays(User $user, int $days, array $overrides = []): Order
{
    $order = Order::factory()->create([
        'user_id' => $user->id,
        'type' => OrderType::Subscription,
        'meals' => MealSelection::Lunch,
        'days' => $days,
        'status' => OrderStatus::Ongoing,
        'start_date' => now('Asia/Manila')->toDateString(),
        'end_date' => now('Asia/Manila')->addDays(max(0, $days - 1))->toDateString(),
        ...$overrides,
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

/**
 * A delivery on the frozen "today" with one dish item attached.
 *
 * @param  array<string, mixed>  $deliveryOverrides
 * @param  array<string, mixed>  $itemOverrides
 */
function deliveryToday(Order $order, MealSlot $meal, array $deliveryOverrides = [], array $itemOverrides = []): Delivery
{
    $delivery = Delivery::factory()->for($order)->today()->create([
        'meal' => $meal,
        'status' => DeliveryStatus::Pending,
        ...$deliveryOverrides,
    ]);

    DeliveryItem::factory()->for($delivery)->create($itemOverrides);

    return $delivery;
}

test('guests are redirected to login from the admin dashboard', function () {
    $this->get('/admin')->assertRedirect(route('login'));
});

test('customers are forbidden from the admin dashboard', function () {
    $this->actingAs(User::factory()->create());

    $this->get('/admin')->assertForbidden();
});

test('admins can view the dashboard with all computed props', function () {
    $this->actingAs(User::factory()->admin()->create());

    $this->get('/admin')->assertOk()->assertInertia(
        fn (Assert $page) => $page
            ->component('admin/dashboard')
            ->has('cards.ongoingOrders.label')
            ->has('cards.ongoingOrders.count')
            ->has('cards.ongoingOrders.href')
            ->has('cards.unclosedOrders.count')
            ->has('cards.todayLunch.count')
            ->has('cards.todayDinner.count')
            ->has('cards.subscriptionsEndingSoon.count')
            ->has('revenue', 4)
            ->where('revenue.0.label', 'This month')
            ->where('revenue.1.label', 'Last 3 months')
            ->where('revenue.2.label', 'Last 6 months')
            ->where('revenue.3.label', 'This year')
            ->has('ordersByDish')
            ->has('subscriptionPicks'),
    );
});

test('ongoing orders card counts only ongoing orders', function () {
    $user = User::factory()->create();

    Order::factory()->for($user)->create(['status' => OrderStatus::Ongoing]);
    Order::factory()->for($user)->create(['status' => OrderStatus::Completed]);
    Order::factory()->for($user)->create(['status' => OrderStatus::Unpaid]);

    $this->actingAs(User::factory()->admin()->create())
        ->get('/admin')
        ->assertInertia(
            fn (Assert $page) => $page->where('cards.ongoingOrders.count', 1),
        );
});

test('unclosed orders card counts everything not completed or cancelled', function () {
    $user = User::factory()->create();

    Order::factory()->for($user)->create(['status' => OrderStatus::Unpaid]);
    Order::factory()->for($user)->create(['status' => OrderStatus::Ongoing]);
    Order::factory()->for($user)->create(['status' => OrderStatus::Completed]);
    // Cancelled is closed and must never be counted.
    Order::factory()->for($user)->create(['status' => OrderStatus::Cancelled]);

    $this->actingAs(User::factory()->admin()->create())
        ->get('/admin')
        ->assertInertia(
            fn (Assert $page) => $page->where('cards.unclosedOrders.count', 2),
        );
});

test('orders to deliver today are split by lunch and dinner', function () {
    $user = User::factory()->create();

    $ongoing = Order::factory()->for($user)->create([
        'status' => OrderStatus::Ongoing,
        'meals' => MealSelection::Both,
    ]);

    deliveryToday($ongoing, MealSlot::Lunch);
    deliveryToday($ongoing, MealSlot::Dinner);

    // A completed order's slot today is no longer "to deliver".
    $completed = Order::factory()->for($user)->create(['status' => OrderStatus::Completed]);
    deliveryToday($completed, MealSlot::Lunch);

    $this->actingAs(User::factory()->admin()->create())
        ->get('/admin')
        ->assertInertia(
            fn (Assert $page) => $page
                ->where('cards.todayLunch.count', 1)
                ->where('cards.todayDinner.count', 1),
        );
});

test('subscriptions ending soon counts orders within the configured window', function () {
    Setting::factory()->create([
        'storefront' => null,
        'key' => 'ending_soon_days',
        'value' => [3],
    ]);

    $user = User::factory()->create();

    // Three pending delivery days left: inside the window.
    subscriptionWithPendingDays($user, 3);
    // Four pending days: outside the window.
    subscriptionWithPendingDays($user, 4);

    $this->actingAs(User::factory()->admin()->create())
        ->get('/admin')
        ->assertInertia(
            fn (Assert $page) => $page->where('cards.subscriptionsEndingSoon.count', 1),
        );
});

test('revenue counts confirmed payments in the right range buckets', function () {
    $user = User::factory()->create();

    // Today: this month, and every wider bucket.
    paidOrder($user, [], ['amount' => 500]);
    // Two months ago (Oct 2026): last 3/6 months and this year, not this month.
    paidOrder($user, [], [
        'amount' => 700,
        'confirmed_at' => now()->subMonths(2),
    ]);
    // Four months ago (Aug 2026): last 6 months and this year only.
    paidOrder($user, [], [
        'amount' => 300,
        'confirmed_at' => now()->subMonths(4),
    ]);
    // Thirteen months ago (Nov 2025): no bucket reaches back that far.
    paidOrder($user, [], [
        'amount' => 200,
        'confirmed_at' => now()->subMonths(13),
    ]);

    // A pending payment is never revenue.
    $unpaid = Order::factory()->for($user)->create(['status' => OrderStatus::Ongoing]);
    Payment::factory()->for($unpaid)->create(['amount' => 999]);

    $this->actingAs(User::factory()->admin()->create())
        ->get('/admin')
        ->assertInertia(
            fn (Assert $page) => $page
                ->where('revenue.0.total', pesoAmount(500.0))
                ->where('revenue.1.total', pesoAmount(1200.0))
                ->where('revenue.2.total', pesoAmount(1500.0))
                ->where('revenue.3.total', pesoAmount(1500.0)),
        );
});

test('orders by dish ranks delivered quantity on paid orders only', function () {
    $user = User::factory()->create();

    $adobo = Dish::factory()->create(['name' => 'Adobo Bowl']);
    $sinigang = Dish::factory()->create(['name' => 'Sinigang Bowl']);
    $secret = Dish::factory()->create(['name' => 'Unpaid Dish']);

    $paid = paidOrder($user);

    $first = Delivery::factory()->for($paid)->create([
        'delivery_date' => now()->subDay()->toDateString(),
        'meal' => MealSlot::Lunch,
        'status' => DeliveryStatus::Delivered,
    ]);
    DeliveryItem::factory()->for($first)->create([
        'dish_id' => $adobo->id,
        'dish_name' => $adobo->name,
        'quantity' => 2,
    ]);

    $second = Delivery::factory()->for($paid)->create([
        'delivery_date' => now()->subDays(2)->toDateString(),
        'meal' => MealSlot::Dinner,
        'status' => DeliveryStatus::Delivered,
    ]);
    DeliveryItem::factory()->for($second)->create([
        'dish_id' => $adobo->id,
        'dish_name' => $adobo->name,
        'quantity' => 1,
    ]);

    $third = Delivery::factory()->for($paid)->create([
        'delivery_date' => now()->subDay()->toDateString(),
        'meal' => MealSlot::Dinner,
        'status' => DeliveryStatus::Delivered,
    ]);
    DeliveryItem::factory()->for($third)->create([
        'dish_id' => $sinigang->id,
        'dish_name' => $sinigang->name,
        'quantity' => 1,
    ]);

    // Items on an unpaid order are excluded no matter how big.
    $unpaid = Order::factory()->for($user)->create(['status' => OrderStatus::Unpaid]);
    $unpaidDelivery = Delivery::factory()->for($unpaid)->create([
        'delivery_date' => now()->toDateString(),
        'meal' => MealSlot::Lunch,
        'status' => DeliveryStatus::Pending,
    ]);
    DeliveryItem::factory()->for($unpaidDelivery)->create([
        'dish_id' => $secret->id,
        'dish_name' => $secret->name,
        'quantity' => 50,
    ]);

    $this->actingAs(User::factory()->admin()->create())
        ->get('/admin')
        ->assertInertia(
            fn (Assert $page) => $page
                ->has('ordersByDish', 2)
                ->where('ordersByDish.0.name', 'Adobo Bowl')
                ->where('ordersByDish.0.quantity', 3)
                ->where('ordersByDish.1.name', 'Sinigang Bowl'),
        );
});

test('subscription picks rank dishes in upcoming deliveries of active subscriptions', function () {
    $user = User::factory()->create();

    $adobo = Dish::factory()->create(['name' => 'Adobo Bowl']);
    $sinigang = Dish::factory()->create(['name' => 'Sinigang Bowl']);
    $single = Dish::factory()->create(['name' => 'Single Dish']);

    $subscription = Order::factory()->for($user)->create([
        'type' => OrderType::Subscription,
        'meals' => MealSelection::Lunch,
        'status' => OrderStatus::Ongoing,
    ]);

    deliveryToday($subscription, MealSlot::Lunch, [], [
        'dish_id' => $adobo->id,
        'dish_name' => $adobo->name,
        'quantity' => 3,
    ]);

    $tomorrow = Delivery::factory()->for($subscription)->create([
        'delivery_date' => now()->addDay()->toDateString(),
        'meal' => MealSlot::Lunch,
        'status' => DeliveryStatus::Pending,
    ]);
    DeliveryItem::factory()->for($tomorrow)->create([
        'dish_id' => $sinigang->id,
        'dish_name' => $sinigang->name,
        'quantity' => 2,
    ]);

    // An already-delivered slot is not an upcoming pick.
    $delivered = Delivery::factory()->for($subscription)->create([
        'delivery_date' => now()->subDay()->toDateString(),
        'meal' => MealSlot::Dinner,
        'status' => DeliveryStatus::Delivered,
    ]);
    DeliveryItem::factory()->for($delivered)->create([
        'dish_id' => $adobo->id,
        'dish_name' => $adobo->name,
        'quantity' => 10,
    ]);

    // Single orders never feed subscription picks, even with big quantities.
    $singleOrder = Order::factory()->for($user)->create([
        'type' => OrderType::Single,
        'status' => OrderStatus::Ongoing,
    ]);
    deliveryToday($singleOrder, MealSlot::Lunch, [], [
        'dish_id' => $single->id,
        'dish_name' => $single->name,
        'quantity' => 99,
    ]);

    $this->actingAs(User::factory()->admin()->create())
        ->get('/admin')
        ->assertInertia(
            fn (Assert $page) => $page
                ->has('subscriptionPicks', 2)
                ->where('subscriptionPicks.0.name', 'Adobo Bowl')
                ->where('subscriptionPicks.0.quantity', 3)
                ->where('subscriptionPicks.1.name', 'Sinigang Bowl'),
        );
});
