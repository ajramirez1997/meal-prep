<?php

namespace App\Enums;

enum MealSelection: string
{
    case Lunch = 'lunch';
    case Dinner = 'dinner';
    case Both = 'both';

    public function label(): string
    {
        return match ($this) {
            self::Lunch => 'Lunch',
            self::Dinner => 'Dinner',
            self::Both => 'Lunch & Dinner',
        };
    }
}
