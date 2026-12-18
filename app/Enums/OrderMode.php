<?php

namespace App\Enums;

enum OrderMode: string
{
    case Menu = 'menu';
    case Calorie = 'calorie';

    public function label(): string
    {
        return match ($this) {
            self::Menu => 'Pick my own dishes',
            self::Calorie => 'Plan by calories',
        };
    }
}
