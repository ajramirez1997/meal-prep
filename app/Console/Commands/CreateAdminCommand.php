<?php

namespace App\Console\Commands;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules\Password;

use function Laravel\Prompts\password;
use function Laravel\Prompts\text;

class CreateAdminCommand extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'app:create-admin
                            {email? : The admin email address}
                            {--name= : The admin display name}
                            {--password= : The admin password (omit to be prompted securely)}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Create an admin account. This is the only way to create admins.';

    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $email = $this->argument('email') ?? text(
            label: 'Admin email address',
            required: true,
            validate: fn (string $value) => filter_var($value, FILTER_VALIDATE_EMAIL) ? null : 'Please enter a valid email address.',
        );

        $name = $this->option('name') ?? text(
            label: 'Admin name',
            default: 'Admin',
            required: true,
        );

        $password = $this->option('password');

        if ($password !== null) {
            if ($password === '' || ! $this->passes(Password::defaults(), $password)) {
                $this->error('The password does not meet the security requirements.');

                return self::FAILURE;
            }
        } else {
            $password = password(
                label: 'Admin password',
                placeholder: 'Minimum requirements apply',
                required: true,
                validate: fn (string $value) => $this->passes(Password::defaults(), $value)
                    ? null
                    : 'The password does not meet the security requirements.',
            );
        }

        if (User::where('email', $email)->exists()) {
            $this->error("A user with the email [{$email}] already exists.");

            return self::FAILURE;
        }

        $user = User::create([
            'name' => $name,
            'email' => $email,
            'password' => Hash::make($password),
            'role' => UserRole::Admin,
            'email_verified_at' => now(),
        ]);

        $this->info("Admin [{$user->name}] <{$user->email}> created successfully.");

        return self::SUCCESS;
    }

    /**
     * Check a value against a validation rule without a full validator round-trip.
     */
    private function passes(Password $rule, string $value): bool
    {
        $errors = validator(['password' => $value], ['password' => $rule])->errors();

        return $errors->isEmpty();
    }
}
