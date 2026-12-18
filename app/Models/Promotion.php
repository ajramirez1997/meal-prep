<?php

namespace App\Models;

use Database\Factories\PromotionFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $title
 * @property string $description
 * @property string|null $banner_path
 * @property string $discount_type
 * @property numeric|null $discount_value
 * @property Carbon $starts_at
 * @property Carbon $ends_at
 * @property list<string>|null $storefronts
 * @property bool $active
 * @property bool $email_enabled
 * @property Carbon|null $email_queued_at
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
#[Fillable([
    'title', 'description', 'banner_path', 'discount_type', 'discount_value',
    'starts_at', 'ends_at', 'storefronts', 'active', 'email_enabled', 'email_queued_at',
])]
class Promotion extends Model
{
    /** @use HasFactory<PromotionFactory> */
    use HasFactory;

    protected function casts(): array
    {
        return [
            'discount_value' => 'decimal:2',
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
            'storefronts' => 'array',
            'active' => 'boolean',
            'email_enabled' => 'boolean',
            'email_queued_at' => 'datetime',
        ];
    }

    /**
     * Promotions currently running, optionally scoped to a storefront.
     *
     * @param  Builder<self>  $query
     */
    public function scopeRunning(Builder $query, ?string $storefront = null): void
    {
        $query->where('active', true)
            ->where('starts_at', '<=', now())
            ->where('ends_at', '>=', now())
            ->when($storefront !== null, fn (Builder $q) => $q->where(
                fn (Builder $inner) => $inner->whereNull('storefronts')->orWhereJsonContains('storefronts', $storefront),
            ))
            ->orderByDesc('starts_at');
    }

    /**
     * @return HasMany<PromotionEmailSend, $this>
     */
    public function emailSends(): HasMany
    {
        return $this->hasMany(PromotionEmailSend::class);
    }
}
