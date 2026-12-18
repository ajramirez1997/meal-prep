<?php

namespace App\Http\Controllers\Admin;

use App\Enums\DeliveryStatus;
use App\Enums\MealSelection;
use App\Enums\OrderMode;
use App\Enums\OrderStatus;
use App\Enums\OrderType;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Enums\Storefront;
use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\StoreAdminOrderRequest;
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
use App\Services\Ordering\DeliveryPlan;
use App\Services\Ordering\DeliverySchedule;
use App\Services\Ordering\OrderItem;
use App\Services\Ordering\PriceBreakdown;
use App\Services\Ordering\PriceCalculator;
use App\Services\Ordering\PromoCodeValidator;
use App\Support\SettingsRepository;
use App\Support\Site;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use RuntimeException;

/**
 * Admin order creation on behalf of a customer — "someone walks in or
 * chats in the messenger and you make the order for them". The SAME
 * server rules as the storefront checkout apply: PriceCalculator prices
 * every order, DeliverySchedule resolves the kitchen-open dates, dish
 * snapshots are stored as ordered and every status change is logged.
 * Differences are deliberate: the storefront comes from the form, the
 * order belongs to a chosen customer, and a walk-in payment can be
 * recorded as already taken (confirmed payment, order starts ongoing).
 *
 * Selections are PER DAY, exactly like the customer flow:
 * "Y-m-d" => ["lunch" => dish id, "dinner" => dish id].
 *
 * @phpstan-type AdminCustomer array{id: int, name: string, email: string, phone: string, address: string, landmark: string, allergies: string, delivery_area_id: int|null, delivery_window: string, blocked: bool}
 */
class AdminOrderCreateController extends Controller
{
    /**
     * Cap on subscription length options read from settings.
     */
    private const MAX_DAY_OPTIONS = 10;

    public function __construct(
        private readonly PriceCalculator $calculator,
        private readonly DeliverySchedule $schedule,
        private readonly PromoCodeValidator $promoValidator,
        private readonly SettingsRepository $settings,
    ) {}

    /**
     * The admin order wizard: every active customer (blocked ones flagged
     * so the picker can disable them), the full dish catalog and the
     * per-storefront settings (areas, windows, day options, cutoff) — the
     * admin picks the storefront, so these arrive grouped by key.
     */
    public function create(Request $request): Response
    {
        $storefronts = [];

        foreach (Site::all() as $site) {
            $storefronts[] = [
                'value' => $site->key(),
                'label' => $site->name(),
                'order_style' => $site->orderStyle(),
            ];
        }

        /** @var list<AdminCustomer> $customers */
        $customers = User::query()
            ->where('role', UserRole::Customer)
            ->orderBy('name')
            ->get()
            ->map(fn (User $user): array => [
                'id' => (int) $user->getKey(),
                'name' => $user->name,
                'email' => $user->email,
                'phone' => $user->phone ?? '',
                'address' => $user->address ?? '',
                'landmark' => $user->landmark ?? '',
                'allergies' => $user->allergies ?? '',
                'delivery_area_id' => $user->delivery_area_id,
                'delivery_window' => $user->delivery_window ?? '',
                'blocked' => $user->isBlocked(),
            ])
            ->all();

        return Inertia::render('admin/order-create', [
            'customers' => $customers,
            'dishes' => $this->dishes(),
            'tiers' => $this->tiers(),
            'areas' => $this->areasByStorefront(),
            'deliveryWindows' => $this->listSettingsByStorefront('delivery_window_options'),
            'subscriptionDayOptions' => $this->dayOptionsByStorefront(),
            'cutoffTimes' => $this->cutoffTimesByStorefront(),
            'storefronts' => $storefronts,
            'cutoffTime' => $this->settings->string('cutoff_time', null, '17:00') ?? '17:00',
            'suggestStart' => DeliverySchedule::suggestStartDate()->toDateString(),
        ]);
    }

