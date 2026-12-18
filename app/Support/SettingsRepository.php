<?php

namespace App\Support;

use App\Models\Setting;
use Illuminate\Database\Eloquent\Builder;

/**
 * Typed, cached reader for the settings table.
 *
 * Every row stores its value as a JSON array. Single-value settings (e.g.
 * "cutoff_time" => ["17:00"]) are unwrapped to that scalar; true list
 * settings keep their array shape even when they hold one element. A
 * storefront-specific row always wins over the global (null storefront)
 * row with the same key.
 *
 * Reads are cached on the instance so a calculation never re-queries the
 * same key. Call flush() after changing settings mid-request.
 *
 * @phpstan-type KnownSettingValues array{
 *     cutoff_time: string,
 *     closed_weekdays: list<int>,
 *     outside_zone_fee: float,
 *     subscription_day_options: list<int>,
 *     delivery_window_options: list<string>
 * }
 */
final class SettingsRepository
{
    /**
     * Keys whose value is a genuine list and must never be unwrapped.
     */
    private const LIST_KEYS = [
        'closed_weekdays',
        'subscription_day_options',
        'delivery_window_options',
    ];

    /**
     * Cache of resolved rows, one entry per key/storefront pair.
     *
     * @var array<string, array{found: bool, value: mixed}>
     */
    private array $cache = [];

    /**
     * The value for a key: the storefront-specific row when one exists,
     * otherwise the global row. Returns $default when neither exists.
     */
    public function get(string $key, ?string $storefront = null, mixed $default = null): mixed
    {
        $cacheKey = $key.'|'.($storefront ?? 'global');

        if (! isset($this->cache[$cacheKey])) {
            $value = $this->fetch($key, $storefront);

            $this->cache[$cacheKey] = [
                'found' => $value !== null,
                'value' => $this->normalize($key, $value),
            ];
        }

        $cached = $this->cache[$cacheKey];

        return $cached['found'] ? $cached['value'] : $default;
    }

    /**
     * A setting forced to string, e.g. "cutoff_time" => "17:00".
     */
    public function string(string $key, ?string $storefront = null, ?string $default = null): ?string
    {
        $value = $this->get($key, $storefront);

        return is_string($value) ? $value : $default;
    }

    /**
     * Drop the cached reads, e.g. after an admin edits a setting.
     */
    public function flush(): void
    {
        $this->cache = [];
    }

    /**
     * Fetch the storefront-specific and global rows for a key in one query.
     */
    private function fetch(string $key, ?string $storefront): mixed
    {
        $query = Setting::query()->where('key', $key);

        if ($storefront === null) {
            $query->whereNull('storefront');
        } else {
            $query->where(function (Builder $inner) use ($storefront): void {
                $inner->whereNull('storefront')->orWhere('storefront', $storefront);
            });
        }

        $rows = $query->get();

        $specific = $storefront === null ? null : $rows->firstWhere('storefront', $storefront);
        $row = $specific ?? $rows->firstWhere('storefront', null);

        return $row?->value;
    }

    /**
     * Unwrap a one-element array to its scalar, except for list keys.
     */
    private function normalize(string $key, mixed $value): mixed
    {
        if (is_array($value) && count($value) === 1 && ! in_array($key, self::LIST_KEYS, true)) {
            return array_values($value)[0];
        }

        return $value;
    }
}
