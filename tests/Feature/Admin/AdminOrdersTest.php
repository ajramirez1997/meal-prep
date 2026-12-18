<?php

use App\Enums\DeliveryStatus;
use App\Enums\MealSelection;
use App\Enums\MealSlot;
use App\Enums\OrderStatus;
use App\Enums\OrderType;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Enums\Storefront;
use App\Models\Delivery;
use App\Models\DeliveryItem;
use App\Models\Dish;
use App\Models\Order;
use App\Models\OrderStatusLog;
use App\Models\Payment;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

// Frozen Manila noon so "today" is deterministic no matter when the suite runs.
beforeEach(function () {
    Carbon::setTestNow('2026-12-16 12:00:00');
});

afterEach(function () {
    Carbon::setTestNow();
});

/**
 * An unpaid order with a pending payment, exactly as checkout leaves it.
 *
 * @param  array<string, mixed>  $orderOverrides
 * @param  array<string, mixed>  $paymentOverrides
 */
function unpaidOrder(User $user, array $orderOverrides = [], array $paymentOverrides = []): Order
{
    $order = Order::factory()->for($user)->unpaid()->create($orderOverrides);

    Payment::factory()->for($order)->create($paymentOverrides);

    return $order;
}

/**
 * A delivery on the frozen "today" with one dish item, defaulting to a
 * pending lunch slot.
 *
 * @param  array<string, mixed>  $deliveryOverrides
 * @param  array<string, mixed>  $itemOverrides
 */
function todayDelivery(Order $order, array $deliveryOverrides = [], array $itemOverrides = []): Delivery
{
    $delivery = Delivery::factory()->for($order)->today()->create([
        'meal' => MealSlot::Lunch,
        'status' => DeliveryStatus::Pending,
        ...$deliveryOverrides,
    ]);

    DeliveryItem::factory()->for($delivery)->create([
        'dish_name' => 'Adobo Bowl',
        ...$itemOverrides,
    ]);

    return $delivery;
}

/**
 * An ongoing subscription lunch order with $days pending deliveries, one
 * per day starting today. (Name kept distinct from DashboardTest's helper,
 * which Pest loads into the same process.)
 */
function endingSoonSubscription(User $user, int $days): Order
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
        Delivery::factory()->for($order)->create([
            'delivery_date' => now('Asia/Manila')->addDays($offset)->toDateString(),
            'meal' => MealSlot::Lunch,
            'status' => DeliveryStatus::Pending,
        ]);
    }

    return $order;
}

test('guests are redirected to login from the admin order list', function () {
    $this->get('/admin/orders')->assertRedirect(route('login'));
});

test('customers are forbidden from the admin order list', function () {
    $this->actingAs(User::factory()->create());

    $this->get('/admin/orders')->assertForbidden();
});

test('admins can view the order list with counts and eager deliveries', function () {
    $user = User::factory()->create();
    $order = unpaidOrder($user, ['days' => 2, 'meals' => MealSelection::Both]);
    todayDelivery($order, [], ['quantity' => 2]);

    $this->actingAs(User::factory()->admin()->create())
        ->get('/admin/orders')
        ->assertOk()
        ->assertInertia(
            fn (Assert $page) => $page
                ->component('admin/orders')
                ->has('orders.data', 1)
                ->has('orders.data.0.deliveries', 1)
                ->where('orders.data.0.deliveries.0.items.0.name', 'Adobo Bowl')
                ->where('orders.data.0.order_number', $order->order_number)
                ->where('orders.data.0.status', 'unpaid')
                ->where('orders.data.0.can_confirm_payment', true)
                ->where('counts.unpaid', 1)
                ->where('counts.ongoing', 0)
                ->where('counts.all', 1),
        );
});

test('a non-existent order shows a 404 to admins', function () {
    $this->actingAs(User::factory()->admin()->create());

    $this->get('/admin/orders/999999')->assertNotFound();
});

test('customers cannot open another order detail page', function () {
    $user = User::factory()->create();
    $order = unpaidOrder($user);

    $this->actingAs(User::factory()->create());

    $this->get("/admin/orders/{$order->id}")->assertForbidden();
});

