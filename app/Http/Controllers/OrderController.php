<?php

namespace App\Http\Controllers;

use App\Enums\DeliveryStatus;
use App\Enums\MealSelection;
use App\Enums\OrderMode;
use App\Enums\OrderStatus;
use App\Enums\OrderType;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Enums\Storefront;
use App\Http\Requests\StoreOrderRequest;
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
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use RuntimeException;

/**
 * The storefront ordering flow: renders the multi-step wizard, prices the
 * live cart through PriceCalculator (never trusting browser values), and
 * persists orders with full dish snapshots.
 *
 * One controller serves /onyx, /leaf and /sunny; the Site resolved by the
 * "site" middleware drives the storefront, the order style and every
 * server-side rule. The browser only ever sends dish ids, dates and free
 * text — subtotal, delivery fee, discount, total and the delivery dates
 * are recomputed here on every preview and again on store.
 *
 * Selections are PER DAY: "Y-m-d" => ["lunch" => dish id, "dinner" => dish
 * id]. One tab per day in the wizard; the meal slots live inside the day.
 *
 * @phpstan-type PreviewPayload array{type: string, meals: string, days: int, start_date: string, delivery_area_id?: int|string|null, promo_code?: string|null, selections?: array<string, mixed>}
 */
class OrderController extends Controller
{
    /**
     * Cap on subscription length options read from settings, so a stray
     * admin value cannot explode the schedule.
     */
    private const MAX_DAY_OPTIONS = 10;

    public function __construct(
        private readonly PriceCalculator $calculator,
        private readonly DeliverySchedule $schedule,
        private readonly PromoCodeValidator $promoValidator,
        private readonly SettingsRepository $settings,
    ) {}

    /**
     * The ordering wizard page with everything the client needs to render
     * steps and pre-fill contact details.
     */
    public function create(Request $request): Response
    {
        $site = Site::current();

        abort_if($site === null, 404);

        $storefront = $site->key();
        $user = $request->user();

        abort_unless($user instanceof User, 403);

        return Inertia::render('site/order', [
            'dishes' => $this->dishes(),
            'tiers' => $this->tiers(),
            'areas' => $this->areas($storefront),
            'deliveryWindows' => $this->listSetting('delivery_window_options', $storefront),
            'subscriptionDayOptions' => $this->dayOptions($storefront),
            'cutoffTime' => $this->settings->string('cutoff_time', $storefront, '17:00') ?? '17:00',
            'suggestStart' => DeliverySchedule::suggestStartDate()->toDateString(),
            'mode' => $site->orderStyle(),
            'user' => [
                'name' => $user->name,
                'phone' => $user->phone ?? '',
                'address' => $user->address ?? '',
                'landmark' => $user->landmark ?? '',
                'allergies' => $user->allergies ?? '',
                'delivery_area_id' => $user->delivery_area_id,
                'delivery_window' => $user->delivery_window ?? '',
            ],
        ]);
    }

    /**
     * Live pricing + schedule for the wizard's summary panel. Same
     * computation path as store(): selections are filtered against the
     * server-generated schedule, dishes come from the database, prices come
     * from PriceCalculator. The client displays these numbers and never
     * computes its own.
     */
    public function preview(Request $request): JsonResponse
    {
        $site = Site::current();

        abort_if($site === null, 404);

        $storefront = $site->key();
        $user = $request->user();

        $data = $request->validate([
            'type' => ['required', 'in:single,subscription'],
            'mode' => ['nullable', 'in:menu,calorie'],
            'meals' => ['required', 'in:lunch,dinner,both'],
            'days' => ['required', 'integer', 'min:1', 'max:31'],
            'start_date' => ['required', 'date'],
            'delivery_area_id' => ['nullable', 'integer'],
            'promo_code' => ['nullable', 'string', 'max:40'],
            // Per-day selections: "Y-m-d" => ["lunch" => id, "dinner" => id].
            'selections' => ['nullable', 'array'],
            'selections.*' => ['nullable', 'array'],
            'selections.*.lunch' => ['nullable', 'integer'],
            'selections.*.dinner' => ['nullable', 'integer'],
        ]);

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
            // The kitchen is closed too often to fit the plan; the wizard
            // shows the warning and keeps the schedule empty.
            return response()->json($this->emptyPreview([
                'The kitchen is closed around that start date — please try a different date.',
            ]));
        }

        $slotKeys = $this->slotKeys($plans);
        $selections = $this->filterSelections($data['selections'] ?? [], $slotKeys);

        $dishes = $this->dishesByIds(array_values($selections));
        $selections = $this->slotAvailableSelections(
            $selections,
            $dishes,
            $data['mode'] ?? 'menu',
        );
        $items = $this->orderItems($selections, $dishes);

        $area = $this->area($data['delivery_area_id'] ?? null, $storefront);

        $warnings = [];
        $promo = null;
        $promoError = null;

        // A code the customer applied is always validated (even when no promo
        // row matches — the validator supplies "not found"), but only a
        // valid one reaches pricing, so the preview math always matches
        // what store() will charge. A failure is returned as a FIELD-level
        // error for the review step's promo row — never a top banner.
        $promoCode = $data['promo_code'] ?? null;

