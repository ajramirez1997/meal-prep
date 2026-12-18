<?php

use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Models\Delivery;
use App\Models\DeliveryArea;
use App\Models\Dish;
use App\Models\Order;
use App\Models\Payment;
use App\Models\Setting;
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

// ---- Customer List ----

test('guests are redirected to login from the customer list', function () {
    $this->get('/admin/customers')->assertRedirect(route('login'));
});

test('customers are forbidden from the customer list', function () {
    $this->actingAs(User::factory()->create());

    $this->get('/admin/customers')->assertForbidden();
});

test('admins see customers with stats, order counts and block state', function () {
    $active = User::factory()->create(['name' => 'Active Amy']);
    $blocked = User::factory()->create(['name' => 'Blocked Bob', 'blocked_at' => now()]);
    User::factory()->admin()->create(); // never listed as a customer

    Order::factory()->for($active)->create();

    $this->actingAs(User::factory()->admin()->create())
        ->get('/admin/customers')
        ->assertOk()
        ->assertInertia(
            fn (Assert $page) => $page
                ->component('admin/customers')
                ->has('customers.data', 2)
                ->where('stats.total', 2)
                ->where('stats.blocked', 1)
                ->where('stats.with_orders', 1)
                ->where('customers.data.0.name', 'Blocked Bob')
                ->where('customers.data.0.blocked', true)
                ->where('customers.data.1.name', 'Active Amy')
                ->where('customers.data.1.blocked', false)
                ->where('customers.data.1.orders_count', 1),
        );
});

test('the customer list search matches name, email and phone', function () {
    User::factory()->create(['name' => 'Maria Santos', 'phone' => '+63 917 111 2222']);
    User::factory()->create(['name' => 'Juan Dela Cruz', 'phone' => '+63 917 333 4444']);

    $admin = User::factory()->admin()->create();

    $this->actingAs($admin)->get('/admin/customers?q=maria')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->has('customers.data', 1));

    $this->actingAs($admin)->get('/admin/customers?q=333%204444')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->has('customers.data', 1));
});

test('the customer list status filter narrows to blocked or active', function () {
    User::factory()->create(['blocked_at' => now()]);
    User::factory()->create();

    $admin = User::factory()->admin()->create();

    $this->actingAs($admin)->get('/admin/customers?status=blocked')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->has('customers.data', 1));

    $this->actingAs($admin)->get('/admin/customers?status=active')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->has('customers.data', 1));
});

// ---- Create / edit CRUD ----

test('admins can create a customer with a verified email and customer role', function () {
    $admin = User::factory()->admin()->create();

    $this->actingAs($admin)->post('/admin/customers', [
        'name' => 'Walk In Wendy',
        'email' => 'wendy@example.com',
        'phone' => '+63 917 555 6666',
        'address' => '12 Katipunan Ave, QC',
        'password' => 'super-secret-pass',
        'password_confirmation' => 'super-secret-pass',
    ])->assertRedirect(route('admin.customers.index'));

    $user = User::query()->where('email', 'wendy@example.com')->firstOrFail();

    expect($user->role->value)->toBe('customer')
        ->and($user->email_verified_at)->not->toBeNull()
        ->and($user->isBlocked())->toBeFalse();
});

test('customer creation validates the email uniqueness and password confirmation', function () {
    User::factory()->create(['email' => 'taken@example.com']);

    $this->actingAs(User::factory()->admin()->create())
        ->post('/admin/customers', [
            'name' => 'Duplicate Dan',
            'email' => 'taken@example.com',
            'password' => 'short',
            'password_confirmation' => 'different',
        ])
        ->assertSessionHasErrors(['email', 'password']);
});