test('admins can view the order detail page', function () {
    $user = User::factory()->create(['email' => 'maria@example.com']);
    $order = unpaidOrder($user, [
        'contact_name' => 'Maria Santos',
        'address' => '12 Katipunan Ave, QC',
    ]);
    todayDelivery($order);

    // The checkout always writes this first log entry; seed it so the
    // timeline has something to show.
    OrderStatusLog::factory()->for($order)->create([
        'from_status' => null,
        'to_status' => 'unpaid',
        'user_id' => $user->id,
        'note' => 'Order placed',
    ]);

    $this->actingAs(User::factory()->admin()->create())
        ->get("/admin/orders/{$order->id}")
        ->assertOk()
        ->assertInertia(
            fn (Assert $page) => $page
                ->component('admin/order-show')
                ->where('order.order_number', $order->order_number)
                ->where('order.customer.name', 'Maria Santos')
                ->where('order.customer.email', 'maria@example.com')
                ->where('order.customer.address', '12 Katipunan Ave, QC')
                ->has('order.deliveries', 1)
                ->has('order.deliveries.0.items.0.calories')
                ->has('order.status_logs', 1)
                ->where('order.status_logs.0.to', 'unpaid')
                ->where('order.status_logs.0.by', $user->name),
        );
});

test('confirming payment confirms the payment and moves unpaid to ongoing', function () {
    $admin = User::factory()->admin()->create();
    $user = User::factory()->create();
    $order = unpaidOrder($user);

    $this->actingAs($admin)
        ->post("/admin/orders/{$order->id}/confirm-payment")
        ->assertRedirect();

    $fresh = $order->refresh();

    expect($fresh->status)->toBe(OrderStatus::Ongoing);

    $payment = $fresh->payments()->first();

    expect($payment->status)->toBe(PaymentStatus::Confirmed)
        ->and($payment->confirmed_at)->not->toBeNull()
        ->and($payment->confirmed_by)->toBe($admin->id);

    $this->assertDatabaseHas('order_status_logs', [
        'order_id' => $order->id,
        'from_status' => 'unpaid',
        'to_status' => 'ongoing',
        'user_id' => $admin->id,
        'note' => 'Payment confirmed',
    ]);
});

test('an already ongoing order cannot have its payment confirmed again', function () {
    $admin = User::factory()->admin()->create();
    $user = User::factory()->create();

    $order = Order::factory()->for($user)->create(['status' => OrderStatus::Ongoing]);
    Payment::factory()->for($order)->create();

    $this->actingAs($admin)
        ->post("/admin/orders/{$order->id}/confirm-payment")
        ->assertSessionHasErrors('payment');

    expect($order->refresh()->status)->toBe(OrderStatus::Ongoing);
});

test('an unpaid order without a pending payment cannot be confirmed', function () {
    $admin = User::factory()->admin()->create();
    $user = User::factory()->create();

    $order = Order::factory()->for($user)->unpaid()->create();

    $this->actingAs($admin)
        ->post("/admin/orders/{$order->id}/confirm-payment")
        ->assertSessionHasErrors('payment');

    expect($order->refresh()->status)->toBe(OrderStatus::Unpaid);
});

test('an ongoing order with every delivery delivered can be completed', function () {
    $admin = User::factory()->admin()->create();
    $user = User::factory()->create();

    $order = Order::factory()->for($user)->create([
        'status' => OrderStatus::Ongoing,
        'days' => 1,
        'meals' => MealSelection::Lunch,
    ]);
    todayDelivery($order, ['status' => DeliveryStatus::Delivered]);

    $this->actingAs($admin)
        ->post("/admin/orders/{$order->id}/complete")
        ->assertRedirect();

    expect($order->refresh()->status)->toBe(OrderStatus::Completed);

    $this->assertDatabaseHas('order_status_logs', [
        'order_id' => $order->id,
        'from_status' => 'ongoing',
        'to_status' => 'completed',
        'user_id' => $admin->id,
        'note' => 'All deliveries finished',
    ]);
});