    /**
     * Live pricing + schedule for the wizard's review step. The exact
     * computation path of store(): the schedule is regenerated from the
     * database, dishes come from the menu table and prices come from
     * PriceCalculator — the client displays these numbers and never
     * computes its own.
     */
    public function preview(Request $request): JsonResponse
    {
        $data = $request->validate([
            'storefront' => ['required', 'string'],
            'customer_id' => ['nullable', 'integer'],
            'type' => ['required', 'in:single,subscription'],
            'meals' => ['required', 'in:lunch,dinner,both'],
            'days' => ['required', 'integer', 'min:1', 'max:31'],
            'start_date' => ['required', 'date'],
            'delivery_area_id' => ['nullable', 'integer'],
            'promo_code' => ['nullable', 'string', 'max:40'],
            'selections' => ['nullable', 'array'],
            'selections.*' => ['nullable', 'array'],
            'selections.*.lunch' => ['nullable', 'integer'],
            'selections.*.dinner' => ['nullable', 'integer'],
        ]);

        $storefront = (string) $data['storefront'];
        $customer = $this->previewCustomer($data['customer_id'] ?? null);
        $meals = MealSelection::from($data['meals']);
        $days = $data['type'] === 'single' ? 1 : (int) $data['days'];

        try {
            $plans = $this->schedule->generate(
                CarbonImmutable::parse($data['start_date'], 'Asia/Manila'),
                $days,
                $meals,
                $storefront,
            );
        } catch (RuntimeException) {
            return response()->json($this->emptyPreview([
                'The kitchen is closed around that start date — please try a different date.',
            ]));
        }

        $slotKeys = $this->slotKeys($plans);
        $selections = $this->filterSelections($data['selections'] ?? [], $slotKeys);

        $dishes = $this->dishesByIds(array_values($selections));
        $selections = $this->slotAvailableSelections($selections, $dishes);
        $items = $this->orderItems($selections, $dishes);

        $area = $this->area($data['delivery_area_id'] ?? null, $storefront);

        $promo = null;
        $promoError = null;

        $promoCode = $data['promo_code'] ?? null;

        if (is_string($promoCode) && trim($promoCode) !== '') {
            $found = $this->promo($promoCode);
            $validation = $this->promoValidator->validate(
                $found,
                $this->subtotalOf($items),
                $storefront,
                $customer,
            );

            if ($validation->valid && $found !== null) {
                $promo = $found;
            } else {
                $promoError = (string) $validation->reason;
            }
        }

        $breakdown = $this->calculator->calculate($items, $area, $promo, $storefront);

        return response()->json([
            'breakdown' => $this->breakdownPayload($breakdown),
            'deliveryDates' => $this->deliveryDates($plans),
            'firstMealSlotCount' => $this->firstMealSlotCount($plans),
            'missingSlots' => max(0, count($slotKeys) - count($selections)),
            'warnings' => [],
            'promoError' => $promoError,
        ]);
    }