test('admins can edit a customer without touching the password', function () {
    $customer = User::factory()->create(['name' => 'Old Name']);
    $originalHash = $customer->password;

    $this->actingAs(User::factory()->admin()->create())
        ->put("/admin/customers/{$customer->id}", [
            'name' => 'New Name',
            'email' => $customer->email,
            'phone' => '+63 917 777 8888',
        ])
        ->assertRedirect(route('admin.customers.index'));

    $customer->refresh();

    expect($customer->name)->toBe('New Name')
        ->and($customer->phone)->toBe('+63 917 777 8888')
        ->and($customer->password)->toBe($originalHash);
});

test('editing a non-customer account is a 404', function () {
    $admin = User::factory()->admin()->create();

    $this->actingAs($admin)->get("/admin/customers/{$admin->id}/edit")->assertNotFound();
    $this->actingAs($admin)->put("/admin/customers/{$admin->id}", [
        'name' => 'Hacked',
        'email' => $admin->email,
    ])->assertNotFound();
});

test('an optional new password is hashed on update', function () {
    $customer = User::factory()->create();

    $this->actingAs(User::factory()->admin()->create())
        ->put("/admin/customers/{$customer->id}", [
            'name' => $customer->name,
            'email' => $customer->email,
            'password' => 'brand-new-password',
            'password_confirmation' => 'brand-new-password',
        ])->assertRedirect(route('admin.customers.index'));

    expect(password_verify('brand-new-password', $customer->refresh()->password))->toBeTrue();
});

// ---- Delivery details on the customer forms ----

test('the customer forms serve active areas, delivery windows and the saved details', function () {
    // Deactivated first so sort order by sort_order is observable.
    DeliveryArea::factory()->create([
        'name' => 'Imus',
        'fee' => 50.0,
        'sort_order' => 1,
    ]);
    DeliveryArea::factory()->create([
        'name' => 'Bacoor',
        'fee' => 75.5,
        'sort_order' => 2,
    ]);
    DeliveryArea::factory()->create([
        'name' => 'Retired Area',
        'sort_order' => 0,
        'active' => false,
    ]);

    Setting::create([
        'storefront' => null,
        'key' => 'delivery_window_options',
        'value' => ['9AM - 12NN', '1PM - 4PM'],
    ]);

    $customer = User::factory()->create([
        'landmark' => 'Beside the blue gate',
        'allergies' => 'Peanuts, shellfish',
        'delivery_window' => '9AM - 12NN',
    ]);

    $this->actingAs(User::factory()->admin()->create())
        ->get('/admin/customers/create')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('admin/customers-create')
            ->has('areas', 2)
            ->where('areas.0.name', 'Imus')
            ->where('areas.0.fee_label', '₱50.00')
            ->where('areas.1.name', 'Bacoor')
            ->where('areas.1.fee_label', '₱75.50')
            ->has('deliveryWindows', 2)
            ->where('deliveryWindows.0', '9AM - 12NN'),
        );

    // The saved area above is active for the edit prefill.
    $customer->update(['delivery_area_id' => DeliveryArea::query()->where('name', 'Imus')->value('id')]);

    $this->actingAs(User::factory()->admin()->create())
        ->get("/admin/customers/{$customer->id}/edit")
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('admin/customers-edit')
            ->where('customer.landmark', 'Beside the blue gate')
            ->where('customer.allergies', 'Peanuts, shellfish')
            ->where('customer.delivery_area_id', $customer->refresh()->delivery_area_id)
            ->where('customer.delivery_window', '9AM - 12NN'),
        );
});

test('admins can create a customer with delivery details', function () {
    Setting::create([
        'storefront' => null,
        'key' => 'delivery_window_options',
        'value' => ['9AM - 12NN', '1PM - 4PM'],
    ]);

    $area = DeliveryArea::factory()->create(['name' => 'Imus', 'fee' => 50.0]);

    $this->actingAs(User::factory()->admin()->create())
        ->post('/admin/customers', [
            'name' => 'Walk In Wendy',
            'email' => 'wendy-delivery@example.com',
            'address' => '12 Katipunan Ave, QC',
            'landmark' => 'Beside the blue gate',
            'allergies' => 'Peanuts, shellfish',
            'delivery_area_id' => (string) $area->id,
            'delivery_window' => '1PM - 4PM',
            'password' => 'super-secret-pass',
            'password_confirmation' => 'super-secret-pass',
        ])->assertRedirect(route('admin.customers.index'));

    $user = User::query()->where('email', 'wendy-delivery@example.com')->firstOrFail();

    expect($user->landmark)->toBe('Beside the blue gate')
        ->and($user->allergies)->toBe('Peanuts, shellfish')
        ->and($user->delivery_area_id)->toBe($area->id)
        ->and($user->delivery_window)->toBe('1PM - 4PM');
});