test('an order with a skipped and a delivered delivery can still be completed', function () {
    $admin = User::factory()->admin()->create();
    $user = User::factory()->create();

    $order = Order::factory()->for($user)->create([
        'status' => OrderStatus::Ongoing,
        'days' => 2,
        'meals' => MealSelection::Lunch,
    ]);
    todayDelivery($order, ['status' => DeliveryStatus::Delivered]);

    // One slot the customer skipped yesterday — finished, not active.
    $skipped = Delivery::factory()->for($order)->create([
        'delivery_date' => now()->subDay()->toDateString(),
        'meal' => MealSlot::Lunch,
        'status' => DeliveryStatus::Skipped,
    ]);
    DeliveryItem::factory()->for($skipped)->create();

    $this->actingAs($admin)
        ->post("/admin/orders/{$order->id}/complete")
        ->assertRedirect();

    expect($order->refresh()->status)->toBe(OrderStatus::Completed);
});

test('an order with a pending delivery cannot be completed', function () {
    $admin = User::factory()->admin()->create();
    $user = User::factory()->create();

    $order = Order::factory()->for($user)->create([
        'status' => OrderStatus::Ongoing,
        'days' => 1,
        'meals' => MealSelection::Lunch,
    ]);
    todayDelivery($order, ['status' => DeliveryStatus::Pending]);

    $this->actingAs($admin)
        ->post("/admin/orders/{$order->id}/complete")
        ->assertSessionHasErrors('order');

    expect($order->refresh()->status)->toBe(OrderStatus::Ongoing);
});

test('a completed order cannot be completed again', function () {
    $admin = User::factory()->admin()->create();
    $user = User::factory()->create();

    $order = Order::factory()->for($user)->create([
        'status' => OrderStatus::Completed,
        'days' => 1,
        'meals' => MealSelection::Lunch,
    ]);
    todayDelivery($order, ['status' => DeliveryStatus::Delivered]);

    $this->actingAs($admin)
        ->post("/admin/orders/{$order->id}/complete")
        ->assertSessionHasErrors('order');

    expect($order->refresh()->status)->toBe(OrderStatus::Completed);
});

test('an unpaid order can be cancelled with a status log', function () {
    $admin = User::factory()->admin()->create();
    $user = User::factory()->create();
    $order = unpaidOrder($user);

    $this->actingAs($admin)
        ->post("/admin/orders/{$order->id}/cancel")
        ->assertRedirect();

    expect($order->refresh()->status)->toBe(OrderStatus::Cancelled);

    $this->assertDatabaseHas('order_status_logs', [
        'order_id' => $order->id,
        'from_status' => 'unpaid',
        'to_status' => 'cancelled',
        'user_id' => $admin->id,
        'note' => 'Order cancelled by admin',
    ]);
});

test('a completed order cannot be cancelled', function () {
    $admin = User::factory()->admin()->create();
    $user = User::factory()->create();

    $order = Order::factory()->for($user)->create(['status' => OrderStatus::Completed]);

    $this->actingAs($admin)
        ->post("/admin/orders/{$order->id}/cancel")
        ->assertSessionHasErrors('order');

    expect($order->refresh()->status)->toBe(OrderStatus::Completed);
});

test('the tracking link can be saved on one of the order deliveries', function () {
    $admin = User::factory()->admin()->create();
    $user = User::factory()->create();

    $order = Order::factory()->for($user)->create(['status' => OrderStatus::Ongoing]);
    $delivery = todayDelivery($order);

    $this->actingAs($admin)
        ->post("/admin/orders/{$order->id}/deliveries/{$delivery->id}/tracking", [
            'tracking_link' => 'https://track.courier.example/abc123',
        ])
        ->assertRedirect();

    expect($delivery->refresh()->tracking_link)->toBe('https://track.courier.example/abc123');
});

