<?php

namespace App\Actions\Fortify;

use App\Concerns\PasswordValidationRules;
use App\Concerns\ProfileValidationRules;
use App\Models\User;
use Illuminate\Support\Facades\Validator;
use Laravel\Fortify\Contracts\CreatesNewUsers;

class CreateNewUser implements CreatesNewUsers
{
    use PasswordValidationRules, ProfileValidationRules;

    /**
     * Validate and create a newly registered customer.
     *
     * Sign-up can never create an admin: the role is not accepted here and
     * admins are only created with the app:create-admin command.
     *
     * @param  array<string, mixed>  $input
     */
    public function create(array $input): User
    {
        Validator::make($input, [
            ...$this->profileRules(),
            'password' => $this->passwordRules(),
            // Data Privacy Act of 2012: consent must be explicit and recorded.
            'terms' => ['required', 'accepted'],
            'marketing_opt_in' => ['sometimes', 'boolean'],
        ])->validate();

        return User::create([
            'name' => $input['name'],
            'email' => $input['email'],
            'password' => $input['password'],
            'role' => 'customer',
            'terms_accepted_at' => now(),
            'marketing_opt_in_at' => ($input['marketing_opt_in'] ?? false) ? now() : null,
        ]);
    }
}
