<?php

namespace App\Models;

use Database\Factories\DishFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int|null $category_id
 * @property string $name
 * @property string $slug
 * @property string $description
 * @property string $ingredients
 * @property string $serving_size
 * @property numeric $price
 * @property int $calories
 * @property numeric $protein
 * @property numeric $carbs
 * @property numeric $fat
 * @property numeric $fiber
 * @property list<string>|null $allergens
 * @property list<string>|null $diet_tags
 * @property string|null $image_path
 * @property list<string>|null $available_for
 * @property bool $featured
 * @property int|null $featured_sort
 * @property bool $active
 * @property Carbon|null $archived_at
 * @property int $popularity_score
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
#[Fillable([
    'category_id', 'name', 'slug', 'description', 'ingredients', 'serving_size', 'price',
    'calories', 'protein', 'carbs', 'fat', 'fiber', 'allergens', 'diet_tags', 'image_path',
    'available_for', 'featured', 'featured_sort', 'active', 'archived_at', 'popularity_score',
])]
class Dish extends Model
{
    /** @use HasFactory<DishFactory> */
    use HasFactory;

    protected function casts(): array
    {
        return [
            'price' => 'decimal:2',
            'protein' => 'decimal:1',
            'carbs' => 'decimal:1',
            'fat' => 'decimal:1',
            'fiber' => 'decimal:1',
            'allergens' => 'array',
            'diet_tags' => 'array',
            'available_for' => 'array',
            'featured' => 'boolean',
            'active' => 'boolean',
            'archived_at' => 'datetime',
        ];
    }

    /**
     * Dishes that can be ordered right now.
     *
     * @param  Builder<self>  $query
     */
    public function scopeActive(Builder $query): void
    {
        $query->where('active', true)->whereNull('archived_at');
    }

    /**
     * Featured dishes for best-seller slots, in display order.
     *
     * @param  Builder<self>  $query
     */
    public function scopeFeatured(Builder $query): void
    {
        $query->active()
            ->where('featured', true)
            ->orderBy('featured_sort')
            ->orderBy('popularity_score', 'desc');
    }

    /**
     * Dishes available for a given meal slot.
     *
     * @param  Builder<self>  $query
     */
    public function scopeAvailableFor(Builder $query, string $meal): void
    {
        $query->where(function (Builder $q) use ($meal): void {
            $q->whereJsonContains('available_for', $meal)->orWhereNull('available_for');
        });
    }

    /**
     * Popular dishes by total quantity ordered in paid orders.
     *
     * @param  Builder<self>  $query
     */
    public function scopePopular(Builder $query): void
    {
        $query->active()->orderByDesc('popularity_score');
    }

    /**
     * @return BelongsTo<Category, $this>
     */
    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }
}
