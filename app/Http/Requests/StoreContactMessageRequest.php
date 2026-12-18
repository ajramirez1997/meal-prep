<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class StoreContactMessageRequest extends FormRequest
{
    /**
     * Anyone may send a contact message; spam is handled by the honeypot
     * (ContactController) and the contact-form rate limiter.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * The honeypot field "website" is deliberately absent from these rules:
     * real users never see it, and a bot that fills it must receive an
     * ordinary success response instead of a validation error. The
     * controller drops the message silently when it is filled.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'max:190'],
            // Relaxed: digits, spaces, +, - and parentheses, e.g. "+63 (917) 555-0101".
            'phone' => ['nullable', 'string', 'max:32', 'regex:/^[0-9 +\-()]+$/'],
            'message' => ['required', 'string', 'min:10', 'max:500'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'phone.regex' => 'Please enter a valid phone number — digits, spaces, +, - and parentheses only.',
            'message.min' => 'Please tell us a little more (at least 10 characters).',
        ];
    }
}
