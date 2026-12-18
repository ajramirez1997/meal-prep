<?php

namespace App\Enums;

enum DeliveryStatus: string
{
    case Pending = 'pending';
    case Preparing = 'preparing';
    case OutForDelivery = 'out_for_delivery';
    case Delivered = 'delivered';
    case Skipped = 'skipped';
    case Cancelled = 'cancelled';

    public function label(): string
    {
        return match ($this) {
            self::Pending => 'Pending',
            self::Preparing => 'Preparing',
            self::OutForDelivery => 'Out for delivery',
            self::Delivered => 'Delivered',
            self::Skipped => 'Skipped',
            self::Cancelled => 'Cancelled',
        };
    }
}
