<?php

namespace App\Services\Ordering;

/**
 * The outcome of checking a promo code against an order's context.
 * $reason is a customer-facing message when $valid is false.
 */
final readonly class ValidationResult
{
    public function __construct(
        public bool $valid,
        public ?string $reason,
    ) {}

    public static function pass(): self
    {
        return new self(true, null);
    }

    public static function fail(string $reason): self
    {
        return new self(false, $reason);
    }
}
