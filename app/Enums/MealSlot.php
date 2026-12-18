<?php

namespace App\Enums;

enum MealSlot: string
{
    case Lunch = 'lunch';
    case Dinner = 'dinner';

    /**
     * The meal slots covered by an order's meal selection.
     *
     * @return list<self>
     */
    public static function slotsFor(MealSelection $selection): array
    {
        return match ($selection) {
            MealSelection::Lunch => [self::Lunch],
            MealSelection::Dinner => [self::Dinner],
            MealSelection::Both => [self::Lunch, self::Dinner],
        };
    }

    public function label(): string
    {
        return match ($this) {
            self::Lunch => 'Lunch',
            self::Dinner => 'Dinner',
        };
    }
}