    /**
     * Place the order for the chosen customer. Full validation runs in
     * StoreAdminOrderRequest; the transaction regenerates the schedule
     * and reprices everything from the database, then writes the order,
     * deliveries with dish snapshots, the payment and the status log —
     * the exact write path of the storefront checkout.
     */
    public function store(StoreAdminOrderRequest $request): RedirectResponse
    {
        $admin = $request->user();

        abort_unless($admin instanceof User, 403);

        $data = $request->validated();
        $customer = $request->customer();

        if ($customer->isBlocked()) {
            throw ValidationException::withMessages([
                'customer_id' => 'This customer is blocked — unblock them before taking orders.',
            ]);
        }

        $storefront = (string) $data['storefront'];

        $proofPath = null;

        if ($request->hasFile('proof')) {
            $stored = $request->file('proof')?->store('payment-proofs', 'local');
            $proofPath = is_string($stored) ? $stored : null;
        }

        $alreadyPaid = (bool) ($data['already_paid'] ?? false);
        $orderNumber = '';

        DB::transaction(function () use ($data, $storefront, $customer, $admin, $proofPath, $alreadyPaid, &$orderNumber): void {
            $meals = MealSelection::from($data['meals']);
            $type = OrderType::from($data['type']);
            $days = $type === OrderType::Single ? 1 : (int) $data['days'];

            $plans = $this->schedule->generate(
                CarbonImmutable::parse($data['start_date'], 'Asia/Manila'),
                $days,
                $meals,
                $storefront,
            );

            $slotKeys = $this->slotKeys($plans);
            $selections = $this->filterSelections($data['selections'], $slotKeys);

            if (count($selections) < count($slotKeys)) {
                throw ValidationException::withMessages([
                    'selections' => 'Please choose a dish for every day and meal slot.',
                ]);
            }

            $dishes = $this->dishesByIds(array_values($selections));

            foreach ($selections as $dishId) {
                if (! isset($dishes[$dishId])) {
                    throw ValidationException::withMessages([
                        'selections' => 'One of the chosen dishes is no longer available.',
                    ]);
                }
            }

            // Admin orders are menu-mode picks: a dish must actually be
            // served for the slot it was picked for.
            if (count($this->slotAvailableSelections($selections, $dishes)) < count($selections)) {
                throw ValidationException::withMessages([
                    'selections' => 'One of the chosen dishes is not served for that meal.',
                ]);
            }

            $items = $this->orderItems($selections, $dishes);

            $area = $this->area($data['delivery_area_id'] ?? null, $storefront);
            $promo = $this->validPromo($data['promo_code'] ?? null, $this->subtotalOf($items), $storefront, $customer);
            $breakdown = $this->calculator->calculate($items, $area, $promo, $storefront);

            $order = Order::create([
                'order_number' => $this->generateOrderNumber($plans[0]->date),
                'user_id' => $customer->getKey(),
                'storefront' => Storefront::from($storefront),
                'type' => $type,
                'mode' => OrderMode::Menu,
                'status' => $alreadyPaid ? OrderStatus::Ongoing : OrderStatus::Unpaid,
                'meals' => $meals,
                'days' => $days,
                'start_date' => $plans[0]->date,
                'end_date' => $plans[count($plans) - 1]->date,
                'calorie_tier_id' => null,
                'promo_code_id' => $promo?->getKey(),
                'delivery_area_id' => $area?->getKey(),
                'contact_name' => $data['contact_name'],
                'phone' => $data['phone'],
                'address' => $data['address'],
                'landmark' => $data['landmark'] ?? null,
                'delivery_window' => $data['delivery_window'] ?? null,
                'notes' => $data['notes'] ?? null,
                'allergies' => $data['allergies'] ?? null,
                'subtotal' => $breakdown->subtotal,
                'delivery_fee' => $breakdown->deliveryFee,
                'discount' => $breakdown->discount,
                'total' => $breakdown->total,
            ]);

            foreach ($plans as $plan) {
                $dish = $dishes[$selections[$this->planKey($plan)]];

                $delivery = Delivery::create([
                    'order_id' => $order->getKey(),
                    'delivery_date' => $plan->date,
                    'meal' => $plan->slot,
                    'status' => DeliveryStatus::Pending,
                ]);

                DeliveryItem::create([
                    ...OrderItem::fromDish($dish)->snapshot(),
                    'delivery_id' => $delivery->getKey(),
                ]);
            }

            Payment::create([
                'order_id' => $order->getKey(),
                'method' => PaymentMethod::from($data['payment_method']),
                // Walk-in cash taken at the counter: recorded as already
                // confirmed by the admin, and the order starts ongoing.
                'status' => $alreadyPaid ? PaymentStatus::Confirmed : PaymentStatus::Pending,
                'amount' => $breakdown->total,
                'proof_path' => $proofPath,
                'confirmed_at' => $alreadyPaid ? now() : null,
                'confirmed_by' => $alreadyPaid ? $admin->getKey() : null,
            ]);

            OrderStatusLog::create([
                'order_id' => $order->getKey(),
                'from_status' => null,
                'to_status' => $order->status->value,
                'user_id' => $admin->getKey(),
                'note' => $alreadyPaid
                    ? 'Order placed by admin — payment taken in person'
                    : 'Order placed by admin',
            ]);

            if ($promo !== null) {
                $this->promoValidator->apply($promo);
            }

            $orderNumber = (string) $order->order_number;
        });

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => sprintf('Order %s created for %s.', $orderNumber, $customer->name),
        ]);

        return redirect()->route('admin.orders.index');
    }

    /**
     * The customer a preview is priced for (per-user promo caps), or null
     * when none is chosen yet.
     */
    private function previewCustomer(mixed $customerId): ?User
    {
        if (! is_numeric($customerId) || (int) $customerId < 1) {
            return null;
        }

        return User::query()->where('role', UserRole::Customer)->find((int) $customerId);
    }

    /**
     * All active dishes for the picker, lean and display-ready.
     *
     * @return list<array<string, mixed>>
     */
    private function dishes(): array
    {
        $mapped = [];

        $dishes = Dish::query()
            ->active()
            ->orderByDesc('popularity_score')
            ->orderBy('name')
            ->get();

        foreach ($dishes as $dish) {
            $mapped[] = [
                'id' => $dish->id,
                'name' => $dish->name,
                'slug' => $dish->slug,
                'description' => Str::limit($dish->description, 110),
                'price' => round((float) $dish->price, 2),
                'price_label' => '₱'.number_format((float) $dish->price, 2),
                'calories' => (int) $dish->calories,
                'protein' => (float) $dish->protein,
                'carbs' => (float) $dish->carbs,
                'fat' => (float) $dish->fat,
                'available_for' => $dish->available_for ?? ['lunch', 'dinner'],
                'diet_tags' => $dish->diet_tags ?? [],
                'image_path' => $dish->image_path === null
                    ? null
                    : Storage::disk('public')->url($dish->image_path),
            ];
        }

        return $mapped;
    }

    /**
     * Calorie tiers grouped by the meals selection they cover. Admin
     * orders are menu-mode, but the picker sheet shares the prop shape.
     *
     * @return array{lunch: list<array<string, mixed>>, dinner: list<array<string, mixed>>, both: list<array<string, mixed>>}
     */
    private function tiers(): array
    {
        $groups = [];

        foreach (['lunch', 'dinner', 'both'] as $meals) {
            $tiers = CalorieTier::forMeals($meals)->get();
            $mapped = [];

            foreach ($tiers as $tier) {
                $mapped[] = [
                    'id' => $tier->id,
                    'label' => $tier->label,
                    'calories' => (int) $tier->calories,
                    'protein_target' => $tier->protein_target === null
                        ? null
                        : (int) $tier->protein_target,
                ];
            }

            $groups[$meals] = $mapped;
        }

        return $groups;
    }

    /**
     * Active delivery areas grouped by storefront key.
     *
     * @return array<string, list<array<string, mixed>>>
     */
    private function areasByStorefront(): array
    {
        $groups = [];

        foreach (Site::all() as $site) {
            $mapped = [];

            $areas = DeliveryArea::forStorefront($site->key())->get();

            foreach ($areas as $area) {
                $mapped[] = [
                    'id' => $area->id,
                    'name' => $area->name,
                    'province' => $area->province,
                    'fee' => round((float) $area->fee, 2),
                    'fee_label' => '₱'.number_format((float) $area->fee, 2),
                ];
            }

            $groups[$site->key()] = $mapped;
        }

        return $groups;
    }

    /**
     * A list setting resolved for every storefront.
     *
     * @return array<string, list<string>>
     */
    private function listSettingsByStorefront(string $key): array
    {
        $groups = [];

        foreach (Site::all() as $site) {
            $groups[$site->key()] = $this->listSetting($key, $site->key());
        }

        return $groups;
    }

    /**
     * A list setting for the storefront, always a clean list of strings.
     *
     * @return list<string>
     */
    private function listSetting(string $key, string $storefront): array
    {
        $value = $this->settings->get($key, $storefront, []);

        if (! is_array($value)) {
            return [];
        }

        $values = [];

        foreach ($value as $entry) {
            if (is_string($entry) && $entry !== '') {
                $values[] = $entry;
            }
        }

        return $values;
    }

    /**
     * Subscription length options grouped by storefront key.
     *
     * @return array<string, list<int>>
     */
    private function dayOptionsByStorefront(): array
    {
        $groups = [];

        foreach (Site::all() as $site) {
            $groups[$site->key()] = $this->dayOptions($site->key());
        }

        return $groups;
    }

    /**
     * Subscription length options from settings, with a safe fallback.
     *
     * @return list<int>
     */
    private function dayOptions(string $storefront): array
    {
        $value = $this->settings->get(
            'subscription_day_options',
            $storefront,
            [5, 7, 14, 30],
        );

        if (! is_array($value)) {
            return [5, 7, 14, 30];
        }

        $options = [];

        foreach (array_slice($value, 0, self::MAX_DAY_OPTIONS) as $entry) {
            if (is_numeric($entry) && (int) $entry >= 1) {
                $options[] = (int) $entry;
            }
        }

        return $options === [] ? [5, 7, 14, 30] : $options;
    }

    /**
     * Cutoff times grouped by storefront key.
     *
     * @return array<string, string>
     */
    private function cutoffTimesByStorefront(): array
    {
        $groups = [];

        foreach (Site::all() as $site) {
            $groups[$site->key()] = $this->settings->string('cutoff_time', $site->key(), '17:00') ?? '17:00';
        }

        return $groups;
    }

    /**
     * @param  list<DeliveryPlan>  $plans
     * @return array<string, true>
     */
    private function slotKeys(array $plans): array
    {
        $keys = [];

        foreach ($plans as $plan) {
            $keys[$this->planKey($plan)] = true;
        }

        return $keys;
    }

    private function planKey(DeliveryPlan $plan): string
    {
        return $plan->date->toDateString().'|'.$plan->slot->value;
    }

    /**
     * Drop selections whose dish is not offered for the meal slot the
     * slot key carries ("Y-m-d|lunch" -> "lunch"). Dishes with no
     * availability list are served for both slots.
     *
     * @param  array<string, int>  $selections
     * @param  array<int, Dish>  $dishes
     * @return array<string, int>
     */
    private function slotAvailableSelections(array $selections, array $dishes): array
    {
        $available = [];

        foreach ($selections as $key => $dishId) {
            $dish = $dishes[$dishId] ?? null;

            if ($dish === null) {
                continue;
            }

            $slot = mb_substr($key, mb_strpos($key, '|') + 1);
            $servedFor = $dish->available_for ?? ['lunch', 'dinner'];

            if ($servedFor === [] || in_array($slot, $servedFor, true)) {
                $available[$key] = $dishId;
            }
        }

        return $available;
    }

    /**
     * Normalize the per-day selections into flat "Y-m-d|slot" => dish id
     * pairs, keeping only those that map to a scheduled date + meal slot.
     *
     * @param  array<array-key, mixed>  $raw
     * @param  array<string, true>  $slotKeys
     * @return array<string, int>
     */
    private function filterSelections(array $raw, array $slotKeys): array
    {
        $selections = [];

        foreach ($raw as $date => $slots) {
            $date = (string) $date;

            if (! is_array($slots)) {
                continue;
            }

            foreach ($slots as $slot => $dishId) {
                $slot = (string) $slot;

                if (! in_array($slot, ['lunch', 'dinner'], true)) {
                    continue;
                }

                $key = $date.'|'.$slot;

                if (! isset($slotKeys[$key]) || ! is_numeric($dishId) || isset($selections[$key])) {
                    continue;
                }

                $selections[$key] = (int) $dishId;
            }
        }

        return $selections;
    }

    /**
     * Active dishes keyed by id for the given selection ids.
     *
     * @param  list<int>  $dishIds
     * @return array<int, Dish>
     */
    private function dishesByIds(array $dishIds): array
    {
        if ($dishIds === []) {
            return [];
        }

        return Dish::query()
            ->active()
            ->whereIn('id', array_unique($dishIds))
            ->get()
            ->keyBy('id')
            ->all();
    }

    /**
     * Aggregate the selections into order lines: one OrderItem per dish
     * with the number of slots it fills as the quantity.
     *
     * @param  array<string, int>  $selections
     * @param  array<int, Dish>  $dishes
     * @return list<OrderItem>
     */
    private function orderItems(array $selections, array $dishes): array
    {
        $counts = [];

        foreach ($selections as $dishId) {
            if (! isset($dishes[$dishId])) {
                continue;
            }

            $counts[$dishId] = ($counts[$dishId] ?? 0) + 1;
        }

        $items = [];

        foreach ($counts as $dishId => $quantity) {
            $items[] = OrderItem::fromDish($dishes[$dishId], $quantity);
        }

        return $items;
    }

    /**
     * @param  list<OrderItem>  $items
     */
    private function subtotalOf(array $items): float
    {
        $subtotal = 0.0;

        foreach ($items as $item) {
            $subtotal += $item->lineTotal();
        }

        return round($subtotal, 2);
    }

    private function area(mixed $areaId, string $storefront): ?DeliveryArea
    {
        if (! is_numeric($areaId) || (int) $areaId < 1) {
            return null;
        }

        return DeliveryArea::forStorefront($storefront)
            ->whereKey((int) $areaId)
            ->first();
    }

    private function promo(mixed $code): ?PromoCode
    {
        if (! is_string($code) || trim($code) === '') {
            return null;
        }

        return PromoCode::query()->where('code', trim($code))->first();
    }

    /**
     * The promo the order may actually be charged with, validated against
     * the storefront and the customer. Invalid codes reject the order.
     */
    private function validPromo(mixed $code, float $subtotal, string $storefront, ?User $customer): ?PromoCode
    {
        $promo = $this->promo($code);

        if ($promo === null) {
            if (is_string($code) && trim($code) !== '') {
                throw ValidationException::withMessages([
                    'promo_code' => 'That promo code was not found.',
                ]);
            }

            return null;
        }

        $validation = $this->promoValidator->validate($promo, $subtotal, $storefront, $customer);

        if (! $validation->valid) {
            throw ValidationException::withMessages([
                'promo_code' => (string) $validation->reason,
            ]);
        }

        return $promo;
    }

    /**
     * A unique, readable order number: MP-YYYYMMDD-NNNN.
     */
    private function generateOrderNumber(CarbonImmutable $startDate): string
    {
        do {
            $number = 'MP-'.$startDate->format('Ymd').'-'
                .Str::padLeft((string) random_int(0, 9999), 4, '0');
        } while (Order::query()->where('order_number', $number)->exists());

        return $number;
    }

    /**
     * @return array{subtotal: float, deliveryFee: float, discount: float, total: float}
     */
    private function breakdownPayload(PriceBreakdown $breakdown): array
    {
        return [
            'subtotal' => $breakdown->subtotal,
            'deliveryFee' => $breakdown->deliveryFee,
            'discount' => $breakdown->discount,
            'total' => $breakdown->total,
        ];
    }

    /**
     * @param  list<DeliveryPlan>  $plans
     * @return list<string>
     */
    private function deliveryDates(array $plans): array
    {
        $dates = [];

        foreach ($plans as $plan) {
            $date = $plan->date->toDateString();

            if (! in_array($date, $dates, true)) {
                $dates[] = $date;
            }
        }

        return $dates;
    }

    /**
     * @param  list<DeliveryPlan>  $plans
     */
    private function firstMealSlotCount(array $plans): int
    {
        if ($plans === []) {
            return 0;
        }

        $first = $plans[0]->date->toDateString();

        $count = 0;

        foreach ($plans as $plan) {
            if ($plan->date->toDateString() === $first) {
                $count++;
            }
        }

        return $count;
    }

    /**
     * @param  list<string>  $warnings
     * @return array{breakdown: array{subtotal: float, deliveryFee: float, discount: float, total: float}, deliveryDates: list<never>, firstMealSlotCount: int, missingSlots: int, warnings: list<string>, promoError: null}
     */
    private function emptyPreview(array $warnings): array
    {
        return [
            'breakdown' => [
                'subtotal' => 0.0,
                'deliveryFee' => 0.0,
                'discount' => 0.0,
                'total' => 0.0,
            ],
            'deliveryDates' => [],
            'firstMealSlotCount' => 0,
            'missingSlots' => 0,
            'warnings' => $warnings,
            'promoError' => null,
        ];
    }
}
