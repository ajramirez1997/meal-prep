<?php

use App\Enums\DeliveryStatus;
use App\Enums\MealSelection;
use App\Enums\MealSlot;
use App\Enums\OrderStatus;
use App\Enums\OrderType;
use App\Enums\PaymentMethod;
use App\Enums\Storefront;
use App\Models\BusinessClosure;
use App\Models\Delivery;
use App\Models\DeliveryItem;
use App\Models\Dish;
use App\Models\Order;
use App\Models\Payment;
use App\Models\User;
use App\Policies\OrderPolicy;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

// Frozen Manila noon so "tomorrow" is deterministic no matter when the suite
// runs: the delivery-edit rules (move to tomorrow or later) are relative to
// store time. The seeded delivery dates below all stay in the future.
beforeEach(function () {
    Carbon::setTestNow('2026-06-13 12:00:00');
});

afterEach(function () {
    Carbon::setTestNow();
});

/**
 * A deterministic subscription order with deliveries and one item each, for
 * the My Orders pages. Defaults: 3 lunch days, 2026-06-15 → 2026-06-17,
 * first day delivered, the rest pending.
 *
 * @param  array<string, mixed>  $orderOverrides
 * @param  list<array<string, mixed>>  $deliveries  attributes per Delivery factory
 */
function myOrder(User $user, Storefront $storefront, array $orderOverrides = [], array $deliveries = []): Order
{
    $order = Order::factory()->create([
        'user_id' => $user->id,
        'storefront' => $storefront,
        'type' => OrderType::Subscription,
        'meals' => MealSelection::Lunch,
        'days' => 3,
        'status' => OrderStatus::Ongoing,
        'start_date' => '2026-06-15',
        'end_date' => '2026-06-17',
        'total' => 450,
        ...$orderOverrides,
    ]);

    $slots = [
        ['delivery_date' => '2026-06-15', 'status' => DeliveryStatus::Delivered],
        ['delivery_date' => '2026-06-16', 'status' => DeliveryStatus::Pending],
        ['delivery_date' => '2026-06-17', 'status' => DeliveryStatus::Pending],
    ];

    foreach ($deliveries === [] ? $slots : $deliveries as $attributes) {
        $delivery = Delivery::factory()->for($order)->create([
            'meal' => MealSlot::Lunch,
            'status' => DeliveryStatus::Pending,
            'delivery_date' => '2026-06-16',
            ...$attributes,
        ]);

        DeliveryItem::factory()->for($delivery)->create([
            'dish_name' => 'Adobo Bowl',
            'quantity' => 1,
            'unit_price' => 150,
            'line_total' => 150,
            'calories' => 520,
        ]);
    }

    return $order;
}

test('guests are redirected to login from the my orders pages', function () {
    $this->get('/onyx/orders')->assertRedirect(route('login'));

    $this->get('/onyx/orders/MP-20260615-0001')->assertRedirect(route('login'));
});

test('unverified users can still view their orders', function () {
    $user = User::factory()->unverified()->create();

    myOrder($user, Storefront::Onyx);

    $this->actingAs($user)->get('/onyx/orders')->assertOk();
});

test('the orders page lists only the user\'s orders for the current storefront', function () {
    $user = User::factory()->create();
    $other = User::factory()->create();

    $mine = myOrder($user, Storefront::Onyx);
    myOrder($other, Storefront::Onyx);
    myOrder($user, Storefront::Leaf);

    $this->actingAs($user)
        ->get('/onyx/orders')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('site/orders')
            ->has('orders.data', 1)
            ->where('orders.data.0.order_number', $mine->order_number)
            ->where('orders.data.0.status', 'ongoing')
            ->where('orders.data.0.type_label', 'Subscription')
            ->where('orders.data.0.meals_label', 'Lunch')
            ->where('orders.data.0.days', 3)
            ->where('orders.data.0.progress.day', 1)
            ->where('orders.data.0.progress.days', 3)
            ->where('orders.data.0.next_delivery_date', '2026-06-16')
            ->where('orders.data.0.total', '₱450.00'),
        );
});

test('the orders page paginates after ten orders', function () {
    $user = User::factory()->create();

    foreach (range(1, 11) as $i) {
        myOrder($user, Storefront::Onyx, [
            'order_number' => sprintf('MP-20260615-%04d', $i),
        ]);
    }

    $this->actingAs($user)
        ->get('/onyx/orders')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->has('orders.data', 10)
            ->where('orders.current_page', 1)
            ->where('orders.total', 11)
            ->where('orders.last_page', 2)
            ->has('orders.links'),
        );

    $this->actingAs($user)
        ->get('/onyx/orders?page=2')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->has('orders.data', 1)
            ->where('orders.current_page', 2),
        );
});