test('admins can update a customer\'s delivery details', function () {
    Setting::create([
        'storefront' => null,
        'key' => 'delivery_window_options',
        'value' => ['9AM - 12NN', '1PM - 4PM'],
    ]);

    $oldArea = DeliveryArea::factory()->create();
    $newArea = DeliveryArea::factory()->create();
    $customer = User::factory()->create([
        'landmark' => 'Old landmark',
        'allergies' => 'Peanuts',
        'delivery_area_id' => $oldArea->id,
        'delivery_window' => '9AM - 12NN',
    ]);

    $this->actingAs(User::factory()->admin()->create())
        ->put("/admin/customers/{$customer->id}", [
            'name' => $customer->name,
            'email' => $customer->email,
            'landmark' => 'Beside the blue gate',
            'allergies' => 'Peanuts, shellfish',
            'delivery_area_id' => (string) $newArea->id,
            'delivery_window' => '1PM - 4PM',
        ])->assertRedirect(route('admin.customers.index'));

    $customer->refresh();

    expect($customer->landmark)->toBe('Beside the blue gate')
        ->and($customer->allergies)->toBe('Peanuts, shellfish')
        ->and($customer->delivery_area_id)->toBe($newArea->id)
        ->and($customer->delivery_window)->toBe('1PM - 4PM');

    // Blank / unset fields clear the saved details again.
    $this->actingAs(User::factory()->admin()->create())
        ->put("/admin/customers/{$customer->id}", [
            'name' => $customer->name,
            'email' => $customer->email,
            'landmark' => '',
            'allergies' => '',
            'delivery_area_id' => '',
            'delivery_window' => '',
        ])->assertRedirect(route('admin.customers.index'));

    $customer->refresh();

    expect($customer->landmark)->toBeNull()
        ->and($customer->allergies)->toBeNull()
        ->and($customer->delivery_area_id)->toBeNull()
        ->and($customer->delivery_window)->toBeNull();
});

test('customer delivery details validation rejects inactive areas, unknown windows and over-long text', function () {
    $area = DeliveryArea::factory()->create(['active' => false]);

    $this->actingAs(User::factory()->admin()->create())
        ->post('/admin/customers', [
            'name' => 'Careful Carla',
            'email' => 'carla@example.com',
            'landmark' => str_repeat('x', 256),
            'allergies' => str_repeat('y', 256),
            'delivery_area_id' => $area->id,
            'delivery_window' => 'Midnight express',
            'password' => 'super-secret-pass',
            'password_confirmation' => 'super-secret-pass',
        ])->assertSessionHasErrors(['landmark', 'allergies', 'delivery_area_id', 'delivery_window']);

    expect(User::query()->where('email', 'carla@example.com')->exists())->toBeFalse();
});

test('the admin order wizard carries the customer\'s saved delivery details for prefill', function () {
    $area = DeliveryArea::factory()->create();
    $customer = User::factory()->create([
        'landmark' => 'Beside the blue gate',
        'allergies' => 'Peanuts, shellfish',
        'delivery_area_id' => $area->id,
        'delivery_window' => '9AM - 12NN',
    ]);

    $this->actingAs(User::factory()->admin()->create())
        ->get('/admin/orders/create')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('admin/order-create')
            ->where('customers.0.id', $customer->id)
            ->where('customers.0.landmark', 'Beside the blue gate')
            ->where('customers.0.allergies', 'Peanuts, shellfish')
            ->where('customers.0.delivery_area_id', $area->id)
            ->where('customers.0.delivery_window', '9AM - 12NN'),
        );
});

