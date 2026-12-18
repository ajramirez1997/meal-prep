<?php

namespace App\Enums;

enum DiscountType: string
{
    case None = 'none';
    case Percent = 'percent';
    case Fixed = 'fixed';

    /**
     * Compute the discount amount for a subtotal in centavo precision.
     */
    public function amountFor(float $subtotal, ?float $value): float
    {
        if ($this === self::None || $value === null) {
            return 0.0;
        }

        return match ($this) {
            self::Percent => round($subtotal * min($value, 100.0) / 100, 2),
            self::Fixed => min(round($value, 2), $subtotal),
        };
    }

    public function label(): string
    {
        return match ($this) {
            self::None => 'No discount',
            self::Percent => 'Percentage',
            self::Fixed => 'Fixed amount',
        };
    }
}