test('the owner sees the order detail with deliveries, items and payment', function () {
    $user = User::factory()->create();

    $order = myOrder($user, Storefront::Onyx, [], [
        ['delivery_date' => '2026-06-15', 'status' => DeliveryStatus::Delivered],
        ['delivery_date' => '2026-06-16', 'status' => DeliveryStatus::Pending],
        [
            'delivery_date' => '2026-06-17',
            'status' => DeliveryStatus::Pending,
            'tracking_link' => 'https://lalamove.example.com/track/123',
        ],
    ]);

    Payment::factory()->for($order)->confirmed()->create([
        'method' => PaymentMethod::Gcash,
        'amount' => 450,
    ]);

    $this->actingAs($user)
        ->get('/onyx/orders/'.$order->order_number)
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('site/order-show')
            ->where('order.order_number', $order->order_number)
            ->where('order.status', 'ongoing')
            ->where('order.total', '₱450.00')
            ->where('order.payment.method_label', 'GCash')
            ->where('order.payment.status', 'confirmed')
            ->where('order.payment.amount', '₱450.00')
            ->has('order.deliveries', 3)
            ->where('order.deliveries.0.status', 'delivered')
            ->where('order.deliveries.0.meal', 'lunch')
            ->has('order.deliveries.0.items', 1)
            ->where('order.deliveries.0.items.0.name', 'Adobo Bowl')
            ->where('order.deliveries.0.items.0.quantity', 1)
            ->where('order.deliveries.0.items.0.price', '₱150.00')
            ->where('order.deliveries.0.items.0.calories', 520)
            ->where('order.deliveries.2.status', 'pending')
            ->where(
                'order.deliveries.2.tracking_link',
                'https://lalamove.example.com/track/123',
            ),
        );
});

test('a non-owner gets a 404 on the order detail page', function () {
    $owner = User::factory()->create();
    $other = User::factory()->create();

    $order = myOrder($owner, Storefront::Onyx);

    $this->actingAs($other)
        ->get('/onyx/orders/'.$order->order_number)
        ->assertNotFound();
});

test('the order policy only lets the owner view an order', function () {
    $owner = User::factory()->create();
    $other = User::factory()->create();

    $order = Order::factory()->create(['user_id' => $owner->id]);

    $policy = new OrderPolicy;

    expect($policy->view($owner, $order))->toBeTrue()
        ->and($policy->view($other, $order))->toBeFalse();
});

test('the owner can skip a pending delivery at least 48 hours out and earn a credit', function () {
    $user = User::factory()->create();

    $order = myOrder($user, Storefront::Onyx, [], [
        ['delivery_date' => '2026-06-15', 'status' => DeliveryStatus::Delivered],
        ['delivery_date' => '2026-06-16', 'status' => DeliveryStatus::Pending],
        ['delivery_date' => '2026-06-17', 'status' => DeliveryStatus::Pending],
    ]);

    $delivery = $order->deliveries()->whereDate('delivery_date', '2026-06-16')->first();

    expect($delivery)->not->toBeNull();

    $this->actingAs($user)
        ->post("/onyx/orders/{$order->order_number}/deliveries/{$delivery->id}/skip")
        ->assertRedirect()
        ->assertInertiaFlash('toast');

    expect($delivery->refresh()->status)->toBe(DeliveryStatus::Skipped)
        // The approved skip earns one meal credit.
        ->and($delivery->skip_credit)->toBeTrue()
        ->and($delivery->notes)->not->toBeNull()
        // Nothing else changes: the other slots and the order itself.
        ->and($order->refresh()->status)->toBe(OrderStatus::Ongoing)
        ->and($order->deliveries()->whereDate('delivery_date', '2026-06-17')->first()->status)
        ->toBe(DeliveryStatus::Pending)
        ->and($order->deliveries()->whereDate('delivery_date', '2026-06-15')->first()->status)
        ->toBe(DeliveryStatus::Delivered);
});

test('a delivery less than 48 hours out cannot be skipped', function () {
    $user = User::factory()->create();

    $order = myOrder($user, Storefront::Onyx, [], [
        // "Now" is frozen at 2026-06-13 noon Manila, so 06-14 is one day
        // out — inside the 48-hour notice window.
        ['delivery_date' => '2026-06-14', 'status' => DeliveryStatus::Pending],
    ]);

    $delivery = $order->deliveries()->first();

    expect($delivery)->not->toBeNull();

    $this->actingAs($user)
        ->post("/onyx/orders/{$order->order_number}/deliveries/{$delivery->id}/skip")
        ->assertInvalid(['delivery' => 'Skips need 48 hours notice — contact us for urgent changes.']);

    expect($delivery->refresh()->status)->toBe(DeliveryStatus::Pending)
        ->and($delivery->skip_credit)->toBeFalse();
});

test('a delivery exactly two days out can still be skipped', function () {
    $user = User::factory()->create();

    $order = myOrder($user, Storefront::Onyx, [], [
        // 06-15 is exactly the 48-hour cutoff date (now + 2 days): allowed.
        ['delivery_date' => '2026-06-15', 'status' => DeliveryStatus::Pending],
    ]);

    $delivery = $order->deliveries()->first();

    expect($delivery)->not->toBeNull();

    $this->actingAs($user)
        ->post("/onyx/orders/{$order->order_number}/deliveries/{$delivery->id}/skip")
        ->assertRedirect()
        ->assertInertiaFlash('toast');

    expect($delivery->refresh()->status)->toBe(DeliveryStatus::Skipped)
        ->and($delivery->skip_credit)->toBeTrue();
});