test('an invalid tracking link is rejected', function () {
    $admin = User::factory()->admin()->create();
    $user = User::factory()->create();

    $order = Order::factory()->for($user)->create(['status' => OrderStatus::Ongoing]);
    $delivery = todayDelivery($order);

    $this->actingAs($admin)
        ->post("/admin/orders/{$order->id}/deliveries/{$delivery->id}/tracking", [
            'tracking_link' => 'not-a-url',
        ])
        ->assertSessionHasErrors('tracking_link');

    expect($delivery->refresh()->tracking_link)->toBeNull();
});

test('saving a tracking link on another order delivery is a 404', function () {
    $admin = User::factory()->admin()->create();
    $user = User::factory()->create();

    $order = Order::factory()->for($user)->create(['status' => OrderStatus::Ongoing]);
    $other = Order::factory()->for($user)->create(['status' => OrderStatus::Ongoing]);

    $otherDelivery = todayDelivery($other);

    $this->actingAs($admin)
        ->post("/admin/orders/{$order->id}/deliveries/{$otherDelivery->id}/tracking", [
            'tracking_link' => 'https://track.courier.example/abc123',
        ])
        ->assertNotFound();
});

test('an admin can set a delivery to delivered with a timestamp and a delivery log', function () {
    $admin = User::factory()->admin()->create();
    $user = User::factory()->create();

    $order = Order::factory()->for($user)->create(['status' => OrderStatus::Ongoing]);
    $delivery = todayDelivery($order);

    $this->actingAs($admin)
        ->post("/admin/orders/{$order->id}/deliveries/{$delivery->id}/status", [
            'status' => 'delivered',
        ])
        ->assertRedirect();

    $fresh = $order->refresh();

    // The order's own status is untouched by a delivery-level change.
    expect($fresh->status)->toBe(OrderStatus::Ongoing)
        ->and($delivery->refresh()->status)->toBe(DeliveryStatus::Delivered)
        ->and($delivery->delivered_at)->not->toBeNull();

    $this->assertDatabaseHas('order_status_logs', [
        'order_id' => $order->id,
        'from_status' => 'delivery:pending',
        'to_status' => 'delivery:delivered',
        'user_id' => $admin->id,
        'note' => 'Delivery Dec 16, 2026 lunch updated by admin',
    ]);
});

test('moving a delivered delivery back to preparing clears delivered_at and logs it', function () {
    $admin = User::factory()->admin()->create();
    $user = User::factory()->create();

    $order = Order::factory()->for($user)->create(['status' => OrderStatus::Ongoing]);
    $delivery = todayDelivery($order, [
        'status' => DeliveryStatus::Delivered,
        'delivered_at' => now()->subHour(),
    ]);

    $this->actingAs($admin)
        ->post("/admin/orders/{$order->id}/deliveries/{$delivery->id}/status", [
            'status' => 'preparing',
        ])
        ->assertRedirect();

    expect($delivery->refresh()->status)->toBe(DeliveryStatus::Preparing)
        ->and($delivery->delivered_at)->toBeNull();

    $this->assertDatabaseHas('order_status_logs', [
        'order_id' => $order->id,
        'from_status' => 'delivery:delivered',
        'to_status' => 'delivery:preparing',
        'user_id' => $admin->id,
    ]);
});

test('re-submitting the current delivery status writes no duplicate log', function () {
    $admin = User::factory()->admin()->create();
    $user = User::factory()->create();

    $order = Order::factory()->for($user)->create(['status' => OrderStatus::Ongoing]);
    $delivery = todayDelivery($order, ['status' => DeliveryStatus::Preparing]);

    $this->actingAs($admin)
        ->post("/admin/orders/{$order->id}/deliveries/{$delivery->id}/status", [
            'status' => 'preparing',
        ])
        ->assertRedirect();

    expect($delivery->refresh()->status)->toBe(DeliveryStatus::Preparing)
        ->and($order->statusLogs()->count())->toBe(0);
});

