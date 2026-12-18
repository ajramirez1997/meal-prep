<?php

namespace App\Enums;

enum Storefront: string
{
    case Onyx = 'onyx';
    case Leaf = 'leaf';
    case Sunny = 'sunny';

    /**
     * All storefront keys, e.g. for validation.
     *
     * @return list<string>
     */
    public static function keys(): array
    {
        return array_column(self::cases(), 'value');
    }

    public function label(): string
    {
        return match ($this) {
            self::Onyx => 'Onyx Table',
            self::Leaf => 'Leaf & Measure',
            self::Sunny => 'Sunny Crate',
        };
    }

    public function path(): string
    {
        return $this->value;
    }
}
