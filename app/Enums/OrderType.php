<?php

namespace App\Enums;

enum OrderType: string
{
    case Single = 'single';
    case Subscription = 'subscription';

    public function label(): string
    {
        return match ($this) {
            self::Single => 'Single order',
            self::Subscription => 'Subscription',
        };
    }
}