test('the order detail page reports the meal credit balance', function () {
    $user = User::factory()->create();

    $order = myOrder($user, Storefront::Onyx, [], [
        ['delivery_date' => '2026-06-15', 'status' => DeliveryStatus::Delivered],
        [
            'delivery_date' => '2026-06-16',
            'status' => DeliveryStatus::Skipped,
            'skip_credit' => true,
        ],
        ['delivery_date' => '2026-06-17', 'status' => DeliveryStatus::Pending],
    ]);

    $this->actingAs($user)
        ->get('/onyx/orders/'.$order->order_number)
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('site/order-show')
            ->where('order.meal_credits', 1)
            ->where('order.deliveries.1.status', 'skipped')
            ->where('order.deliveries.1.skip_credit', true)
            ->where('order.deliveries.2.skip_credit', false),
        );

    // A skipped delivery without a credit does not count towards the figure.
    $spent = $order->deliveries()->whereDate('delivery_date', '2026-06-16')->first();

    $spent->update(['skip_credit' => false]);

    $this->actingAs($user)
        ->get('/onyx/orders/'.$order->order_number)
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('order.meal_credits', 0),
        );
});

test('a delivery that is not pending cannot be skipped', function () {
    $user = User::factory()->create();

    $order = myOrder($user, Storefront::Onyx, [], [
        ['delivery_date' => '2026-06-15', 'status' => DeliveryStatus::Delivered],
    ]);

    $delivery = $order->deliveries()->first();

    expect($delivery)->not->toBeNull();

    $this->actingAs($user)
        ->post("/onyx/orders/{$order->order_number}/deliveries/{$delivery->id}/skip")
        ->assertInvalid('delivery');

    expect($delivery->refresh()->status)->toBe(DeliveryStatus::Delivered);
});

test('another user cannot skip a delivery on someone else\'s order', function () {
    $owner = User::factory()->create();
    $other = User::factory()->create();

    $order = myOrder($owner, Storefront::Onyx);

    // deliveries() sorts by date: the first slot is the delivered one.
    $delivery = $order->deliveries()->first();

    expect($delivery)->not->toBeNull();

    $this->actingAs($other)
        ->post("/onyx/orders/{$order->order_number}/deliveries/{$delivery->id}/skip")
        ->assertNotFound();

    expect($delivery->refresh()->status)->toBe(DeliveryStatus::Delivered)
        ->and($order->deliveries()->count())->toBe(3);
});

test('a delivery id from another order cannot be skipped through this order', function () {
    $user = User::factory()->create();

    $order = myOrder($user, Storefront::Onyx);
    $otherOrder = myOrder($user, Storefront::Onyx);

    $foreignDelivery = $otherOrder->deliveries()->first();

    expect($foreignDelivery)->not->toBeNull();

    $this->actingAs($user)
        ->post("/onyx/orders/{$order->order_number}/deliveries/{$foreignDelivery->id}/skip")
        ->assertNotFound();

    expect($foreignDelivery->refresh()->status)->toBe(DeliveryStatus::Delivered)
        ->and($order->deliveries()->where('status', DeliveryStatus::Skipped)->count())->toBe(0);
});

test('guests are redirected to login from the delivery edit endpoints', function () {
    $user = User::factory()->create();

    $order = myOrder($user, Storefront::Onyx);
    $delivery = $order->deliveries()->first();

    expect($delivery)->not->toBeNull();

    $this->post("/onyx/orders/{$order->order_number}/deliveries/{$delivery->id}/dish", [
        'dish_id' => 1,
    ])->assertRedirect(route('login'));

    $this->post("/onyx/orders/{$order->order_number}/deliveries/{$delivery->id}/date", [
        'new_date' => '2026-06-18',
    ])->assertRedirect(route('login'));

    $this->post("/onyx/orders/{$order->order_number}/deliveries/{$delivery->id}/credit", [
        'new_date' => '2026-06-18',
        'slot' => 'lunch',
    ])->assertRedirect(route('login'));

    $this->post("/onyx/orders/{$order->order_number}/deliveries/{$delivery->id}/restore")
        ->assertRedirect(route('login'));
});