// ---- Block / unblock ----

test('blocking stamps blocked_at and unblocking clears it', function () {
    $customer = User::factory()->create();

    $this->actingAs(User::factory()->admin()->create())
        ->post("/admin/customers/{$customer->id}/toggle-block")
        ->assertRedirect();

    expect($customer->refresh()->isBlocked())->toBeTrue();

    $this->actingAs(User::factory()->admin()->create())
        ->post("/admin/customers/{$customer->id}/toggle-block")
        ->assertRedirect();

    expect($customer->refresh()->isBlocked())->toBeFalse();
});

test('a blocked customer is rejected at login with a clear message', function () {
    $customer = User::factory()->create([
        'email' => 'blocked@example.com',
        'password' => 'password',
        'blocked_at' => now(),
    ]);

    Order::factory()->for($customer)->create();

    $response = $this->post(route('login.store'), [
        'email' => 'blocked@example.com',
        'password' => 'password',
    ]);

    $response->assertSessionHasErrors('email');
    $this->assertGuest();
});

test('blocking a customer keeps their orders and history untouched', function () {
    $customer = User::factory()->create();

    $order = Order::factory()->for($customer)->create();
    $statusBefore = $order->status;
    Payment::factory()->for($order)->create();

    $this->actingAs(User::factory()->admin()->create())
        ->post("/admin/customers/{$customer->id}/toggle-block")
        ->assertRedirect();

    $customer->refresh();

    expect($customer->orders()->count())->toBe(1)
        ->and($order->refresh()->status)->toBe($statusBefore)
        ->and($order->payments()->count())->toBe(1);
});

// ---- Admin order creation on behalf of a customer ----

test('the admin order create page serves customers, dishes and per-storefront settings', function () {
    $customer = User::factory()->create();
    $dish = Dish::factory()->create();

    $this->actingAs(User::factory()->admin()->create())
        ->get('/admin/orders/create')
        ->assertOk()
        ->assertInertia(
            fn (Assert $page) => $page
                ->component('admin/order-create')
                ->has('customers', 1)
                ->where('customers.0.id', $customer->id)
                ->has('dishes', 1)
                ->where('dishes.0.id', $dish->id)
                ->has('areas.onyx')
                ->has('deliveryWindows.onyx')
                ->has('subscriptionDayOptions.onyx')
                ->has('storefronts', 3),
        );
});

test('the admin order preview returns server-computed prices and dates', function () {
    $customer = User::factory()->create();
    $dish = Dish::factory()->create(['price' => 250.5]);

    $start = now('Asia/Manila')->addDay()->toDateString();

    $this->actingAs(User::factory()->admin()->create())
        ->postJson('/admin/orders/preview', [
            'storefront' => 'onyx',
            'customer_id' => $customer->id,
            'type' => 'single',
            'meals' => 'lunch',
            'days' => 1,
            'start_date' => $start,
            'selections' => [$start => ['lunch' => $dish->id]],
        ])
        ->assertOk()
        ->assertJsonPath('breakdown.subtotal', 250.5)
        ->assertJsonPath('missingSlots', 0)
        ->assertJsonPath('deliveryDates.0', $start);
});

