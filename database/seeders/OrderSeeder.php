<?php

namespace Database\Seeders;

use App\Enums\DeliveryStatus;
use App\Enums\DiscountType;
use App\Enums\MealSelection;
use App\Enums\MealSlot;
use App\Enums\OrderMode;
use App\Enums\OrderStatus;
use App\Enums\OrderType;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Enums\Storefront;
use App\Enums\UserRole;
use App\Models\BusinessClosure;
use App\Models\CalorieTier;
use App\Models\Delivery;
use App\Models\DeliveryArea;
use App\Models\DeliveryItem;
use App\Models\Dish;
use App\Models\Order;
use App\Models\OrderStatusLog;
use App\Models\Payment;
use App\Models\PromoCode;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Seeds believable demo activity: ~250 orders over the past 12 months across
 * all three storefronts, mixing single orders and subscriptions and every
 * status, plus several deliveries due today (lunch and dinner), ongoing
 * subscriptions, subscriptions ending soon, and unpaid orders.
 *
 * All totals are computed from the seeded delivery items, so dashboard
 * numbers, revenue and order summaries always agree with each other.
 */
class OrderSeeder extends Seeder
{
    private int $orderSequence = 1;

    /** @var Collection<int, Dish> */
    private Collection $dishes;

    /** @var Collection<int, Dish> */
    private Collection $featuredDishes;

    /** @var Collection<int, DeliveryArea> */
    private Collection $areas;

    /** @var Collection<int, CalorieTier> */
    private Collection $tiers;

    /** @var array<int, int> */
    private array $popularity = [];

    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $this->dishes = Dish::where('active', true)->whereNull('archived_at')->get();
        $this->featuredDishes = $this->dishes->where('featured', true)->values();
        $this->areas = DeliveryArea::where('active', true)->get();
        $this->tiers = CalorieTier::where('active', true)->get();

        $customers = User::where('role', UserRole::Customer->value)->get();
        $verifiedCustomers = $customers->filter(fn (User $user) => $user->email_verified_at !== null)->values();

        DB::transaction(function () use ($customers, $verifiedCustomers): void {
            $this->seedFixedScenarios($customers);
            $this->seedHistoricalOrders($verifiedCustomers);
        });