test('the order detail page carries the active dish list for the editor', function () {
    $user = User::factory()->create();

    $order = myOrder($user, Storefront::Onyx);

    // Pin the items' snapshot dishes to a known active dish so the list
    // order is deterministic ("Adobo Bowl" sorts before "Chicken Inasal").
    $snapshotDish = Dish::factory()->create(['name' => 'Adobo Bowl', 'price' => 150]);
    DeliveryItem::query()
        ->whereIn('delivery_id', $order->deliveries()->pluck('id'))
        ->update(['dish_id' => $snapshotDish->id]);

    // Drop the stray factory dishes the item snapshots were created with,
    // so the catalog assertion below is deterministic.
    Dish::query()->whereKeyNot($snapshotDish->getKey())->delete();

    $extra = Dish::factory()->create(['name' => 'Chicken Inasal', 'price' => 180]);
    Dish::factory()->inactive()->create(['name' => 'Retired Soup']);

    $this->actingAs($user)
        ->get('/onyx/orders/'.$order->order_number)
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('site/order-show')
            // The snapshot dish of each item plus the active one; the
            // inactive dish is never offered for a swap.
            ->has('dishes', 2)
            ->where('dishes.1.id', $extra->id)
            ->where('dishes.1.name', 'Chicken Inasal')
            ->where('dishes.1.price_label', '₱180.00')
            ->has('order.deliveries.1.items.0.dish_id'),
        );
});

test('the owner can swap the dish on a pending delivery', function () {
    $user = User::factory()->create();

    $order = myOrder($user, Storefront::Onyx, [], [
        ['delivery_date' => '2026-06-15', 'status' => DeliveryStatus::Delivered],
        ['delivery_date' => '2026-06-16', 'status' => DeliveryStatus::Pending],
        ['delivery_date' => '2026-06-17', 'status' => DeliveryStatus::Pending],
    ]);

    $delivery = $order->deliveries()->whereDate('delivery_date', '2026-06-16')->first();

    expect($delivery)->not->toBeNull();

    // Quantity 2 in the snapshot: the swap must preserve it and reprice.
    $delivery->items()->update(['quantity' => 2, 'line_total' => 300]);

    $dish = Dish::factory()->withMacros(35.0, 40.0, 12.0)->create([
        'name' => 'Chicken Inasal',
        'price' => 180,
    ]);

    $this->actingAs($user)
        ->post("/onyx/orders/{$order->order_number}/deliveries/{$delivery->id}/dish", [
            'dish_id' => $dish->id,
        ])
        ->assertRedirect()
        ->assertInertiaFlash('toast');

    $items = $delivery->refresh()->items;

    expect($items)->toHaveCount(1)
        ->and($items[0]->dish_id)->toBe($dish->id)
        ->and($items[0]->dish_name)->toBe('Chicken Inasal')
        ->and((float) $items[0]->unit_price)->toBe(180.0)
        ->and($items[0]->quantity)->toBe(2)
        ->and((float) $items[0]->line_total)->toBe(360.0)
        ->and($items[0]->calories)->toBe($dish->calories)
        ->and((float) $items[0]->protein)->toBe(35.0)
        ->and((float) $items[0]->carbs)->toBe(40.0)
        ->and((float) $items[0]->fat)->toBe(12.0)
        // Nothing else changes: the order totals and the other slots'
        // items stay exactly as they were.
        ->and($order->refresh()->total)->toBe('450.00')
        ->and($order->deliveries()->whereDate('delivery_date', '2026-06-17')->first()->items[0]->dish_name)
        ->toBe('Adobo Bowl')
        ->and($order->deliveries()->whereDate('delivery_date', '2026-06-15')->first()->items[0]->dish_name)
        ->toBe('Adobo Bowl');
});

test('a delivery that is not pending cannot have its dish changed', function () {
    $user = User::factory()->create();

    $order = myOrder($user, Storefront::Onyx, [], [
        ['delivery_date' => '2026-06-15', 'status' => DeliveryStatus::Delivered],
    ]);

    $delivery = $order->deliveries()->first();

    expect($delivery)->not->toBeNull();

    $dish = Dish::factory()->create(['name' => 'Chicken Inasal']);

    $this->actingAs($user)
        ->post("/onyx/orders/{$order->order_number}/deliveries/{$delivery->id}/dish", [
            'dish_id' => $dish->id,
        ])
        ->assertInvalid('delivery');

    expect($delivery->refresh()->items)->toHaveCount(1)
        ->and($delivery->items[0]->dish_name)->toBe('Adobo Bowl');
});

test('an inactive dish cannot be swapped in', function () {
    $user = User::factory()->create();

    $order = myOrder($user, Storefront::Onyx);

    $delivery = $order->deliveries()->whereDate('delivery_date', '2026-06-16')->first();

    expect($delivery)->not->toBeNull();

    $dish = Dish::factory()->inactive()->create(['name' => 'Retired Soup']);

    $this->actingAs($user)
        ->post("/onyx/orders/{$order->order_number}/deliveries/{$delivery->id}/dish", [
            'dish_id' => $dish->id,
        ])
        ->assertInvalid('dish_id');

    expect($delivery->refresh()->items)->toHaveCount(1)
        ->and($delivery->items[0]->dish_name)->toBe('Adobo Bowl');
});

test('another user cannot change the dish on someone else\'s order', function () {
    $owner = User::factory()->create();
    $other = User::factory()->create();

    $order = myOrder($owner, Storefront::Onyx);

    $delivery = $order->deliveries()->first();

    expect($delivery)->not->toBeNull();

    $dish = Dish::factory()->create();

    $this->actingAs($other)
        ->post("/onyx/orders/{$order->order_number}/deliveries/{$delivery->id}/dish", [
            'dish_id' => $dish->id,
        ])
        ->assertNotFound();

    expect($delivery->refresh()->items)->toHaveCount(1)
        ->and($delivery->items[0]->dish_name)->toBe('Adobo Bowl');
});

