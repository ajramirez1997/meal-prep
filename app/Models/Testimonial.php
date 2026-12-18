<?php

namespace App\Models;

use Database\Factories\TestimonialFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $name
 * @property string|null $location
 * @property string $quote
 * @property int $rating
 * @property string|null $storefront
 * @property bool $is_sample
 * @property int $sort_order
 * @property bool $active
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
#[Fillable(['name', 'location', 'quote', 'rating', 'storefront', 'is_sample', 'sort_order', 'active'])]
class Testimonial extends Model
{
    /** @use HasFactory<TestimonialFactory> */
    use HasFactory;

    protected function casts(): array
    {
        return [
            'is_sample' => 'boolean',
            'active' => 'boolean',
        ];
    }

    /**
     * Testimonials shown on a storefront (null storefront = shown everywhere).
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
