<?php

namespace App\Models;

use App\Enums\DeliveryStatus;
use App\Enums\MealSlot;
use Database\Factories\DeliveryFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $order_id
 * @property Carbon|string $delivery_date
 * @property MealSlot $meal
 * @property DeliveryStatus $status
 * @property bool $skip_credit
 * @property string|null $tracking_link
 * @property Carbon|null $delivered_at
 * @property string|null $notes
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
#[Fillable(['order_id', 'delivery_date', 'meal', 'status', 'skip_credit', 'tracking_link', 'delivered_at', 'notes'])]
class Delivery extends Model
{
    /** @use HasFactory<DeliveryFactory> */
    use HasFactory;

    protected function casts(): array
    {
        return [
            'delivery_date' => 'date',
            'meal' => MealSlot::class,
            'status' => DeliveryStatus::class,
            'skip_credit' => 'boolean',
            'delivered_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Order, $this>
     */
    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    /**
     * @return HasMany<DeliveryItem, $this>
     */
    public function items(): HasMany
    {
        return $this->hasMany(DeliveryItem::class);
    }

    /**
     * Deliveries happening on a given date.
     *
     * @param  Builder<self>  $query
     */
    public function scopeOnDate(Builder $query, Carbon|string $date): void
    {
        $query->whereDate('delivery_date', $date);
    }

    /**
     * Today's deliveries across all storefronts.
     *
     * @param  Builder<self>  $query
     */
    public function scopeToday(Builder $query): void
    {
        $query->onDate(now('Asia/Manila')->toDateString());
    }
}
