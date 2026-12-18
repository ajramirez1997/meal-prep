<?php

namespace App\Models;

use Database\Factories\DeliveryItemFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $delivery_id
 * @property int|null $dish_id
 * @property string $dish_name
 * @property numeric $unit_price
 * @property int $quantity
 * @property int $calories
 * @property numeric $protein
 * @property numeric $carbs
 * @property numeric $fat
 * @property numeric $line_total
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
#[Fillable([
    'delivery_id', 'dish_id', 'dish_name', 'unit_price', 'quantity',
    'calories', 'protein', 'carbs', 'fat', 'line_total',
])]
class DeliveryItem extends Model
{
    /** @use HasFactory<DeliveryItemFactory> */
    use HasFactory;

    protected function casts(): array
    {
        return [
            'unit_price' => 'decimal:2',
            'protein' => 'decimal:1',
            'carbs' => 'decimal:1',
            'fat' => 'decimal:1',
            'line_total' => 'decimal:2',
        ];
    }

    /**
     * @return BelongsTo<Delivery, $this>
     */
    public function delivery(): BelongsTo
    {
        return $this->belongsTo(Delivery::class);
    }

    /**
     * @return BelongsTo<Dish, $this>
     */
    public function dish(): BelongsTo
    {
        return $this->belongsTo(Dish::class);
    }
}