        if (is_string($promoCode) && trim($promoCode) !== '') {
            $found = $this->promo($promoCode);
            $validation = $this->promoValidator->validate(
                $found,
                $this->subtotalOf($items),
                $storefront,
                $user,
            );

            if ($validation->valid && $found !== null) {
                $promo = $found;
                $warnings = [...$warnings, ...$this->promoNotices($found)];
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
            'warnings' => $warnings,
            'promoError' => $promoError,
        ]);
    }

    /**
     * Place the order. Full validation runs in StoreOrderRequest; the
     * transaction recomputes every price and date from the database, then
     * writes the order, its deliveries (with dish snapshots), the payment
     * and the status log.
     */
    public function store(StoreOrderRequest $request): RedirectResponse
    {
        $site = Site::current();

        abort_if($site === null, 404);

        $storefront = $site->key();
        $user = $request->user();

        abort_unless($user instanceof User, 403);

        $data = $request->validated();

        // Proof of payment lives on the private "local" disk; only admins
        // can ever read it back.
        $proofPath = null;

        if ($request->hasFile('proof')) {
            $stored = $request->file('proof')?->store('payment-proofs', 'local');
            $proofPath = is_string($stored) ? $stored : null;
        }

        $orderNumber = DB::transaction(function () use ($data, $storefront, $user, $proofPath): string {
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

            // In menu mode the customer picks dishes directly, so a dish
            // must actually be offered for the slot it was picked for. In
            // calorie mode the plan is advisory; activeness is enough.
            if (count($this->slotAvailableSelections($selections, $dishes, $data['mode'])) < count($selections)) {
                throw ValidationException::withMessages([
                    'selections' => 'One of the chosen dishes is not served for that meal.',
                ]);
            }

            $items = $this->orderItems($selections, $dishes);

            $area = $this->area($data['delivery_area_id'] ?? null, $storefront);
            $promo = $this->validPromo($data['promo_code'] ?? null, $this->subtotalOf($items), $storefront, $user);
            $breakdown = $this->calculator->calculate($items, $area, $promo, $storefront);

            $tierId = $this->tierId($data);

            $order = Order::create([
                'order_number' => $this->generateOrderNumber($plans[0]->date),
                'user_id' => $user->getKey(),
                'storefront' => Storefront::from($storefront),
                'type' => $type,
                'mode' => OrderMode::from($data['mode']),
                'status' => OrderStatus::Unpaid,
                'meals' => $meals,
                'days' => $days,
                // The effective schedule, not the raw request: a start date
                // that lands on a closure shifts to the next open day.
                'start_date' => $plans[0]->date,
                'end_date' => $plans[count($plans) - 1]->date,
                'calorie_tier_id' => $tierId,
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

                // Snapshot the dish as it was when ordered: later menu edits
                // never change what this delivery contains or cost.
                DeliveryItem::create([
                    ...OrderItem::fromDish($dish)->snapshot(),
                    'delivery_id' => $delivery->getKey(),
                ]);
            }

            Payment::create([
                'order_id' => $order->getKey(),
                'method' => PaymentMethod::from($data['payment_method']),
                'status' => PaymentStatus::Pending,
                'amount' => $breakdown->total,
                'proof_path' => $proofPath,
            ]);

            OrderStatusLog::create([
                'order_id' => $order->getKey(),
                'from_status' => null,
                'to_status' => OrderStatus::Unpaid->value,
                'user_id' => $user->getKey(),
                'note' => 'Order placed',
            ]);

            if ($promo !== null) {
                $this->promoValidator->apply($promo);
            }

            return (string) $order->order_number;
        });

        // Two-way details sync (the wizard prefills FROM the profile): what
        // the customer typed here feeds the profile back, so the next order
        // autofills. Logged-in customers only; blanks never overwrite.
        $this->syncContactProfile($user, $data);

        return redirect()
            ->to('/'.$site->path().'/order/success/'.$orderNumber);
    }

    /**
     * Mirror the order's delivery details onto the customer's profile: the
     * name only when changed, plus phone, address, landmark, delivery
     * area, delivery window and allergies when non-empty. Blanks never
     * overwrite a saved profile value.
     *
     * @param  array<string, mixed>  $data
     */
    private function syncContactProfile(User $user, array $data): void
    {
        $attributes = [];

        $name = is_string($data['contact_name'] ?? null) ? trim($data['contact_name']) : '';
        $phone = is_string($data['phone'] ?? null) ? trim($data['phone']) : '';
        $address = is_string($data['address'] ?? null) ? trim($data['address']) : '';
        $landmark = is_string($data['landmark'] ?? null) ? trim($data['landmark']) : '';
        $deliveryWindow = is_string($data['delivery_window'] ?? null) ? trim($data['delivery_window']) : '';
        $allergies = is_string($data['allergies'] ?? null) ? trim($data['allergies']) : '';

        if ($name !== '' && $name !== $user->name) {
            $attributes['name'] = $name;
        }

        if ($phone !== '' && $phone !== ($user->phone ?? '')) {
            $attributes['phone'] = $phone;
        }

        if ($address !== '' && $address !== ($user->address ?? '')) {
            $attributes['address'] = $address;
        }

        if ($landmark !== '' && $landmark !== ($user->landmark ?? '')) {
            $attributes['landmark'] = $landmark;
        }

        // An area the order actually priced wins over the saved one; an
        // "outside listed areas" order (null) never clears the profile.
        $areaId = $data['delivery_area_id'] ?? null;

        if (is_numeric($areaId) && (int) $areaId !== $user->delivery_area_id) {
            $attributes['delivery_area_id'] = (int) $areaId;
        }

        if ($deliveryWindow !== '' && $deliveryWindow !== ($user->delivery_window ?? '')) {
            $attributes['delivery_window'] = $deliveryWindow;
        }

        if ($allergies !== '' && $allergies !== ($user->allergies ?? '')) {
            $attributes['allergies'] = $allergies;
        }

        if ($attributes !== []) {
            $user->update($attributes);
        }
    }

    /**
     * The order confirmation page. Only the owner can see it; anyone else
     * (including guessing order numbers) gets a 404.
     */
    public function success(Request $request, string $orderNumber): Response
    {
        $site = Site::current();

        abort_if($site === null, 404);

        $order = Order::query()
            ->where('order_number', $orderNumber)
            ->where('user_id', $request->user()?->getKey())
            ->first();

        abort_if($order === null, 404);

        $payment = $order->payments()->latest('id')->first();
        $method = $payment === null ? PaymentMethod::Cod : $payment->method;

        return Inertia::render('site/order-success', [
            'order' => [
                'order_number' => $order->order_number,
                'type_label' => $order->type->label(),
                'meals_label' => $order->meals->label(),
                'days' => $order->days,
                'start_date' => Carbon::parse($order->start_date)->toDateString(),
                'end_date' => Carbon::parse($order->end_date)->toDateString(),
                'total' => '₱'.number_format((float) $order->total, 2),
                'delivery_count' => $order->expectedDeliveryCount(),
            ],
            'payment' => [
                'method' => $method->value,
                'method_label' => $method->label(),
                'requires_proof' => $method->requiresProof(),
            ],
        ]);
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
     * Calorie tiers grouped by the meals selection they cover.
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
     * Active delivery areas for the storefront.
     *
     * @return list<array<string, mixed>>
     */
    private function areas(string $storefront): array
    {
        $mapped = [];

        $areas = DeliveryArea::forStorefront($storefront)->get();

        foreach ($areas as $area) {
            $mapped[] = [
                'id' => $area->id,
                'name' => $area->name,
                'province' => $area->province,
                'fee' => round((float) $area->fee, 2),
                'fee_label' => '₱'.number_format((float) $area->fee, 2),
            ];
        }

        return $mapped;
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
     * Drop menu-mode selections whose dish is not offered for the meal slot
     * the slot key carries ("Y-m-d|lunch" -> "lunch"). Dishes with no
     * availability list are served for both slots.
     *
     * @param  array<string, int>  $selections
     * @param  array<int, Dish>  $dishes
     * @return array<string, int>
     */
    private function slotAvailableSelections(array $selections, array $dishes, string $mode): array
    {
        if ($mode !== 'menu') {
            return $selections;
        }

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
     * Normalize the per-day selections ("Y-m-d" => ["lunch" => id,
     * "dinner" => id]) into flat "Y-m-d|slot" => dish id pairs, keeping only
     * those that map to a scheduled date + meal slot.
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
     * the storefront and the user. Invalid codes reject the order outright.
     */
    private function validPromo(mixed $code, float $subtotal, string $storefront, ?User $user): ?PromoCode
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

        $validation = $this->promoValidator->validate($promo, $subtotal, $storefront, $user);

        if (! $validation->valid) {
            throw ValidationException::withMessages([
                'promo_code' => (string) $validation->reason,
            ]);
        }

        return $promo;
    }

    /**
     * Resolve the calorie tier for calorie-mode orders; menu orders have none.
     *
     * @param  array<string, mixed>  $data
     */
    private function tierId(array $data): ?int
    {
        if (($data['mode'] ?? null) !== 'calorie') {
            return null;
        }

        $tierId = $data['calorie_tier_id'] ?? null;

        if (! is_numeric($tierId) || (int) $tierId < 1) {
            return null;
        }

        $meals = is_string($data['meals'] ?? null) ? $data['meals'] : 'lunch';

        if (! in_array($meals, ['lunch', 'dinner', 'both'], true)) {
            $meals = 'lunch';
        }

        $tier = CalorieTier::forMeals($meals)
            ->whereKey((int) $tierId)
            ->first();

        return $tier?->getKey();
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
     * Hint shown under a redeemed promo, e.g. how many uses remain. Kept
     * separate from validation so it never leaks another customer's data.
     *
     * @return list<string>
     */
    private function promoNotices(PromoCode $promo): array
    {
        return $promo->description === null || $promo->description === ''
            ? []
            : [$promo->description];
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
