<?php

namespace App\Models;

use Database\Factories\DeliveryAreaFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string|null $storefront
 * @property string $name
 * @property string|null $province
 * @property numeric $fee
 * @property int $sort_order
 * @property bool $active
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
#[Fillable(['storefront', 'name', 'province', 'fee', 'sort_order', 'active'])]
class DeliveryArea extends Model
{
    /** @use HasFactory<DeliveryAreaFactory> */
    use HasFactory;

    protected function casts(): array
    {
        return [
            'fee' => 'decimal:2',
            'active' => 'boolean',
        ];
    }

    /**
     * Areas offered to a storefront (null storefront = shared by all).
     *
     * @param  Builder<self>  $query
     */
    public function scopeForStorefront(Builder $query, string $storefront): void
    {
        $query->where('active', true)
            ->where(fn (Builder $q) => $q->whereNull('storefront')->orWhere('storefront', $storefront))
            ->orderBy('sort_order');
    }
}