test('a delivery id from another order cannot be swapped through this order', function () {
    $user = User::factory()->create();

    $order = myOrder($user, Storefront::Onyx);
    $otherOrder = myOrder($user, Storefront::Onyx);

    $foreignDelivery = $otherOrder->deliveries()->first();

    expect($foreignDelivery)->not->toBeNull();

    $dish = Dish::factory()->create();

    $this->actingAs($user)
        ->post("/onyx/orders/{$order->order_number}/deliveries/{$foreignDelivery->id}/dish", [
            'dish_id' => $dish->id,
        ])
        ->assertNotFound();

    expect($foreignDelivery->refresh()->items)->toHaveCount(1)
        ->and($foreignDelivery->items[0]->dish_name)->toBe('Adobo Bowl');
});

test('the owner can move a pending delivery to another open date', function () {
    $user = User::factory()->create();

    // A 4-day plan (end 06-18) with a gap on 06-16: the move stays inside
    // the plan window, so the end date must not stretch.
    $order = myOrder($user, Storefront::Onyx, [
        'days' => 4,
        'end_date' => '2026-06-18',
    ], [
        ['delivery_date' => '2026-06-15', 'status' => DeliveryStatus::Delivered],
        ['delivery_date' => '2026-06-18', 'status' => DeliveryStatus::Pending],
    ]);

    $delivery = $order->deliveries()->whereDate('delivery_date', '2026-06-18')->first();

    expect($delivery)->not->toBeNull();

    $this->actingAs($user)
        ->post("/onyx/orders/{$order->order_number}/deliveries/{$delivery->id}/date", [
            'new_date' => '2026-06-16',
        ])
        ->assertRedirect()
        ->assertInertiaFlash('toast');

    expect($delivery->refresh()->delivery_date->toDateString())->toBe('2026-06-16')
        // The plan window only stretches when the move goes past its end.
        ->and($order->refresh()->end_date->toDateString())->toBe('2026-06-18')
        ->and($order->refresh()->status)->toBe(OrderStatus::Ongoing)
        ->and($order->deliveries()->whereDate('delivery_date', '2026-06-15')->first()->status)
        ->toBe(DeliveryStatus::Delivered);
});

test('moving a delivery past the plan extends the order end date', function () {
    $user = User::factory()->create();

    $order = myOrder($user, Storefront::Onyx, [], [
        ['delivery_date' => '2026-06-15', 'status' => DeliveryStatus::Delivered],
        ['delivery_date' => '2026-06-16', 'status' => DeliveryStatus::Pending],
        ['delivery_date' => '2026-06-17', 'status' => DeliveryStatus::Pending],
    ]);

    $delivery = $order->deliveries()->whereDate('delivery_date', '2026-06-17')->first();

    expect($delivery)->not->toBeNull();

    $this->actingAs($user)
        ->post("/onyx/orders/{$order->order_number}/deliveries/{$delivery->id}/date", [
            'new_date' => '2026-06-20',
        ])
        ->assertRedirect()
        ->assertInertiaFlash('toast');

    expect($delivery->refresh()->delivery_date->toDateString())->toBe('2026-06-20')
        ->and($order->refresh()->end_date->toDateString())->toBe('2026-06-20')
        ->and($order->refresh()->days)->toBe(3);
});

test('a delivery cannot move onto a date with a same-meal slot', function () {
    $user = User::factory()->create();

    $order = myOrder($user, Storefront::Onyx, [], [
        ['delivery_date' => '2026-06-16', 'status' => DeliveryStatus::Pending],
        ['delivery_date' => '2026-06-18', 'status' => DeliveryStatus::Pending],
    ]);

    $delivery = $order->deliveries()->whereDate('delivery_date', '2026-06-16')->first();

    expect($delivery)->not->toBeNull();

    $this->actingAs($user)
        ->post("/onyx/orders/{$order->order_number}/deliveries/{$delivery->id}/date", [
            'new_date' => '2026-06-18',
        ])
        ->assertInvalid('new_date');

    expect($delivery->refresh()->delivery_date->toDateString())->toBe('2026-06-16');
});

