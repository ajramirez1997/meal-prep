<?php

namespace App\Models;

use Database\Factories\CalorieTierFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $meals
 * @property string $label
 * @property int $calories
 * @property int|null $protein_target
 * @property int $sort_order
 * @property bool $active
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
#[Fillable(['meals', 'label', 'calories', 'protein_target', 'sort_order', 'active'])]
class CalorieTier extends Model
{
    /** @use HasFactory<CalorieTierFactory> */
    use HasFactory;

    protected function casts(): array
    {
        return [
            'active' => 'boolean',
        ];
    }

    /**
     * Tiers available for a meal selection (both covers lunch+dinner tiers).
     *
     * @param  Builder<self>  $query
     */
    public function scopeForMeals(Builder $query, string $meals): void
    {
        $query->where('active', true)->where('meals', $meals)->orderBy('sort_order');
    }
}