        $this->persistPopularity();
    }

    /**
     * Hand-crafted scenarios that make today's dashboard and My Orders
     * interesting for the client demo.
     */
    /**
     * @param  Collection<int, User>  $customers
     */
    private function seedFixedScenarios(Collection $customers): void
    {
        $maria = User::where('email', 'maria@example.com')->firstOrFail();

        // Maria's active 7-day subscription, started 4 days ago:
        // deliveries today (lunch + dinner) and 3 delivery days left → "ending soon".
        $this->createOrder(
            user: $maria,
            storefront: Storefront::Leaf,
            type: OrderType::Subscription,
            mode: OrderMode::Calorie,
            status: OrderStatus::Ongoing,
            startDate: now('Asia/Manila')->subDays(4),
            meals: MealSelection::Both,
            days: 7,
            placedAt: now('Asia/Manila')->subDays(6),
        );

        // A handful of one-off orders delivering today, lunch and dinner.
        $todayScenarios = [
            [Storefront::Onyx, MealSelection::Lunch, OrderStatus::Ongoing],
            [Storefront::Onyx, MealSelection::Lunch, OrderStatus::Ongoing],
            [Storefront::Sunny, MealSelection::Dinner, OrderStatus::Ongoing],
            [Storefront::Sunny, MealSelection::Lunch, OrderStatus::Ongoing],
            [Storefront::Leaf, MealSelection::Dinner, OrderStatus::Ongoing],
        ];

        foreach ($todayScenarios as $index => [$storefront, $meals, $status]) {
            $this->createOrder(
                user: $customers->get($index + 3, $customers->first()),
                storefront: $storefront,
                type: OrderType::Single,
                mode: $storefront === Storefront::Leaf ? OrderMode::Calorie : null,
                status: $status,
                startDate: now('Asia/Manila'),
                meals: $meals,
                days: 1,
                // Placed before yesterday's cut-off, so today's delivery is consistent.
                placedAt: now('Asia/Manila')->subDays(2)->setTime(13, 30),
            );
        }

        // A few unpaid orders from the last two days, awaiting payment confirmation.
        for ($i = 0; $i < 4; $i++) {
            $this->createOrder(
                user: $customers->random(),
                storefront: fake()->randomElement(Storefront::cases()),
                type: OrderType::Single,
                mode: null,
                status: OrderStatus::Unpaid,
                startDate: now('Asia/Manila')->addDays(fake()->numberBetween(1, 3)),
                meals: fake()->randomElement([MealSelection::Lunch, MealSelection::Dinner]),
                days: 1,
                placedAt: now('Asia/Manila')->subDay(),
            );
        }

        // One cancelled recent order for the dashboard's cancelled slice.
        $this->createOrder(
            user: $customers->random(),
            storefront: Storefront::Sunny,
            type: OrderType::Single,
            mode: null,
            status: OrderStatus::Cancelled,
            startDate: now('Asia/Manila')->subDays(2),
            meals: MealSelection::Dinner,
            days: 1,
            placedAt: now('Asia/Manila')->subDays(3),
        );
    }

    /**
     * ~240 orders spread across the past 12 months on all storefronts.
     */
    /**
     * @param  Collection<int, User>  $customers
     */
    private function seedHistoricalOrders(Collection $customers): void
    {
        for ($i = 0; $i < 240; $i++) {
            $type = fake()->randomElement([OrderType::Single, OrderType::Single, OrderType::Subscription]);
            $days = $type === OrderType::Subscription
                ? fake()->randomElement([5, 7, 14, 30])
                : 1;

            // Weight recent months a little more heavily so charts taper naturally.
            $start = CarbonImmutable::instance(fake()->dateTimeBetween('-12 months', '-10 days'));

            $status = $this->chooseStatus($start, $days);
            $storefront = fake()->randomElement(Storefront::cases());

            $this->createOrder(
                user: $customers->random(),
                storefront: $storefront,
                type: $type,
                mode: match ($storefront) {
                    Storefront::Leaf => OrderMode::Calorie,
                    Storefront::Sunny => fake()->boolean(35) ? OrderMode::Calorie : null,
                    default => null,
                },
                status: $status,
                startDate: $start,
                meals: fake()->randomElement([MealSelection::Lunch, MealSelection::Lunch, MealSelection::Dinner, MealSelection::Both]),
                days: $days,
                // Placed 1-3 days before the plan starts (business hours), so
                // confirmed payments keep their 12-month spread across the
                // revenue chart instead of piling into the seed moment.
                placedAt: $start->subDays(fake()->numberBetween(1, 3))->setTime(
                    fake()->numberBetween(8, 19),
                    fake()->randomElement([0, 15, 30, 45]),
                ),
            );
        }
    }

    /**
     * Pick a believable status for an order. Completed is only possible once
     * the plan has fully ended, so running plans keep "ongoing".
     */
    private function chooseStatus(CarbonImmutable $start, int $days): OrderStatus
    {
        $end = $start->addWeekdays($days)->endOfDay();

        if ($end->isFuture()) {
            // Still running: paid and in progress, awaiting payment, or cancelled.
            return fake()->randomElement([
                OrderStatus::Ongoing, OrderStatus::Ongoing, OrderStatus::Ongoing,
                OrderStatus::Unpaid, OrderStatus::Cancelled,
            ]);
        }

        return fake()->randomElement([
            OrderStatus::Completed, OrderStatus::Completed, OrderStatus::Completed,
            OrderStatus::Completed, OrderStatus::Completed, OrderStatus::Completed,
            OrderStatus::Cancelled,
        ]);
    }

    /**
     * Create one order with deliveries, snapshot items, payment and status log.
     */
    private function createOrder(
        User $user,
        Storefront $storefront,
        OrderType $type,
        ?OrderMode $mode,
        OrderStatus $status,
        CarbonImmutable $startDate,
        MealSelection $meals,
        int $days,
        ?CarbonImmutable $placedAt = null,
    ): Order {
        $area = $this->areas->random();
        $tier = $mode === OrderMode::Calorie
            ? $this->tiers->where('meals', $meals->value)->random()
            : null;

        $deliveryDates = $this->deliveryDates($startDate, $days);
        $endDate = $deliveryDates[count($deliveryDates) - 1];

        $payload = [
            'order_number' => $this->nextOrderNumber($startDate),
            'user_id' => $user->id,
            'storefront' => $storefront,
            'type' => $type,
            'mode' => $mode,
            'status' => $status,
            'meals' => $meals,
            'days' => $days,
            'start_date' => $startDate->toDateString(),
            'end_date' => $endDate->toDateString(),
            'calorie_tier_id' => $tier?->id,
            'promo_code_id' => null, // applied below when a promo is used
            'delivery_area_id' => $area->id,
            'contact_name' => $user->name,
            'phone' => $user->phone ?? '+63 917 555 0000',
            'address' => fake()->streetAddress().', '.$area->name,
            'landmark' => fake()->randomElement(['Beside the chapel', 'Across the barangay hall', 'Blue gate, 2nd house', 'Near the wet market', null]),
            'delivery_window' => fake()->randomElement(['9:00 AM - 11:00 AM', '11:00 AM - 1:00 PM', '4:00 PM - 6:00 PM', '6:00 PM - 8:00 PM']),
            'notes' => fake()->boolean(25) ? 'Please ring the doorbell twice.' : null,
            'allergies' => fake()->boolean(12) ? fake()->randomElement(['Peanut allergy', 'Shellfish allergy', 'No egg, please']) : null,
            'subtotal' => 0,
            'delivery_fee' => $area->fee,
            'discount' => 0,
            'total' => 0,
        ];

        // Only backdate rows that were given an explicit placement moment;
        // everything else gets Eloquent's automatic timestamp. Writing a
        // NULL created_at broke every "placed at" label downstream.
        if ($placedAt !== null) {
            $payload['created_at'] = $placedAt->toDateTimeString();
        }

        $order = Order::create($payload);

        OrderStatusLog::create([
            'order_id' => $order->id,
            'from_status' => null,
            'to_status' => OrderStatus::Unpaid->value,
            'user_id' => null,
            'note' => 'Order placed',
        ]);

        $subtotal = 0;

        foreach ($deliveryDates as $date) {
            foreach (MealSlot::slotsFor($meals) as $slot) {
                $delivery = Delivery::create([
                    'order_id' => $order->id,
                    'delivery_date' => $date->toDateString(),
                    'meal' => $slot,
                    'status' => $this->deliveryStatusFor($status, $date),
                    'delivered_at' => null,
                ]);

                $dish = $this->pickDish($slot, $tier, $meals);

                $item = DeliveryItem::create([
                    'delivery_id' => $delivery->id,
                    'dish_id' => $dish->id,
                    'dish_name' => $dish->name,
                    'unit_price' => $dish->price,
                    'quantity' => 1,
                    'calories' => $dish->calories,
                    'protein' => $dish->protein,
                    'carbs' => $dish->carbs,
                    'fat' => $dish->fat,
                    'line_total' => $dish->price,
                ]);

                $subtotal += (float) $item->line_total;

                if ($this->isPaid($status)) {
                    $this->popularity[$dish->id] = ($this->popularity[$dish->id] ?? 0) + $item->quantity;
                }
            }
        }

        // Occasionally redeem a promo code on paid orders.
        $promo = null;

        if ($this->isPaid($status) && fake()->boolean(10)) {
            $promo = PromoCode::where('active', true)
                ->where(fn ($q) => $q->whereNull('storefronts')->orWhereJsonContains('storefronts', $storefront->value))
                ->inRandomOrder()
                ->first();
        }

        $discount = $promo
            ? DiscountType::from($promo->discount_type)->amountFor($subtotal, (float) $promo->discount_value)
            : 0.0;

        $order->update([
            'promo_code_id' => $promo?->id,
            'subtotal' => round($subtotal, 2),
            'discount' => $discount,
            'total' => round($subtotal + (float) $order->delivery_fee - $discount, 2),
        ]);

        if ($promo !== null) {
            $promo->increment('used_count');
        }

        $this->createPayment($order, $status);

        return $order;
    }

    /**
     * Payment matching the order status: confirmed for paid orders, pending
     * for COD-style unpaid ones, none for cancelled.
     */
    private function createPayment(Order $order, OrderStatus $status): void
    {
        if ($status === OrderStatus::Cancelled) {
            return;
        }

        $method = fake()->randomElement([PaymentMethod::Cod, PaymentMethod::Gcash, PaymentMethod::BankTransfer]);
        $paid = $status !== OrderStatus::Unpaid;

        Payment::create([
            'order_id' => $order->id,
            'method' => $method,
            'status' => $paid ? PaymentStatus::Confirmed : PaymentStatus::Pending,
            'amount' => $order->total,
            'reference' => $method === PaymentMethod::Cod
                ? null
                : ($paid ? strtoupper(fake()->bothify('GC-########')) : null),
            'proof_path' => null,
            'confirmed_at' => $paid ? $order->created_at : null,
            'confirmed_by' => $paid ? User::where('role', UserRole::Admin->value)->first()?->id : null,
        ]);

        if ($paid) {
            OrderStatusLog::create([
                'order_id' => $order->id,
                'from_status' => OrderStatus::Unpaid->value,
                'to_status' => OrderStatus::Ongoing->value,
                'user_id' => User::where('role', UserRole::Admin->value)->first()?->id,
                'note' => 'Payment confirmed',
            ]);
        }
    }

    /**
     * Delivery dates starting at $startDate, skipping kitchen closures.
     *
     * @return list<CarbonImmutable>
     */
    private function deliveryDates(CarbonImmutable $startDate, int $days): array
    {
        $closures = BusinessClosure::pluck('date')->map(fn ($date) => CarbonImmutable::parse($date)->toDateString())->all();

        $dates = [];
        $cursor = $startDate->copy();

        while (count($dates) < $days) {
            if (! in_array($cursor->toDateString(), $closures, true)) {
                $dates[] = $cursor;
            }

            $cursor = $cursor->addDay();
        }

        return $dates;
    }

    /**
     * Delivery status derived from order status and date.
     */
    private function deliveryStatusFor(OrderStatus $status, CarbonImmutable $date): DeliveryStatus
    {
        $today = now('Asia/Manila')->startOfDay();

        if ($status === OrderStatus::Unpaid) {
            return DeliveryStatus::Pending;
        }

        if ($status === OrderStatus::Cancelled) {
            return DeliveryStatus::Cancelled;
        }

        if ($date->lessThan($today)) {
            return DeliveryStatus::Delivered;
        }

        if ($date->isSameDay($today)) {
            // Today's deliveries sit right in the middle of the workflow.
            return fake()->randomElement([DeliveryStatus::Preparing, DeliveryStatus::OutForDelivery]);
        }

        return DeliveryStatus::Pending;
    }

    /**
     * Pick a dish for a meal slot; calorie targets steer the choice for
     * plan-mode orders (the tier target is split across the day's slots),
     * and best sellers appear more often.
     */
    private function pickDish(MealSlot $slot, ?CalorieTier $tier, MealSelection $meals): Dish
    {
        if ($tier !== null) {
            $slots = count(MealSlot::slotsFor($meals));
            $perSlot = $tier->calories / max($slots, 1);

            $candidates = $this->dishes
                ->filter(fn (Dish $dish) => abs($dish->calories - $perSlot) <= $perSlot * 0.25);

            if ($candidates->isNotEmpty()) {
                return $candidates->random();
            }
        }

        // Best sellers are about three times more likely to be picked.
        if ($this->featuredDishes->isNotEmpty() && fake()->boolean(30)) {
            return $this->featuredDishes->random();
        }

        return $this->dishes->random();
    }

    private function isPaid(OrderStatus $status): bool
    {
        return in_array($status, [OrderStatus::Ongoing, OrderStatus::Completed], true);
    }

    private function nextOrderNumber(CarbonImmutable $startDate): string
    {
        return 'MP-'.$startDate->format('Ymd').'-'.str_pad((string) $this->orderSequence++, 4, '0', STR_PAD_LEFT);
    }

    /**
     * Write popularity scores so best sellers and the popular carousel are
     * driven by the seeded paid orders.
     */
    private function persistPopularity(): void
    {
        foreach ($this->popularity as $dishId => $quantity) {
            DB::table('dishes')->where('id', $dishId)->update(['popularity_score' => $quantity]);
        }
    }
}