test('a delivery can move onto a date that only has a different meal slot', function () {
    $user = User::factory()->create();

    $order = myOrder($user, Storefront::Onyx, ['meals' => MealSelection::Both], [
        [
            'delivery_date' => '2026-06-16',
            'meal' => MealSlot::Lunch,
            'status' => DeliveryStatus::Pending,
        ],
        [
            'delivery_date' => '2026-06-18',
            'meal' => MealSlot::Dinner,
            'status' => DeliveryStatus::Pending,
        ],
    ]);

    $lunch = $order->deliveries()
        ->whereDate('delivery_date', '2026-06-16')
        ->where('meal', MealSlot::Lunch)
        ->first();

    expect($lunch)->not->toBeNull();

    $this->actingAs($user)
        ->post("/onyx/orders/{$order->order_number}/deliveries/{$lunch->id}/date", [
            'new_date' => '2026-06-18',
        ])
        ->assertRedirect()
        ->assertInertiaFlash('toast');

    expect($lunch->refresh()->delivery_date->toDateString())->toBe('2026-06-18')
        ->and($order->deliveries()
            ->whereDate('delivery_date', '2026-06-18')
            ->where('meal', MealSlot::Dinner)
            ->first()->status)
        ->toBe(DeliveryStatus::Pending);
});

test('a delivery cannot move onto a kitchen-closed date', function () {
    $user = User::factory()->create();

    $order = myOrder($user, Storefront::Onyx);

    $delivery = $order->deliveries()->whereDate('delivery_date', '2026-06-16')->first();

    expect($delivery)->not->toBeNull();

    // Global closure (no storefront): blocks every storefront.
    BusinessClosure::factory()->create(['date' => '2026-06-18', 'storefront' => null]);

    $this->actingAs($user)
        ->post("/onyx/orders/{$order->order_number}/deliveries/{$delivery->id}/date", [
            'new_date' => '2026-06-18',
        ])
        ->assertInvalid('new_date');

    expect($delivery->refresh()->delivery_date->toDateString())->toBe('2026-06-16');
});

test('a storefront-specific closure does not block other storefronts', function () {
    $user = User::factory()->create();

    $order = myOrder($user, Storefront::Leaf);

    $delivery = $order->deliveries()->whereDate('delivery_date', '2026-06-16')->first();

    expect($delivery)->not->toBeNull();

    // Closed for Onyx only: the Leaf order may still move there.
    BusinessClosure::factory()->create(['date' => '2026-06-18', 'storefront' => 'onyx']);

    $this->actingAs($user)
        ->post("/leaf/orders/{$order->order_number}/deliveries/{$delivery->id}/date", [
            'new_date' => '2026-06-18',
        ])
        ->assertRedirect()
        ->assertInertiaFlash('toast');

    expect($delivery->refresh()->delivery_date->toDateString())->toBe('2026-06-18');
});

test('a delivery cannot move to today or the past', function () {
    $user = User::factory()->create();

    $order = myOrder($user, Storefront::Onyx);

    $delivery = $order->deliveries()->whereDate('delivery_date', '2026-06-16')->first();

    expect($delivery)->not->toBeNull();

    // "Now" is frozen at 2026-06-13 noon Manila: 06-13 is today, 06-12 is
    // the past, and both are before the tomorrow floor.
    $this->actingAs($user)
        ->post("/onyx/orders/{$order->order_number}/deliveries/{$delivery->id}/date", [
            'new_date' => '2026-06-13',
        ])
        ->assertInvalid('new_date');

    $this->actingAs($user)
        ->post("/onyx/orders/{$order->order_number}/deliveries/{$delivery->id}/date", [
            'new_date' => '2026-06-12',
        ])
        ->assertInvalid('new_date');

    expect($delivery->refresh()->delivery_date->toDateString())->toBe('2026-06-16');
});

test('another user cannot move someone else\'s delivery', function () {
    $owner = User::factory()->create();
    $other = User::factory()->create();

    $order = myOrder($owner, Storefront::Onyx);

    $delivery = $order->deliveries()->first();

    expect($delivery)->not->toBeNull();

    $this->actingAs($other)
        ->post("/onyx/orders/{$order->order_number}/deliveries/{$delivery->id}/date", [
            'new_date' => '2026-06-18',
        ])
        ->assertNotFound();

    expect($delivery->refresh()->delivery_date->toDateString())->toBe('2026-06-15');
});

test('the owner can restore a skipped delivery and the credit is cleared', function () {
    $user = User::factory()->create();

    $order = myOrder($user, Storefront::Onyx, [], [
        ['delivery_date' => '2026-06-15', 'status' => DeliveryStatus::Delivered],
        [
            'delivery_date' => '2026-06-16',
            'status' => DeliveryStatus::Skipped,
            'skip_credit' => true,
        ],
        ['delivery_date' => '2026-06-17', 'status' => DeliveryStatus::Pending],
    ]);

    $delivery = $order->deliveries()->whereDate('delivery_date', '2026-06-16')->first();

    expect($delivery)->not->toBeNull();

    $this->actingAs($user)
        ->post("/onyx/orders/{$order->order_number}/deliveries/{$delivery->id}/restore")
        ->assertRedirect()
        ->assertInertiaFlash('toast');

    expect($delivery->refresh()->status)->toBe(DeliveryStatus::Pending)
        // Restoring is free: the credit is cleared, nothing is consumed.
        ->and($delivery->skip_credit)->toBeFalse()
        ->and($delivery->delivery_date->toDateString())->toBe('2026-06-16')
        ->and($order->refresh()->end_date->toDateString())->toBe('2026-06-17')
        ->and($delivery->notes)->not->toBeNull()
        // Nothing else changes: the other slots and the order itself.
        ->and($order->deliveries()->whereDate('delivery_date', '2026-06-17')->first()->status)
        ->toBe(DeliveryStatus::Pending)
        ->and($order->deliveries()->whereDate('delivery_date', '2026-06-15')->first()->status)
        ->toBe(DeliveryStatus::Delivered);
});