test('an invalid delivery status is rejected and nothing changes', function () {
    $admin = User::factory()->admin()->create();
    $user = User::factory()->create();

    $order = Order::factory()->for($user)->create(['status' => OrderStatus::Ongoing]);
    $delivery = todayDelivery($order);

    $this->actingAs($admin)
        ->post("/admin/orders/{$order->id}/deliveries/{$delivery->id}/status", [
            'status' => 'pending',
        ])
        ->assertSessionHasErrors('status');

    $this->actingAs($admin)
        ->post("/admin/orders/{$order->id}/deliveries/{$delivery->id}/status", [
            'status' => 'not-a-status',
        ])
        ->assertSessionHasErrors('status');

    expect($delivery->refresh()->status)->toBe(DeliveryStatus::Pending)
        ->and($delivery->delivered_at)->toBeNull()
        ->and($order->statusLogs()->count())->toBe(0);
});

test('setting a delivery status on another order delivery is a 404', function () {
    $admin = User::factory()->admin()->create();
    $user = User::factory()->create();

    $order = Order::factory()->for($user)->create(['status' => OrderStatus::Ongoing]);
    $other = Order::factory()->for($user)->create(['status' => OrderStatus::Ongoing]);

    $otherDelivery = todayDelivery($other);

    $this->actingAs($admin)
        ->post("/admin/orders/{$order->id}/deliveries/{$otherDelivery->id}/status", [
            'status' => 'delivered',
        ])
        ->assertNotFound();

    expect($otherDelivery->refresh()->status)->toBe(DeliveryStatus::Pending);
});

test('guests are redirected and customers forbidden from the delivery status control', function () {
    $user = User::factory()->create();
    $order = Order::factory()->for($user)->create(['status' => OrderStatus::Ongoing]);
    $delivery = todayDelivery($order);

    $this->post("/admin/orders/{$order->id}/deliveries/{$delivery->id}/status", [
        'status' => 'delivered',
    ])->assertRedirect(route('login'));

    $this->actingAs(User::factory()->create())
        ->post("/admin/orders/{$order->id}/deliveries/{$delivery->id}/status", [
            'status' => 'delivered',
        ])
        ->assertForbidden();

    expect($delivery->refresh()->status)->toBe(DeliveryStatus::Pending);
});

test('the CSV export downloads the filtered orders with formula injection protection', function () {
    $admin = User::factory()->admin()->create();
    $user = User::factory()->create();

    $unpaid = unpaidOrder($user, [
        'contact_name' => '=SUM(A1:A5)',
        'phone' => '+63 917 000 0000',
    ]);

    $completed = Order::factory()->for($user)->create(['status' => OrderStatus::Completed]);

    $response = $this->actingAs($admin)->get('/admin/orders/export?status=unpaid');

    $response->assertOk();

    $content = $response->streamedContent();

    expect($response->headers->get('Content-Disposition'))->toContain('attachment')
        ->and($content)->toContain('"Order number","Placed at",Customer')
        // The malicious customer name and the +63 phone are neutralized
        // with a leading apostrophe: no cell starts with "=" or "+".
        ->toContain("'=SUM(A1:A5)")
        ->toContain("'+63 917 000 0000")
        ->toContain($unpaid->order_number)
        ->and($content)->not->toContain($completed->order_number);
});

test('status storefront and today filters narrow the list', function () {
    $user = User::factory()->create();

    $onyx = Order::factory()->for($user)
        ->unpaid()
        ->forStorefront(Storefront::Onyx)
        ->create();
    todayDelivery($onyx);

    $leaf = Order::factory()->for($user)->create([
        'status' => OrderStatus::Ongoing,
        'storefront' => Storefront::Leaf,
    ]);
    Delivery::factory()->for($leaf)->create([
        'delivery_date' => now()->addDay()->toDateString(),
        'meal' => MealSlot::Lunch,
        'status' => DeliveryStatus::Pending,
    ]);

    $admin = User::factory()->admin()->create();

    $this->actingAs($admin)->get('/admin/orders?status=unpaid')
        ->assertInertia(
            fn (Assert $page) => $page
                ->has('orders.data', 1)
                ->where('orders.data.0.id', $onyx->id),
        );

    $this->actingAs($admin)->get('/admin/orders?status=unclosed')
        ->assertInertia(
            fn (Assert $page) => $page->has('orders.data', 2),
        );

    $this->actingAs($admin)->get('/admin/orders?storefront=leaf')
        ->assertInertia(
            fn (Assert $page) => $page
                ->has('orders.data', 1)
                ->where('orders.data.0.id', $leaf->id),
        );

    $this->actingAs($admin)->get('/admin/orders?view=today')
        ->assertInertia(
            fn (Assert $page) => $page
                ->has('orders.data', 1)
                ->where('orders.data.0.id', $onyx->id),
        );

    $this->actingAs($admin)->get('/admin/orders?view=today&meal=lunch')
        ->assertInertia(
            fn (Assert $page) => $page->has('orders.data', 1),
        );

    $this->actingAs($admin)->get('/admin/orders?view=today&meal=dinner')
        ->assertInertia(
            fn (Assert $page) => $page->has('orders.data', 0),
        );
});

