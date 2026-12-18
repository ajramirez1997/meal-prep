<?php

namespace App\Models;

use App\Enums\MealSelection;
use App\Enums\OrderMode;
use App\Enums\OrderStatus;
use App\Enums\OrderType;
use App\Enums\Storefront;
use Database\Factories\OrderFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $order_number
 * @property int $user_id
 * @property Storefront $storefront
 * @property OrderType $type
 * @property OrderMode|null $mode
 * @property OrderStatus $status
 * @property MealSelection $meals
 * @property int $days
 * @property Carbon|string $start_date
 * @property Carbon|string $end_date
 * @property int|null $calorie_tier_id
 * @property int|null $promo_code_id
 * @property int|null $delivery_area_id
 * @property string $contact_name
 * @property string $phone
 * @property string $address
 * @property string|null $landmark
 * @property string|null $delivery_window
 * @property string|null $notes
 * @property string|null $allergies
 * @property numeric $subtotal
 * @property numeric $delivery_fee
 * @property numeric $discount
 * @property numeric $total
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
#[Fillable([
    'order_number', 'user_id', 'storefront', 'type', 'mode', 'status', 'meals', 'days',
    'start_date', 'end_date', 'calorie_tier_id', 'promo_code_id', 'delivery_area_id',
    'contact_name', 'phone', 'address', 'landmark', 'delivery_window', 'notes', 'allergies',
    'subtotal', 'delivery_fee', 'discount', 'total', 'created_at',
])]
class Order extends Model
{
    /** @use HasFactory<OrderFactory> */
    use HasFactory;

    protected function casts(): array
    {
        return [
            'storefront' => Storefront::class,
            'type' => OrderType::class,
            'mode' => OrderMode::class,
            'status' => OrderStatus::class,
            'meals' => MealSelection::class,
            'start_date' => 'date',
            'end_date' => 'date',
            'subtotal' => 'decimal:2',
            'delivery_fee' => 'decimal:2',
            'discount' => 'decimal:2',
            'total' => 'decimal:2',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return BelongsTo<CalorieTier, $this>
     */
    public function calorieTier(): BelongsTo
    {
        return $this->belongsTo(CalorieTier::class);
    }

    /**
     * @return BelongsTo<PromoCode, $this>
     */
    public function promoCode(): BelongsTo
    {
        return $this->belongsTo(PromoCode::class);
    }

    /**
     * @return BelongsTo<DeliveryArea, $this>
     */
    public function deliveryArea(): BelongsTo
    {
        return $this->belongsTo(DeliveryArea::class);
    }

    /**
     * @return HasMany<Delivery, $this>
     */
    public function deliveries(): HasMany
    {
        return $this->hasMany(Delivery::class)->orderBy('delivery_date')->orderBy('meal');
    }

    /**
     * @return HasMany<Payment, $this>
     */
    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }

    /**
     * @return HasMany<OrderStatusLog, $this>
     */
    public function statusLogs(): HasMany
    {
        return $this->hasMany(OrderStatusLog::class)->orderBy('created_at');
    }

    /**
     * Total delivery slots expected: one per day per meal.
     */
    public function expectedDeliveryCount(): int
    {
        $slots = match ($this->meals) {
            MealSelection::Both => 2,
            default => 1,
        };

        return $this->days * $slots;
    }

    /**
     * Count of deliveries that count towards progress (not skipped or cancelled).
     */
    public function completedDeliveryCount(): int
    {
        return $this->deliveries()
            ->whereIn('status', ['preparing', 'out_for_delivery', 'delivered'])
            ->count();
    }

    /**
     * @param  Builder<self>  $query
     */
    public function scopeForStorefront(Builder $query, Storefront $storefront): void
    {
        $query->where('storefront', $storefront);
    }
}
