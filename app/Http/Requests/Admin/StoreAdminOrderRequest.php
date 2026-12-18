<?php

namespace App\Http\Requests\Admin;

use App\Enums\UserRole;
use App\Models\CalorieTier;
use App\Models\DeliveryArea;
use App\Models\User;
use App\Services\Ordering\DeliverySchedule;
use App\Support\SettingsRepository;
use App\Support\Site;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Server-side validation for an order an admin places on behalf of a
 * customer (walk-in, messenger, phone). The shape mirrors the customer
 * StoreOrderRequest — per-day selections, everything re-derived from
 * server state — plus the customer_id the order is attached to and the
 * walk-in payment switch. Like the storefront flow, prices, dates and
 * dish availability are recomputed in AdminOrderCreateController; nothing
 * the admin's browser sends is charged as-is.
 */
class StoreAdminOrderRequest extends FormRequest
{
    /**
     * Payment proof uploads cap at 4 MB (optional for admins: a walk-in
     * cash payment has no proof at all).
     */
    private const PROOF_MAX_KB = 4096;

    /**
     * Only admins reach this route (the "auth" + "admin" middleware run
     * first); the storefront comes from the payload, not the URL, so it
     * is validated in rules() below instead of here.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $storefront = (string) $this->input('storefront');
        $settings = app(SettingsRepository::class);

        $storefronts = array_map(
            static fn (Site $site): string => $site->key(),
            Site::all(),
        );

        $dayOptions = array_values(array_map(
            intval(...),
            array_slice((array) $settings->get('subscription_day_options', $storefront, [5, 7, 14, 30]), 0, 10),
        ));

        $windows = array_values(array_filter(
            array_map(
                static fn ($value): string => is_string($value) ? $value : '',
                (array) $settings->get('delivery_window_options', $storefront, []),
            ),
            static fn (string $value): bool => $value !== '',
        ));

        return [
            // The order is attached to an existing, unblocked customer.
            'customer_id' => [
                'required',
                'integer',
                Rule::exists('users', 'id')->where(static function ($query): void {
                    $query->where('role', UserRole::Customer->value)->whereNull('blocked_at');
                }),
            ],
            // The storefront the order is recorded against (drives the
            // settings, the areas and the promo availability).
            'storefront' => ['required', 'string', Rule::in($storefronts)],
            'type' => ['required', 'in:single,subscription'],
            'meals' => ['required', 'in:lunch,dinner,both'],
            'days' => [
                'required',
                'integer',
                'min:1',
                function (string $attribute, mixed $value, Closure $fail) use ($dayOptions): void {
                    $days = (int) $value;

                    if ($this->input('type') === 'single') {
                        if ($days !== 1) {
                            $fail('A single order covers exactly one delivery day.');
                        }

                        return;
                    }

                    if (! in_array($days, $dayOptions, true)) {
                        $fail('Please choose one of the available subscription lengths.');
                    }
                },
            ],
            // Same cut-off rule as the storefront: an order placed now
            // cannot start before the suggested start date.
            'start_date' => [
                'required',
                'date',
                'after_or_equal:'.DeliverySchedule::suggestStartDate()->toDateString(),
            ],
            // Per-day selections: "Y-m-d" => ["lunch" => id, "dinner" => id].
            'selections' => ['required', 'array', 'min:1'],
            'selections.*' => ['required', 'array'],
            'selections.*.lunch' => [
                'nullable',
                'integer',
                Rule::exists('dishes', 'id')->where(static function ($query): void {
                    $query->where('active', true)->whereNull('archived_at');
                }),
            ],
            'selections.*.dinner' => [
                'nullable',
                'integer',
                Rule::exists('dishes', 'id')->where(static function ($query): void {
                    $query->where('active', true)->whereNull('archived_at');
                }),
            ],
            'delivery_area_id' => [
                'nullable',
                'integer',
                function (string $attribute, mixed $value, Closure $fail) use ($storefront): void {
                    if ($value === null || $value === '') {
                        return;
                    }

                    $found = DeliveryArea::forStorefront($storefront)
                        ->whereKey((int) $value)
                        ->exists();

                    if (! $found) {
                        $fail('Please choose one of our delivery areas.');
                    }
                },
            ],
            'calorie_tier_id' => [
                'nullable',
                'integer',
                function (string $attribute, mixed $value, Closure $fail): void {
                    if ($value === null || $value === '') {
                        return;
                    }

                    $meals = is_string($this->input('meals')) ? $this->input('meals') : '';

                    if (! in_array($meals, ['lunch', 'dinner', 'both'], true)) {
                        return;
                    }

                    $found = CalorieTier::forMeals($meals)
                        ->whereKey((int) $value)
                        ->exists();

                    if (! $found) {
                        $fail('Please choose one of the available calorie targets.');
                    }
                },
            ],
            'contact_name' => ['required', 'string', 'max:120'],
            'phone' => ['required', 'string', 'max:32', 'regex:/^[0-9 +\-()]+$/'],
            'address' => ['required', 'string', 'max:500'],
            'landmark' => ['nullable', 'string', 'max:255'],
            'delivery_window' => ['nullable', 'string', Rule::in($windows)],
            'notes' => ['nullable', 'string', 'max:1000'],
            'allergies' => ['nullable', 'string', 'max:500'],
            'promo_code' => ['nullable', 'string', 'max:40'],
            'payment_method' => ['required', 'in:cod,cash,gcash,bank_transfer'],
            // Walk-in switch: when true the payment is recorded as already
            // confirmed (cash taken at the counter) and the order starts
            // ongoing instead of unpaid.
            'already_paid' => ['nullable', 'boolean'],
            'proof' => [
                'nullable',
                'file',
                'image',
                'mimes:jpg,jpeg,png,webp',
                'max:'.self::PROOF_MAX_KB,
            ],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'customer_id.exists' => 'Please choose an active customer for this order.',
            'storefront.in' => 'Please choose one of the three storefronts.',
            'phone.regex' => 'Please enter a valid phone number — digits, spaces, +, - and parentheses only.',
            'proof.mimes' => 'Proof of payment must be a JPG, PNG or WebP image.',
            'proof.max' => 'Proof of payment must be 4 MB or smaller.',
            'payment_method.in' => 'Please choose how the customer will pay.',
        ];
    }

    /**
     * The customer the order belongs to, resolved once.
     */
    public function customer(): User
    {
        /** @var User $user */
        $user = User::query()->findOrFail((int) $this->input('customer_id'));

        return $user;
    }
}