test('the ending-soon view shows ongoing subscriptions within the window', function () {
    $user = User::factory()->create();

    $inside = endingSoonSubscription($user, 3);
    endingSoonSubscription($user, 5);

    $admin = User::factory()->admin()->create();

    $this->actingAs($admin)->get('/admin/orders?type=subscription&view=ending-soon')
        ->assertInertia(
            fn (Assert $page) => $page
                ->has('orders.data', 1)
                ->where('orders.data.0.id', $inside->id),
        );
});

test('search matches order number, contact name and user email', function () {
    $user = User::factory()->create(['email' => 'maria@example.com']);

    $matched = Order::factory()->for($user)->create(['contact_name' => 'Maria Santos']);
    Order::factory()
        ->for(User::factory()->create(['email' => 'other@example.com']))
        ->create(['contact_name' => 'Someone Else']);

    $admin = User::factory()->admin()->create();

    $this->actingAs($admin)->get('/admin/orders?q=maria')
        ->assertInertia(
            fn (Assert $page) => $page
                ->has('orders.data', 1)
                ->where('orders.data.0.id', $matched->id),
        );
});

test('the list paginates at fifteen orders per page', function () {
    $user = User::factory()->create();
    Order::factory()->for($user)->count(16)->create();

    $this->actingAs(User::factory()->admin()->create())
        ->get('/admin/orders')
        ->assertInertia(
            fn (Assert $page) => $page
                ->has('orders.data', 15)
                ->where('orders.total', 16),
        );
});

test('the kitchen sheet aggregates dish quantities by meal for the chosen date', function () {
    $user = User::factory()->create();
    $first = Order::factory()->for($user)->create();
    $second = Order::factory()->for($user)->create();

    todayDelivery($first, [], ['quantity' => 1]);
    todayDelivery($second, [], ['quantity' => 2]);
    todayDelivery($first, ['meal' => MealSlot::Dinner], ['dish_name' => 'Sinigang Bowl']);

    // Tomorrow: never on today's sheet.
    $tomorrow = Delivery::factory()->for($first)->create([
        'delivery_date' => now()->addDay()->toDateString(),
        'meal' => MealSlot::Lunch,
        'status' => DeliveryStatus::Pending,
    ]);
    DeliveryItem::factory()->for($tomorrow)->create(['dish_name' => 'Tomorrow Dish']);

    // Skipped today (dinner slot): the kitchen does not cook it.
    todayDelivery(
        $second,
        ['meal' => MealSlot::Dinner, 'status' => DeliveryStatus::Skipped],
        ['dish_name' => 'Skipped Dish'],
    );

    $this->actingAs(User::factory()->admin()->create())
        ->get('/admin/orders/kitchen-sheet')
        ->assertOk()
        ->assertInertia(
            fn (Assert $page) => $page
                ->component('admin/print/kitchen')
                ->where('sheet.date', '2026-12-16')
                ->has('sheet.groups', 2)
                ->where('sheet.groups.0.meal', 'lunch')
                ->where('sheet.groups.0.rows.0.name', 'Adobo Bowl')
                ->where('sheet.groups.0.rows.0.quantity', 3)
                ->where('sheet.groups.1.meal', 'dinner')
                ->where('sheet.groups.1.rows.0.name', 'Sinigang Bowl'),
        );

    // An explicit ?date narrows the sheet to that day.
    $this->actingAs(User::factory()->admin()->create())
        ->get('/admin/orders/kitchen-sheet?date=2026-12-17')
        ->assertInertia(
            fn (Assert $page) => $page
                ->where('sheet.date', '2026-12-17')
                ->has('sheet.groups', 1)
                ->where('sheet.groups.0.rows.0.name', 'Tomorrow Dish'),
        );
});

