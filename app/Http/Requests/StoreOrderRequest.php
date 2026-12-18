<?php

namespace App\Http\Requests;

use App\Models\CalorieTier;
use App\Models\DeliveryArea;
use App\Services\Ordering\DeliverySchedule;
use App\Support\SettingsRepository;
use App\Support\Site;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * The full server-side validation for placing an order. Every rule runs
 * against server state — settings, the dish table, the resolved
 * storefront — so nothing the browser sends is trusted: prices, dates and
 * dish availability are recomputed in OrderController.
 */
class StoreOrderRequest extends FormRequest
{
    /**
     * Payment proof uploads cap at 4 MB.
     */
    private const PROOF_MAX_KB = 4096;

    /**
     * Anyone who reaches this request already passed the auth + verified
     * route middleware; the storefront is resolved by "site".
     */
    public function authorize(): bool
    {
        return Site::current() !== null;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $site = Site::current();
        $storefront = $site?->key();
        $settings = app(SettingsRepository::class);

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
            'type' => ['required', 'in:single,subscription'],
            'meals' => ['required', 'in:lunch,dinner,both'],
            // The storefront's order style forces the mode: onyx is menu-only,
            // leaf is calorie-only, sunny accepts either.
            'mode' => ['required', 'string', Rule::in($this->allowedModes($site?->orderStyle()))],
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
            // Cut-off rule: orders placed now cannot start earlier than the
            // suggested start date (tomorrow, or the day after once the
            // configured cut-off time has passed).
            'start_date' => [
                'required',
                'date',
                'after_or_equal:'.DeliverySchedule::suggestStartDate()->toDateString(),
            ],
            // Selections are per day: "Y-m-d" => ["lunch" => dish id,
            // "dinner" => dish id]. Dishes must be active and unarchived;
            // full coverage of the resolved schedule is enforced in
            // OrderController (so a partially filled day is a clean
            // "choose a dish for every slot" error, not a validation gap).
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

                    $found = DeliveryArea::forStorefront((string) $storefront)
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
            // Relaxed phone shape: digits, spaces, +, - and parentheses.
            'phone' => ['required', 'string', 'max:32', 'regex:/^[0-9 +\-()]+$/'],
            'address' => ['required', 'string', 'max:500'],
            'landmark' => ['nullable', 'string', 'max:255'],
            'delivery_window' => ['nullable', 'string', Rule::in($windows)],
            'notes' => ['nullable', 'string', 'max:1000'],
            'allergies' => ['nullable', 'string', 'max:500'],
            'promo_code' => ['nullable', 'string', 'max:40'],
            // "online" is deliberately absent: it is reserved for a future
            // payment gateway (PaymentMethod::Online).
            'payment_method' => ['required', 'in:cod,gcash,bank_transfer'],
            // Non-COD payments require proof of payment: a photo from the
            // camera or gallery, at most 4 MB.
            'proof' => [
                'required_unless:payment_method,cod',
                'nullable',
                'file',
                'image',
                'mimes:jpg,jpeg,png,webp',
                'max:'.self::PROOF_MAX_KB,
            ],
        ];
    }

    /**
     * @return list<string>
     */
    private function allowedModes(?string $orderStyle): array
    {
        return match ($orderStyle) {
            'menu' => ['menu'],
            'calorie' => ['calorie'],
            default => ['menu', 'calorie'],
        };
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'phone.regex' => 'Please enter a valid phone number — digits, spaces, +, - and parentheses only.',
            'proof.required_unless' => 'Please upload your proof of payment.',
            'proof.mimes' => 'Proof of payment must be a JPG, PNG or WebP image.',
            'proof.max' => 'Proof of payment must be 4 MB or smaller.',
            'payment_method.in' => 'Please choose how you would like to pay.',
        ];
    }
}
