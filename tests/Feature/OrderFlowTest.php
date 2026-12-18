<?php

use App\Enums\MealSelection;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Enums\Storefront;
use App\Models\BusinessClosure;
use App\Models\CalorieTier;
use App\Models\DeliveryArea;
use App\Models\Dish;
use App\Models\Order;
use App\Models\OrderStatusLog;
use App\Models\Payment;
use App\Models\PromoCode;
use App\Models\Setting;
use App\Models\User;
use App\Services\Ordering\DeliverySchedule;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

afterEach(function () {
    Carbon::setTestNow();
});

beforeEach(function () {
    // Route throttling (throttle:30,1 / throttle:10,1) counts against the
    // array cache, which survives between tests in one process.
    Cache::store()->clear();
});

/**
 * A complete, valid order payload for the given storefront. Selections are
 * per day ("Y-m-d" => ["lunch"/"dinner" => dish id]) and built from the
 * same DeliverySchedule the controller uses, so every scheduled slot is
 * covered.
 *
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function orderPayload(string $storefront, array $overrides = []): array
{
    $type = $overrides['type'] ?? 'single';
    $meals = $overrides['meals'] ?? 'lunch';
    $days = $overrides['days'] ?? 1;
    $startDate = $overrides['start_date'] ?? DeliverySchedule::suggestStartDate()->toDateString();
    $dishIds = $overrides['dish_ids'] ?? [Dish::factory()->create(['price' => 250.0])->id];

    $plans = (new DeliverySchedule)->generate(
        CarbonImmutable::parse($startDate, 'Asia/Manila'),
        $type === 'single' ? 1 : (int) $days,
        MealSelection::from($meals),
        $storefront,
    );

    $selections = [];

    foreach ($plans as $index => $plan) {
        $selections[$plan->date->toDateString()][$plan->slot->value] = $dishIds[$index % count($dishIds)];
    }

    return [
        'type' => $type,
        'mode' => 'menu',
        'meals' => $meals,
        'days' => $days,
        'start_date' => $startDate,
        'contact_name' => 'Juan Dela Cruz',
        'phone' => '+63 917 555 0101',
        'address' => '123 Rizal St, Imus, Cavite',
        'delivery_area_id' => null,
        'promo_code' => null,
        'payment_method' => 'cod',
        ...$overrides,
        'selections' => $overrides['selections'] ?? $selections,
    ];
}

test('guests are redirected to login from the order page', function () {
    $this->get('/onyx/order')->assertRedirect(route('login'));
});

test('unverified users are blocked from ordering routes', function () {
    $user = User::factory()->unverified()->create();

    $this->actingAs($user)
        ->get('/onyx/order')
        ->assertRedirect(route('verification.notice'));

    $this->actingAs($user)
        ->post('/onyx/order', orderPayload('onyx'))
        ->assertRedirect(route('verification.notice'));

    expect(Order::query()->count())->toBe(0);
});

test('the order page renders the wizard props for a storefront', function () {
    Dish::factory()->count(3)->create();
    CalorieTier::factory()->create(['meals' => 'lunch', 'label' => '500 kcal', 'calories' => 500]);
    CalorieTier::factory()->create(['meals' => 'both', 'label' => '1000 kcal', 'calories' => 1000]);
    DeliveryArea::factory()->create(['name' => 'Imus', 'fee' => 50.0]);

    $this->actingAs(User::factory()->create())
        ->get('/onyx/order')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('site/order')
            ->has('dishes', 3)
            ->has('tiers.lunch', 1)
            ->has('tiers.both', 1)
            ->has('areas', 1)
            ->where('areas.0.fee_label', '₱50.00')
            ->has('deliveryWindows')
            ->has('subscriptionDayOptions')
            ->where('cutoffTime', '17:00')
            ->where('mode', 'menu')
            ->has('suggestStart'),
        );
});

test('storing a single menu order creates snapshots, payment and a status log', function () {
    $user = User::factory()->create();
    $dish = Dish::factory()->create([
        'name' => 'Adobo Bowl',
        'price' => 250.0,
        'calories' => 520,
        'protein' => 38.5,
    ]);
    $area = DeliveryArea::factory()->create(['fee' => 60.0]);

    Carbon::setTestNow(CarbonImmutable::parse('2026-06-15 10:00', 'Asia/Manila'));

    $payload = orderPayload('onyx', [
        'dish_ids' => [$dish->id],
        'delivery_area_id' => $area->id,
    ]);

    $this->actingAs($user)->post('/onyx/order', $payload)->assertRedirect();

    $order = Order::query()->latest('id')->first();

    expect($order)->not->toBeNull()
        ->and($order->user_id)->toBe($user->id)
        ->and($order->storefront)->toBe(Storefront::Onyx)
        ->and($order->type->value)->toBe('single')
        ->and($order->mode->value)->toBe('menu')
        ->and($order->status->value)->toBe('unpaid')
        ->and($order->meals->value)->toBe('lunch')
        ->and($order->days)->toBe(1)
        ->and($order->order_number)->toMatch('/^MP-\d{8}-\d{4}$/')
        ->and((float) $order->subtotal)->toBe(250.0)
        ->and((float) $order->delivery_fee)->toBe(60.0)
        ->and((float) $order->discount)->toBe(0.0)
        ->and((float) $order->total)->toBe(310.0)
        ->and($order->deliveries()->count())->toBe(1);

    $delivery = $order->deliveries()->first();
    $item = $delivery->items()->first();

    // Snapshot fields mirror the dish as it was when ordered.
    expect($item->dish_id)->toBe($dish->id)
        ->and($item->dish_name)->toBe('Adobo Bowl')
        ->and((float) $item->unit_price)->toBe(250.0)
        ->and($item->quantity)->toBe(1)
        ->and($item->calories)->toBe(520)
        ->and((float) $item->protein)->toBe(38.5)
        ->and((float) $item->line_total)->toBe(250.0);

    $payment = Payment::query()->where('order_id', $order->id)->first();

    expect($payment)->not->toBeNull()
        ->and($payment->method)->toBe(PaymentMethod::Cod)
        ->and($payment->status)->toBe(PaymentStatus::Pending)
        ->and((float) $payment->amount)->toBe(310.0)
        ->and($payment->proof_path)->toBeNull();

    $log = OrderStatusLog::query()->where('order_id', $order->id)->first();

    expect($log)->not->toBeNull()
        ->and($log->to_status)->toBe('unpaid')
        ->and($log->note)->toBe('Order placed');
});

test('a subscription creates one delivery per day per meal and skips closures', function () {
    Carbon::setTestNow(CarbonImmutable::parse('2026-06-15 10:00', 'Asia/Manila'));

    $user = User::factory()->create();
    $dish = Dish::factory()->create(['price' => 200.0]);

    $startDate = DeliverySchedule::suggestStartDate()->toDateString();

    // Close the start date itself: the kitchen cannot cook that day.
    BusinessClosure::factory()->create(['date' => $startDate, 'storefront' => null]);

    $payload = orderPayload('onyx', [
        'type' => 'subscription',
        'meals' => 'both',
        'days' => 7,
        'dish_ids' => [$dish->id],
    ]);

    $this->actingAs($user)->post('/onyx/order', $payload)->assertRedirect();

    $order = Order::query()->latest('id')->first();

    expect($order)->not->toBeNull()
        ->and($order->days)->toBe(7)
        ->and($order->deliveries()->count())->toBe(14);

    $dates = $order->deliveries()
        ->get()
        ->map(fn ($delivery) => $delivery->delivery_date->toDateString())
        ->unique()
        ->values();

    expect($dates)->toHaveCount(7)
        ->and($dates->contains($startDate))->toBeFalse()
        ->and((string) $order->end_date->toDateString())->toBe($dates->last());
});

test('start dates before the cut-off are rejected and the suggested date passes', function () {
    // 6 PM Manila: past the default 5 PM cut-off, so the earliest start is
    // the day after tomorrow.
    Carbon::setTestNow(CarbonImmutable::parse('2026-01-15 18:00', 'Asia/Manila'));

    $user = User::factory()->create();
    $dish = Dish::factory()->create();
    $start = DeliverySchedule::suggestStartDate();

    $tooEarly = orderPayload('onyx', [
        'dish_ids' => [$dish->id],
        'start_date' => $start->subDay()->toDateString(),
    ]);

    $this->actingAs($user)->post('/onyx/order', $tooEarly)->assertInvalid('start_date');

    $onTime = orderPayload('onyx', [
        'dish_ids' => [$dish->id],
        'start_date' => $start->toDateString(),
    ]);

    $this->actingAs($user)->post('/onyx/order', $onTime)->assertRedirect();

    expect(Order::query()->whereDate('start_date', $start->toDateString())->exists())->toBeTrue();
});

test('a valid promo applies its discount and increments usage', function () {
    Carbon::setTestNow(CarbonImmutable::parse('2026-06-15 10:00', 'Asia/Manila'));

    $user = User::factory()->create();
    $dish = Dish::factory()->create(['price' => 250.0]);
    $area = DeliveryArea::factory()->create(['fee' => 60.0]);
    $promo = PromoCode::factory()->create([
        'discount_type' => 'percent',
        'discount_value' => 10,
        'min_order_total' => 0,
    ]);

    $payload = orderPayload('onyx', [
        'dish_ids' => [$dish->id],
        'delivery_area_id' => $area->id,
        'promo_code' => $promo->code,
    ]);

    $this->actingAs($user)->post('/onyx/order', $payload)->assertRedirect();

    $order = Order::query()->latest('id')->first();

    // 10% of 250 subtotal + 60 fee: 250 - 25 + 60 = 285.
    expect($order->promo_code_id)->toBe($promo->id)
        ->and((float) $order->discount)->toBe(25.0)
        ->and((float) $order->total)->toBe(285.0)
        ->and($promo->refresh()->used_count)->toBe(1);
});

test('an expired promo is rejected', function () {
    Carbon::setTestNow(CarbonImmutable::parse('2026-06-15 10:00', 'Asia/Manila'));

    $user = User::factory()->create();
    $dish = Dish::factory()->create();
    $expired = PromoCode::factory()->expired()->create();

    $payload = orderPayload('onyx', [
        'dish_ids' => [$dish->id],
        'promo_code' => $expired->code,
    ]);

    $this->actingAs($user)->post('/onyx/order', $payload)->assertInvalid('promo_code');

    expect(Order::query()->count())->toBe(0);
});

test('gcash orders require proof of payment stored on the private disk', function () {
    Storage::fake('local');
    Storage::fake('public');

    Carbon::setTestNow(CarbonImmutable::parse('2026-06-15 10:00', 'Asia/Manila'));

    $user = User::factory()->create();
    $dish = Dish::factory()->create();

    $withoutProof = orderPayload('onyx', [
        'dish_ids' => [$dish->id],
        'payment_method' => 'gcash',
    ]);

    $this->actingAs($user)->post('/onyx/order', $withoutProof)->assertInvalid('proof');

    $withProof = orderPayload('onyx', [
        'dish_ids' => [$dish->id],
        'payment_method' => 'gcash',
        'proof' => UploadedFile::fake()->image('proof.png'),
    ]);

    $this->actingAs($user)->post('/onyx/order', $withProof)->assertRedirect();

    $payment = Payment::query()->latest('id')->first();

    expect($payment->method)->toBe(PaymentMethod::Gcash)
        ->and($payment->proof_path)->toStartWith('payment-proofs/')
        ->and(Storage::disk('local')->exists((string) $payment->proof_path))->toBeTrue()
        ->and(Storage::disk('public')->allFiles())->toBe([]);
});

test('the reserved online payment method is rejected', function () {
    Carbon::setTestNow(CarbonImmutable::parse('2026-06-15 10:00', 'Asia/Manila'));

    $user = User::factory()->create();
    $dish = Dish::factory()->create();

    $payload = orderPayload('onyx', [
        'dish_ids' => [$dish->id],
        'payment_method' => 'online',
    ]);

    $this->actingAs($user)->post('/onyx/order', $payload)->assertInvalid('payment_method');
});

test('leaf forces calorie mode while sunny accepts either mode', function () {
    Carbon::setTestNow(CarbonImmutable::parse('2026-06-15 10:00', 'Asia/Manila'));

    $user = User::factory()->create();
    $dish = Dish::factory()->create();

    $menu = orderPayload('leaf', ['dish_ids' => [$dish->id]]);

    $this->actingAs($user)->post('/leaf/order', $menu)->assertInvalid('mode');

    $sunny = orderPayload('sunny', ['dish_ids' => [$dish->id]]);

    $this->actingAs($user)->post('/sunny/order', $sunny)->assertRedirect();

    expect(Order::query()->where('storefront', 'sunny')->count())->toBe(1);

    $calorie = orderPayload('leaf', [
        'dish_ids' => [$dish->id],
        'mode' => 'calorie',
        'calorie_tier_id' => CalorieTier::factory()->create(['meals' => 'lunch', 'calories' => 500])->id,
    ]);

    $this->actingAs($user)->post('/leaf/order', $calorie)->assertRedirect();

    $leafOrder = Order::query()->where('storefront', 'leaf')->first();

    expect($leafOrder->mode->value)->toBe('calorie')
        ->and($leafOrder->calorie_tier_id)->not->toBeNull();
});

test('preview returns the calculator breakdown and schedule', function () {
    Carbon::setTestNow(CarbonImmutable::parse('2026-06-15 10:00', 'Asia/Manila'));

    $user = User::factory()->create();
    $dish = Dish::factory()->create(['price' => 250.0]);
    $area = DeliveryArea::factory()->create(['fee' => 60.0]);

    $start = DeliverySchedule::suggestStartDate()->toDateString();

    $this->actingAs($user)
        ->postJson('/onyx/order/preview', [
            'type' => 'single',
            'mode' => 'menu',
            'meals' => 'lunch',
            'days' => 1,
            'start_date' => $start,
            'delivery_area_id' => $area->id,
            'selections' => [$start => ['lunch' => $dish->id]],
        ])
        ->assertOk()
        ->assertJsonPath('breakdown.subtotal', 250)
        ->assertJsonPath('breakdown.deliveryFee', 60)
        ->assertJsonPath('breakdown.discount', 0)
        ->assertJsonPath('breakdown.total', 310)
        ->assertJsonPath('deliveryDates.0', $start)
        ->assertJsonPath('firstMealSlotCount', 1)
        ->assertJsonPath('missingSlots', 0)
        ->assertJsonPath('warnings', [])
        ->assertJsonPath('promoError', null);
});

test('preview reports an invalid promo as a field error without a discount', function () {
    Carbon::setTestNow(CarbonImmutable::parse('2026-06-15 10:00', 'Asia/Manila'));

    $user = User::factory()->create();
    $dish = Dish::factory()->create(['price' => 250.0]);

    $start = DeliverySchedule::suggestStartDate()->toDateString();

    $this->actingAs($user)
        ->postJson('/onyx/order/preview', [
            'type' => 'single',
            'mode' => 'menu',
            'meals' => 'lunch',
            'days' => 1,
            'start_date' => $start,
            'promo_code' => 'DOES-NOT-EXIST',
            'selections' => [$start => ['lunch' => $dish->id]],
        ])
        ->assertOk()
        ->assertJsonPath('breakdown.discount', 0)
        ->assertJsonPath('promoError', 'Promo code not found.')
        ->assertJsonPath('warnings', []);
});

test('menu-mode selections for a dish not served in that slot are rejected', function () {
    Carbon::setTestNow(CarbonImmutable::parse('2026-06-15 10:00', 'Asia/Manila'));

    $user = User::factory()->create();
    $dish = Dish::factory()->forMeals(['dinner'])->create();

    $payload = orderPayload('onyx', ['dish_ids' => [$dish->id]]);

    // lunch order, but the dish is dinner-only.
    $this->actingAs($user)->post('/onyx/order', $payload)->assertInvalid('selections');
});

test('inactive dishes cannot be ordered', function () {
    Carbon::setTestNow(CarbonImmutable::parse('2026-06-15 10:00', 'Asia/Manila'));

    $user = User::factory()->create();
    $dish = Dish::factory()->inactive()->create();

    $payload = orderPayload('onyx', ['dish_ids' => [$dish->id]]);

    // The exists rule fails per selection key: "selections.<date>.<slot>".
    $key = 'selections.'.DeliverySchedule::suggestStartDate()->toDateString().'.lunch';

    $this->actingAs($user)->post('/onyx/order', $payload)->assertInvalid($key);
});

test('storing an order syncs the delivery details back to the profile', function () {
    Carbon::setTestNow(CarbonImmutable::parse('2026-06-15 10:00', 'Asia/Manila'));

    $user = User::factory()->create([
        'name' => 'Old Name',
        'phone' => '+63 917 555 0000',
        'address' => 'Old address',
    ]);
    $dish = Dish::factory()->create();

    $payload = orderPayload('onyx', [
        'dish_ids' => [$dish->id],
        'contact_name' => 'Juan Dela Cruz',
        'phone' => '+63 917 555 0199',
        'address' => '456 Mabini St, Dasmariñas, Cavite',
    ]);

    $this->actingAs($user)->post('/onyx/order', $payload)->assertRedirect();

    $user->refresh();

    expect($user->name)->toBe('Juan Dela Cruz')
        ->and($user->phone)->toBe('+63 917 555 0199')
        ->and($user->address)->toBe('456 Mabini St, Dasmariñas, Cavite');
});

test('the order page prefills the full delivery details from the profile', function () {
    Carbon::setTestNow(CarbonImmutable::parse('2026-06-15 10:00', 'Asia/Manila'));

    $area = DeliveryArea::factory()->create(['name' => 'Imus', 'fee' => 50.0]);

    $user = User::factory()->create([
        'phone' => '+63 917 555 0101',
        'address' => '12 Rizal St, Imus, Cavite',
        'landmark' => 'Blue gate across the chapel',
        'allergies' => 'Peanuts',
        'delivery_area_id' => $area->id,
        'delivery_window' => '9AM - 12NN',
    ]);

    $this->actingAs($user)
        ->get('/onyx/order')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('site/order')
            ->where('user.name', $user->name)
            ->where('user.phone', '+63 917 555 0101')
            ->where('user.address', '12 Rizal St, Imus, Cavite')
            ->where('user.landmark', 'Blue gate across the chapel')
            ->where('user.allergies', 'Peanuts')
            ->where('user.delivery_area_id', $area->id)
            ->where('user.delivery_window', '9AM - 12NN'),
        );
});

test('storing an order syncs landmark, delivery area, window and allergies back to the profile', function () {
    Carbon::setTestNow(CarbonImmutable::parse('2026-06-15 10:00', 'Asia/Manila'));

    Setting::create([
        'storefront' => null,
        'key' => 'delivery_window_options',
        'value' => ['1PM - 4PM', '4PM - 6PM'],
    ]);

    $area = DeliveryArea::factory()->create(['name' => 'Imus', 'fee' => 50.0]);

    $user = User::factory()->create([
        'allergies' => 'Peanuts',
    ]);
    $dish = Dish::factory()->create();

    $payload = orderPayload('onyx', [
        'dish_ids' => [$dish->id],
        'landmark' => 'Beside the blue chapel',
        'allergies' => 'Peanuts, shellfish',
        'delivery_area_id' => $area->id,
        'delivery_window' => '1PM - 4PM',
    ]);

    $this->actingAs($user)->post('/onyx/order', $payload)->assertRedirect();

    $user->refresh();

    expect($user->landmark)->toBe('Beside the blue chapel')
        ->and($user->allergies)->toBe('Peanuts, shellfish')
        ->and($user->delivery_area_id)->toBe($area->id)
        ->and($user->delivery_window)->toBe('1PM - 4PM');
});

test('an outside-area order never clears the profile delivery area', function () {
    Carbon::setTestNow(CarbonImmutable::parse('2026-06-15 10:00', 'Asia/Manila'));

    $area = DeliveryArea::factory()->create(['name' => 'Imus', 'fee' => 50.0]);

    $user = User::factory()->create([
        'delivery_area_id' => $area->id,
    ]);
    $dish = Dish::factory()->create();

    // delivery_area_id omitted entirely: the customer ordered outside the
    // listed areas, which must not wipe the saved profile area.
    $payload = orderPayload('onyx', ['dish_ids' => [$dish->id]]);
    unset($payload['delivery_area_id']);

    $this->actingAs($user)->post('/onyx/order', $payload)->assertRedirect();

    $user->refresh();

    expect($user->delivery_area_id)->toBe($area->id);
});
