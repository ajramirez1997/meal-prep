<?php

namespace App\Support;

use App\Models\Setting;

/**
 * Typed reader for the settings table. Rows store their value as a JSON
 * array; the canonical scalar for a single-value setting is its first
 * element. Global rows have a null storefront.
 */
final class Settings
{
    /**
     * A single global setting value, e.g. "cutoff_time" => "17:00".
     */
    public static function global(string $key, mixed $default = null): mixed
    {
        $value = Setting::query()
            ->whereNull('storefront')
            ->where('key', $key)
            ->value('value');

        if (is_array($value)) {
            return $value[0] ?? $default;
        }

        return $value ?? $default;
    }

    /**
     * A single global setting forced to string, e.g. "cutoff_time".
     */
    public static function globalString(string $key, ?string $default = null): ?string
    {
        $value = self::global($key);

        return is_string($value) ? $value : $default;
    }

    /**
     * A global setting whose value is a list of scalars, e.g.
     * "delivery_window_options" => ["9:00 AM - 11:00 AM", ...].
     *
     * @return list<string>
     */
    public static function globalList(string $key): array
    {
        $value = Setting::query()
            ->whereNull('storefront')
            ->where('key', $key)
            ->value('value');

        if (! is_array($value)) {
            return [];
        }

        return array_values(array_filter($value, is_string(...)));
    }
}
