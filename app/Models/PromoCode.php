<?php

namespace App\Models;

use Database\Factories\PromoCodeFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $code
 * @property string|null $description
 * @property string $discount_type
 * @property numeric $discount_value
 * @property numeric $min_order_total
 * @property Carbon|null $starts_at
 * @property Carbon|null $ends_at
 * @property int|null $max_uses
 * @property int $max_uses_per_user
 * @property list<string>|null $storefronts
 * @property bool $active
 * @property int $used_count
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
#[Fillable([
    'code', 'description', 'discount_type', 'discount_value', 'min_order_total',
    'starts_at', 'ends_at', 'max_uses', 'max_uses_per_user', 'storefronts', 'active', 'used_count',
])]
class PromoCode extends Model
{
    /** @use HasFactory<PromoCodeFactory> */
    use HasFactory;

    protected function casts(): array
    {
        return [
            'discount_value' => 'decimal:2',
            'min_order_total' => 'decimal:2',
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
            'storefronts' => 'array',
            'active' => 'boolean',
        ];
    }

    /**
     * Codes currently redeemable, optionally scoped to a storefront.
     *
     * @param  Builder<self>  $query
     */
    public function scopeRedeemable(Builder $query, ?string $storefront = null): void
    {
        $now = now();

        $query->where('active', true)
            ->where(fn (Builder $q) => $q->whereNull('starts_at')->orWhere('starts_at', '<=', $now))
            ->where(fn (Builder $q) => $q->whereNull('ends_at')->orWhere('ends_at', '>=', $now))
            ->where(
                fn (Builder $q) => $q->whereNull('max_uses')->orWhereColumn('used_count', '<', 'max_uses'),
            )
            ->when($storefront !== null, fn (Builder $q) => $q->where(
                fn (Builder $inner) => $inner->whereNull('storefronts')->orWhereJsonContains('storefronts', $storefront),
            ));
    }
}
