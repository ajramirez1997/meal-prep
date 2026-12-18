<?php

namespace App\Services\Ordering;

use App\Models\Order;
use App\Models\PromoCode;
use App\Models\User;

/**
 * Validates promo codes against the order they are applied to. The browser
 * only ever sends the code string; every rule runs here on the server.
 */
final readonly class PromoCodeValidator
{
    /**
     * Check a promo code for the given subtotal, storefront and user.
     *
     * A null or empty storefront means the site is unknown: codes restricted
     * to specific storefronts are rejected, unrestricted codes still pass.
     * The per-user cap is only checked when a user is signed in, and a
     * max_uses_per_user of 0 means unlimited per user.
     */
    public function validate(?PromoCode $promo, float $subtotal, string $storefront, ?User $user = null): ValidationResult
    {
        if ($promo === null) {
            return ValidationResult::fail('Promo code not found.');
        }

        if (! $promo->active) {
            return ValidationResult::fail('This promo code is no longer active.');
        }

        if ($promo->storefronts !== null && ! in_array($storefront, $promo->storefronts, true)) {
            return ValidationResult::fail('This promo code is not available for this site.');
        }

        $now = now('Asia/Manila');

        if ($promo->starts_at !== null && $now->lt($promo->starts_at)) {
            return ValidationResult::fail('This promo code is not active yet.');
        }

        if ($promo->ends_at !== null && $now->gt($promo->ends_at)) {
            return ValidationResult::fail('This promo code has expired.');
        }

        if ($subtotal < (float) $promo->min_order_total) {
            return ValidationResult::fail(sprintf(
                'This promo code requires a minimum order of ₱%s.',
                number_format((float) $promo->min_order_total, 2),
            ));
        }

        if ($promo->max_uses !== null && $promo->used_count >= $promo->max_uses) {
            return ValidationResult::fail('This promo code has reached its usage limit.');
        }

        if ($user !== null
            && $promo->max_uses_per_user > 0
            && $this->timesUsedBy($promo, $user) >= $promo->max_uses_per_user
        ) {
            return ValidationResult::fail('You have already used this promo code the maximum number of times.');
        }

        return ValidationResult::pass();
    }

    /**
     * Record a redemption. Call exactly once, when the order is created.
     */
    public function apply(PromoCode $promo): void
    {
        PromoCode::query()->whereKey($promo->getKey())->increment('used_count');

        $promo->used_count += 1;
    }

    /**
     * How many of the user's orders already reference this promo.
     */
    private function timesUsedBy(PromoCode $promo, User $user): int
    {
        return Order::query()
            ->where('promo_code_id', $promo->getKey())
            ->where('user_id', $user->getKey())
            ->count();
    }
}