test('only skipped deliveries can be restored', function () {
    $user = User::factory()->create();

    $order = myOrder($user, Storefront::Onyx, [], [
        ['delivery_date' => '2026-06-15', 'status' => DeliveryStatus::Delivered],
    ]);

    $delivery = $order->deliveries()->first();

    expect($delivery)->not->toBeNull();

    $this->actingAs($user)
        ->post("/onyx/orders/{$order->order_number}/deliveries/{$delivery->id}/restore")
        ->assertInvalid('delivery');

    expect($delivery->refresh()->status)->toBe(DeliveryStatus::Delivered);
});

test('another user cannot restore someone else\'s delivery', function () {
    $owner = User::factory()->create();
    $other = User::factory()->create();

    $order = myOrder($owner, Storefront::Onyx, [], [
        ['delivery_date' => '2026-06-16', 'status' => DeliveryStatus::Skipped],
    ]);

    $delivery = $order->deliveries()->whereDate('delivery_date', '2026-06-16')->first();

    expect($delivery)->not->toBeNull();

    $this->actingAs($other)
        ->post("/onyx/orders/{$order->order_number}/deliveries/{$delivery->id}/restore")
        ->assertNotFound();

    expect($delivery->refresh()->status)->toBe(DeliveryStatus::Skipped);
});

test('the owner can use a meal credit to move the meal to a future day and slot', function () {
    $user = User::factory()->create();

    $order = myOrder($user, Storefront::Onyx, [], [
        ['delivery_date' => '2026-06-15', 'status' => DeliveryStatus::Delivered],
        [
            'delivery_date' => '2026-06-16',
            'status' => DeliveryStatus::Skipped,
            'skip_credit' => true,
            'tracking_link' => 'https://lalamove.example.com/track/old',
        ],
        ['delivery_date' => '2026-06-17', 'status' => DeliveryStatus::Pending],
    ]);

    $delivery = $order->deliveries()->whereDate('delivery_date', '2026-06-16')->first();

    expect($delivery)->not->toBeNull();

    $this->actingAs($user)
        ->post("/onyx/orders/{$order->order_number}/deliveries/{$delivery->id}/credit", [
            'new_date' => '2026-06-20',
            'slot' => 'dinner',
        ])
        ->assertRedirect()
        ->assertInertiaFlash('toast');

    expect($delivery->refresh()->status)->toBe(DeliveryStatus::Pending)
        // The meal returns to the plan exactly where the customer chose:
        // the slot may differ from the original (lunch credit → dinner).
        ->and($delivery->delivery_date->toDateString())->toBe('2026-06-20')
        ->and($delivery->meal)->toBe(MealSlot::Dinner)
        ->and($delivery->skip_credit)->toBeFalse()
        ->and($delivery->tracking_link)->toBeNull()
        // The move lands past the plan's last day, stretching the end date.
        ->and($order->refresh()->end_date->toDateString())->toBe('2026-06-20')
        // The credit balance is back to zero.
        ->and($order->deliveries()->where('skip_credit', true)->count())->toBe(0);
});

test('a meal credit cannot be used on a date with a same-slot delivery', function () {
    $user = User::factory()->create();

    $order = myOrder($user, Storefront::Onyx, [], [
        [
            'delivery_date' => '2026-06-16',
            'status' => DeliveryStatus::Skipped,
            'skip_credit' => true,
        ],
        ['delivery_date' => '2026-06-18', 'status' => DeliveryStatus::Pending],
    ]);

    $delivery = $order->deliveries()->whereDate('delivery_date', '2026-06-16')->first();

    expect($delivery)->not->toBeNull();

    $this->actingAs($user)
        ->post("/onyx/orders/{$order->order_number}/deliveries/{$delivery->id}/credit", [
            'new_date' => '2026-06-18',
            'slot' => 'lunch',
        ])
        ->assertInvalid('new_date');

    expect($delivery->refresh()->status)->toBe(DeliveryStatus::Skipped)
        ->and($delivery->skip_credit)->toBeTrue()
        ->and($delivery->delivery_date->toDateString())->toBe('2026-06-16');
});

