<?php

namespace App\Http\Requests\Admin;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

/**
 * Validation for creating and updating promotions in the admin Promotions
 * section. Used by both store() and update(); the promotion being updated
 * is resolved from the route ("promotion") when present. Promotions apply
 * to every storefront (null scope) — there is no per-storefront targeting.
 */
class StorePromotionRequest extends FormRequest
{
    /**
     * The route middleware ("auth" + "admin") already gates every caller.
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
        return [
            'title' => ['required', 'string', 'max:120'],
            'description' => ['required', 'string', 'max:1000'],
            'banner' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
            'remove_banner' => ['boolean'],
            'discount_type' => ['required', 'string', 'in:none,percent,fixed'],
            // Capped at 100000 to fit the decimal(8,2) column; the percent
            // ceiling (≤ 100) is enforced in withValidator() below.
            'discount_value' => ['nullable', 'numeric', 'min:0', 'max:100000', 'required_if:discount_type,percent,fixed'],
            'starts_at' => ['required', 'date'],
            'ends_at' => ['required', 'date', 'after:starts_at'],
            'active' => ['boolean'],
            'email_enabled' => ['boolean'],
        ];
    }

    /**
     * The percent discount can never exceed 100 — anything higher would
     * make the storefront pay the customer.
     */
    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            $value = $this->input('discount_value');

            if ($this->input('discount_type') === 'percent'
                && is_numeric($value)
                && (float) $value > 100
            ) {
                $validator->errors()->add('discount_value', 'A percentage discount cannot be more than 100.');
            }
        });
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'discount_value.required_if' => 'Enter the discount amount for the selected discount type.',
            'ends_at.after' => 'The end must be after the start.',
        ];
    }
}