test('an admin can place an unpaid order for a customer', function () {
    $customer = User::factory()->create();
    $dish = Dish::factory()->create(['price' => 300]);
    $start = now('Asia/Manila')->addDay()->toDateString();

    $this->actingAs($admin = User::factory()->admin()->create())
        ->post('/admin/orders', [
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
            'payment_method' => 'gcash',
        ])
        ->assertRedirect(route('admin.orders.index'));

    $order = Order::query()->where('user_id', $customer->id)->firstOrFail();

    expect($order->status)->toBe(OrderStatus::Unpaid)
        ->and($order->storefront->value)->toBe('onyx')
        ->and($order->mode->value)->toBe('menu')
        ->and($order->deliveries()->count())->toBe(1)
        // Dish snapshot: the delivery item keeps the dish as ordered.
        ->and($order->deliveries->first()->items->first()->dish_name)->toBe($dish->name)
        ->and($order->payments->first()->status)->toBe(PaymentStatus::Pending)
        ->and($order->statusLogs()->count())->toBe(1)
        ->and($order->statusLogs->first()->user_id)->toBe($admin->id);
});

test("an admin's walk-in payment starts the order ongoing with a confirmed payment", function () {
    $customer = User::factory()->create();
    $dish = Dish::factory()->create(['price' => 300]);
    $start = now('Asia/Manila')->addDay()->toDateString();

    $this->actingAs($admin = User::factory()->admin()->create())
        ->post('/admin/orders', [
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
            'payment_method' => 'cod',
            'already_paid' => true,
        ])
        ->assertRedirect(route('admin.orders.index'));

    $order = Order::query()->where('user_id', $customer->id)->firstOrFail();

    expect($order->status)->toBe(OrderStatus::Ongoing)
        ->and($order->payments->first()->status)->toBe(PaymentStatus::Confirmed)
        ->and($order->payments->first()->confirmed_by)->toBe($admin->id)
        ->and($order->payments->first()->confirmed_at)->not->toBeNull();
});

test('a blocked customer cannot receive admin orders', function () {
    $customer = User::factory()->create(['blocked_at' => now()]);
    $dish = Dish::factory()->create();
    $start = now('Asia/Manila')->addDay()->toDateString();

    $this->actingAs(User::factory()->admin()->create())
        ->post('/admin/orders', [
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
            'payment_method' => 'cod',
        ])
        ->assertSessionHasErrors('customer_id');

    expect(Order::query()->count())->toBe(0);
});

test('an admin order for a non-customer user is rejected', function () {
    $otherAdmin = User::factory()->admin()->create();
    $dish = Dish::factory()->create();
    $start = now('Asia/Manila')->addDay()->toDateString();

    $this->actingAs(User::factory()->admin()->create())
        ->post('/admin/orders', [
            'customer_id' => $otherAdmin->id,
            'storefront' => 'onyx',
            'type' => 'single',
            'meals' => 'lunch',
            'days' => 1,
            'start_date' => $start,
            'contact_name' => 'Admin Order',
            'phone' => '+63 917 999 0000',
            'address' => '12 Katipunan Ave, QC',
            'selections' => [$start => ['lunch' => $dish->id]],
            'payment_method' => 'cod',
        ])
        ->assertSessionHasErrors('customer_id');

    expect(Order::query()->count())->toBe(0);
});

test('the admin order flow fills every delivery slot of a subscription', function () {
    $customer = User::factory()->create();
    $dish = Dish::factory()->create();
    $start = now('Asia/Manila')->addDay()->toDateString();

    $this->actingAs(User::factory()->admin()->create())
        ->post('/admin/orders', [
            'customer_id' => $customer->id,
            'storefront' => 'onyx',
            'type' => 'subscription',
            'meals' => 'both',
            'days' => 5,
            'start_date' => $start,
            'contact_name' => $customer->name,
            'phone' => '+63 917 999 0000',
            'address' => '12 Katipunan Ave, QC',
            'selections' => [
                $start => ['lunch' => $dish->id, 'dinner' => $dish->id],
            ],
            'payment_method' => 'cod',
        ])
        ->assertSessionHasErrors('selections');

    expect(Order::query()->count())->toBe(0);
});

test('customers are forbidden from the admin order creation endpoints', function () {
    $this->actingAs(User::factory()->create());

    $this->get('/admin/orders/create')->assertForbidden();
    $this->postJson('/admin/orders/preview', [])->assertForbidden();
});