test('a meal credit can be used on a date that only has a different meal slot', function () {
    $user = User::factory()->create();

    $order = myOrder($user, Storefront::Onyx, ['meals' => MealSelection::Both], [
        [
            'delivery_date' => '2026-06-16',
            'meal' => MealSlot::Lunch,
            'status' => DeliveryStatus::Skipped,
            'skip_credit' => true,
        ],
        [
            'delivery_date' => '2026-06-18',
            'meal' => MealSlot::Dinner,
            'status' => DeliveryStatus::Pending,
        ],
    ]);

    $lunch = $order->deliveries()
        ->whereDate('delivery_date', '2026-06-16')
        ->where('meal', MealSlot::Lunch)
        ->first();

    expect($lunch)->not->toBeNull();

    $this->actingAs($user)
        ->post("/onyx/orders/{$order->order_number}/deliveries/{$lunch->id}/credit", [
            'new_date' => '2026-06-18',
            'slot' => 'lunch',
        ])
        ->assertRedirect()
        ->assertInertiaFlash('toast');

    expect($lunch->refresh()->delivery_date->toDateString())->toBe('2026-06-18')
        ->and($lunch->status)->toBe(DeliveryStatus::Pending)
        ->and($order->deliveries()
            ->whereDate('delivery_date', '2026-06-18')
            ->where('meal', MealSlot::Dinner)
            ->first()->status)
        ->toBe(DeliveryStatus::Pending);
});

test('a meal credit cannot be used on a kitchen-closed date', function () {
    $user = User::factory()->create();

    $order = myOrder($user, Storefront::Onyx, [], [
        [
            'delivery_date' => '2026-06-16',
            'status' => DeliveryStatus::Skipped,
            'skip_credit' => true,
        ],
    ]);

    $delivery = $order->deliveries()->first();

    expect($delivery)->not->toBeNull();

    // Global closure (no storefront): blocks every storefront.
    BusinessClosure::factory()->create(['date' => '2026-06-18', 'storefront' => null]);

    $this->actingAs($user)
        ->post("/onyx/orders/{$order->order_number}/deliveries/{$delivery->id}/credit", [
            'new_date' => '2026-06-18',
            'slot' => 'lunch',
        ])
        ->assertInvalid('new_date');

    expect($delivery->refresh()->status)->toBe(DeliveryStatus::Skipped)
        ->and($delivery->delivery_date->toDateString())->toBe('2026-06-16');
});

test('a meal credit cannot be used on today or the past', function () {
    $user = User::factory()->create();

    $order = myOrder($user, Storefront::Onyx, [], [
        [
            'delivery_date' => '2026-06-16',
            'status' => DeliveryStatus::Skipped,
            'skip_credit' => true,
        ],
    ]);

    $delivery = $order->deliveries()->first();

    expect($delivery)->not->toBeNull();

    // "Now" is frozen at 2026-06-13 noon Manila: 06-13 is today, 06-12 is
    // the past, and both are before the tomorrow floor.
    $this->actingAs($user)
        ->post("/onyx/orders/{$order->order_number}/deliveries/{$delivery->id}/credit", [
            'new_date' => '2026-06-13',
            'slot' => 'lunch',
        ])
        ->assertInvalid('new_date');

    $this->actingAs($user)
        ->post("/onyx/orders/{$order->order_number}/deliveries/{$delivery->id}/credit", [
            'new_date' => '2026-06-12',
            'slot' => 'lunch',
        ])
        ->assertInvalid('new_date');

    expect($delivery->refresh()->status)->toBe(DeliveryStatus::Skipped)
        ->and($delivery->skip_credit)->toBeTrue()
        ->and($delivery->delivery_date->toDateString())->toBe('2026-06-16');
});

test('a skipped delivery without a credit cannot use the credit endpoint', function () {
    $user = User::factory()->create();

    $order = myOrder($user, Storefront::Onyx, [], [
        // Skipped, but the credit was already spent (skip_credit false).
        [
            'delivery_date' => '2026-06-16',
            'status' => DeliveryStatus::Skipped,
            'skip_credit' => false,
        ],
    ]);

    $delivery = $order->deliveries()->first();

    expect($delivery)->not->toBeNull();

    $this->actingAs($user)
        ->post("/onyx/orders/{$order->order_number}/deliveries/{$delivery->id}/credit", [
            'new_date' => '2026-06-20',
            'slot' => 'dinner',
        ])
        ->assertInvalid('delivery');

    expect($delivery->refresh()->status)->toBe(DeliveryStatus::Skipped)
        ->and($delivery->delivery_date->toDateString())->toBe('2026-06-16');
});

test('another user cannot use a credit on someone else\'s delivery', function () {
    $owner = User::factory()->create();
    $other = User::factory()->create();

    $order = myOrder($owner, Storefront::Onyx, [], [
        [
            'delivery_date' => '2026-06-16',
            'status' => DeliveryStatus::Skipped,
            'skip_credit' => true,
        ],
    ]);

    $delivery = $order->deliveries()->whereDate('delivery_date', '2026-06-16')->first();

    expect($delivery)->not->toBeNull();

    $this->actingAs($other)
        ->post("/onyx/orders/{$order->order_number}/deliveries/{$delivery->id}/credit", [
            'new_date' => '2026-06-20',
            'slot' => 'dinner',
        ])
        ->assertNotFound();

    expect($delivery->refresh()->status)->toBe(DeliveryStatus::Skipped)
        ->and($delivery->skip_credit)->toBeTrue()
        ->and($delivery->delivery_date->toDateString())->toBe('2026-06-16');
});