test('the delivery sheet lists each delivery with address and items', function () {
    $user = User::factory()->create();

    $order = Order::factory()->for($user)->create([
        'contact_name' => 'Juan Dela Cruz',
        'phone' => '+63 917 555 0101',
        'address' => '12 Katipunan Ave, QC',
        'landmark' => 'Blue gate',
        'delivery_window' => '10:00 AM - 12:00 PM',
    ]);
    todayDelivery($order, [], ['quantity' => 2]);

    $this->actingAs(User::factory()->admin()->create())
        ->get('/admin/orders/delivery-sheet')
        ->assertOk()
        ->assertInertia(
            fn (Assert $page) => $page
                ->component('admin/print/delivery')
                ->where('sheet.date', '2026-12-16')
                ->has('sheet.rows', 1)
                ->where('sheet.rows.0.customer', 'Juan Dela Cruz')
                ->where('sheet.rows.0.phone', '+63 917 555 0101')
                ->where('sheet.rows.0.address', '12 Katipunan Ave, QC')
                ->where('sheet.rows.0.landmark', 'Blue gate')
                ->where('sheet.rows.0.items.0.name', 'Adobo Bowl')
                ->where('sheet.rows.0.items.0.quantity', 2),
        );
});

// ---- Cash payment method (admin walk-in orders) ----

function adminOrderPayload(User $customer, Dish $dish, string $start): array
{
    return [
        'customer_id' => $customer->id,
        'storefront' => 'onyx',
        'type' => 'single',
        'meals' => 'lunch',
        'days' => 1,
        'start_date' => $start,
        'contact_name' => $customer->name,
        'phone' => '+63 917 999 0000',
        'address' => '12 Katipunan Ave, QC',
        'selections' => [$start => ['lunch' => $dish->id]],
        'payment_method' => 'cash',
    ];
}

test('cash taken at the counter stores a confirmed cash payment and starts the order ongoing', function () {
    $customer = User::factory()->create();
    $dish = Dish::factory()->create(['price' => 300]);
    $start = now('Asia/Manila')->addDay()->toDateString();

    $this->actingAs($admin = User::factory()->admin()->create())
        ->post('/admin/orders', [
            ...adminOrderPayload($customer, $dish, $start),
            'already_paid' => true,
        ])
        ->assertRedirect(route('admin.orders.index'));

    $order = Order::query()->where('user_id', $customer->id)->firstOrFail();
    $payment = $order->payments->first();

    expect($order->status)->toBe(OrderStatus::Ongoing)
        ->and($payment->method)->toBe(PaymentMethod::Cash)
        ->and($payment->status)->toBe(PaymentStatus::Confirmed)
        ->and($payment->confirmed_at)->not->toBeNull()
        ->and($payment->confirmed_by)->toBe($admin->id);
});

test('cash without the walk-in switch stays unpaid with a pending payment', function () {
    $customer = User::factory()->create();
    $dish = Dish::factory()->create(['price' => 300]);
    $start = now('Asia/Manila')->addDay()->toDateString();

    $this->actingAs(User::factory()->admin()->create())
        ->post('/admin/orders', adminOrderPayload($customer, $dish, $start))
        ->assertRedirect(route('admin.orders.index'));

    $order = Order::query()->where('user_id', $customer->id)->firstOrFail();
    $payment = $order->payments->first();

    expect($order->status)->toBe(OrderStatus::Unpaid)
        ->and($payment->method)->toBe(PaymentMethod::Cash)
        ->and($payment->status)->toBe(PaymentStatus::Pending)
        ->and($payment->confirmed_at)->toBeNull();
});
