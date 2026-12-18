<?php

namespace App\Http\Controllers;

use App\Models\Category;
use App\Models\Dish;
use App\Support\Site;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Renders the storefront Menu/Plans catalog and the per-dish detail pages.
 * One controller serves /onyx, /leaf and /sunny; the Site resolved by the
 * "site" middleware drives every prop. Filters arrive as query params and
 * are echoed back in the "filters" prop, so the menu page can refresh only
 * the "dishes" prop through Inertia partial reloads.
 *
 * @phpstan-type MenuFilters array{q: string|null, category: string|null, meal: string|null, calorie_min: int|null, calorie_max: int|null, protein_min: int|null, price_min: float|null, price_max: float|null, diet: list<string>, allergens_exclude: list<string>, sort: string}
 */
class SiteMenuController extends Controller
{
    /**
     * Allowed sort keys; anything else falls back to popularity.
     *
     * @var list<string>
     */
    private const SORTS = ['popularity', 'price_asc', 'price_desc', 'calories', 'protein'];

    /**
     * Meal slots accepted by the meal filter.
     *
     * @var list<string>
     */
    private const MEALS = ['lunch', 'dinner'];

    /**
     * Diet tags accepted by the diet filter.
     *
     * @var list<string>
     */
    private const DIET_TAGS = ['vegetarian', 'high-protein', 'low-carb', 'spicy', 'comfort'];

    /**
     * Allergens accepted by the exclude filter.
     *
     * @var list<string>
     */
    private const ALLERGENS = ['eggs', 'milk', 'fish', 'shellfish', 'peanuts', 'soy', 'wheat', 'tree nuts'];

    /**
     * Upper clamp for calorie filters.
     */
    private const MAX_CALORIES = 10000;

    /**
     * Upper clamp for protein filters.
     */
    private const MAX_PROTEIN = 500;

    /**
     * Upper clamp for price filters.
     */
    private const MAX_PRICE = 100000.0;

    public function index(Request $request): Response
    {
        $site = Site::current();

        abort_if($site === null, 404);

        $filters = $this->filters($request);
        $query = Dish::query()->active()->with('category');

        $this->applyFilters($query, $filters);
        $this->applySort($query, $filters['sort']);

        return Inertia::render('site/menu-plans', [
            'dishes' => $this->dishes($query->get()),
            'categories' => $this->categories(),
            'filters' => $filters,
        ]);
    }

    public function show(string $slug): Response
    {
        $site = Site::current();

        abort_if($site === null, 404);

        $dish = Dish::query()
            ->active()
            ->with('category')
            ->where('slug', $slug)
            ->first();

        abort_if($dish === null, 404);

        return Inertia::render('site/dish', [
            'dish' => $this->dish($dish),
            'related' => $this->related($dish),
        ]);
    }

    /**
     * Lightweight JSON count for the filter panel's "Show X dishes" footer:
     * the same filters as index(), but only the number comes back.
     */
    public function count(Request $request): JsonResponse
    {
        abort_if(Site::current() === null, 404);

        $filters = $this->filters($request);
        $query = Dish::query()->active();

        $this->applyFilters($query, $filters);

        return response()->json(['count' => $query->count()]);
    }

    /**
     * Normalizes the query params into the filter shape echoed back to the
     * page. Unknown values are dropped, numbers are clamped — a bad param
     * never errors, it just filters less.
     *
     * @return MenuFilters
     */
    private function filters(Request $request): array
    {
        $q = $request->query('q');
        $category = $request->query('category');
        $meal = $request->query('meal');
        $sort = $request->query('sort');
        $trimmedQ = is_string($q) ? trim($q) : '';

        return [
            'q' => $trimmedQ === '' ? null : Str::limit($trimmedQ, 100, ''),
            'category' => is_string($category) && $category !== '' ? $category : null,
            'meal' => is_string($meal) && in_array($meal, self::MEALS, true) ? $meal : null,
            'calorie_min' => $this->intFilter($request, 'calorie_min', self::MAX_CALORIES),
            'calorie_max' => $this->intFilter($request, 'calorie_max', self::MAX_CALORIES),
            'protein_min' => $this->intFilter($request, 'protein_min', self::MAX_PROTEIN),
            'price_min' => $this->floatFilter($request, 'price_min', self::MAX_PRICE),
            'price_max' => $this->floatFilter($request, 'price_max', self::MAX_PRICE),
            'diet' => $this->listFilter($request, 'diet', self::DIET_TAGS),
            'allergens_exclude' => $this->listFilter($request, 'allergens_exclude', self::ALLERGENS),
            'sort' => is_string($sort) && in_array($sort, self::SORTS, true) ? $sort : 'popularity',
        ];
    }

    /**
     * Applies the normalized filters to the active-dish query.
     *
     * @param  Builder<Dish>  $query
     * @param  MenuFilters  $filters
     */
    private function applyFilters(Builder $query, array $filters): void
    {
        if ($filters['q'] !== null) {
            // Plain parameterized LIKE: the value is safely bound, so user
            // input can never break the query; typed "%"/"_" simply act as
            // the LIKE wildcards they are on both MySQL and SQLite.
            $like = '%'.$filters['q'].'%';

            $query->where(function (Builder $inner) use ($like): void {
                $inner->where('name', 'like', $like)
                    ->orWhere('description', 'like', $like)
                    ->orWhere('ingredients', 'like', $like);
            });
        }

        if ($filters['category'] !== null) {
            $query->whereHas('category', function (Builder $categories) use ($filters): void {
                $categories->where('slug', $filters['category']);
            });
        }

        if ($filters['meal'] !== null) {
            $query->availableFor($filters['meal']);
        }

        if ($filters['calorie_min'] !== null) {
            $query->where('calories', '>=', $filters['calorie_min']);
        }

        if ($filters['calorie_max'] !== null) {
            $query->where('calories', '<=', $filters['calorie_max']);
        }

        if ($filters['protein_min'] !== null) {
            $query->where('protein', '>=', $filters['protein_min']);
        }

        if ($filters['price_min'] !== null) {
            $query->where('price', '>=', $filters['price_min']);
        }

        if ($filters['price_max'] !== null) {
            $query->where('price', '<=', $filters['price_max']);
        }

        // A dish matches the diet filter when it carries at least one of the
        // selected tags.
        if ($filters['diet'] !== []) {
            $query->where(function (Builder $inner) use ($filters): void {
                foreach ($filters['diet'] as $tag) {
                    $inner->orWhere(function (Builder $match) use ($tag): void {
                        $match->whereJsonContains('diet_tags', $tag);
                    });
                }
            });
        }

        // Exclude dishes whose allergens intersect the list. Dishes with no
        // allergens at all (null JSON) are always safe and stay included.
        foreach ($filters['allergens_exclude'] as $allergen) {
            $query->where(function (Builder $inner) use ($allergen): void {
                $inner->whereNull('allergens')
                    ->orWhereJsonDoesntContain('allergens', $allergen);
            });
        }
    }

    /**
     * Applies the allowlisted sort with a deterministic tie-break.
     *
     * @param  Builder<Dish>  $query
     */
    private function applySort(Builder $query, string $sort): void
    {
        match ($sort) {
            'price_asc' => $query->orderBy('price'),
            'price_desc' => $query->orderByDesc('price'),
            'calories' => $query->orderBy('calories'),
            'protein' => $query->orderByDesc('protein'),
            default => $query->orderByDesc('popularity_score'),
        };

        $query->orderBy('name');
    }

    /**
     * A clamped non-negative integer filter, null when the param is absent
     * or not numeric.
     */
    private function intFilter(Request $request, string $key, int $max): ?int
    {
        $raw = $request->input($key);

        if (! is_numeric($raw)) {
            return null;
        }

        return max(0, min($max, (int) $raw));
    }

    /**
     * A clamped non-negative float filter, null when the param is absent
     * or not numeric.
     */
    private function floatFilter(Request $request, string $key, float $max): ?float
    {
        $raw = $request->input($key);

        if (! is_numeric($raw)) {
            return null;
        }

        return max(0.0, min($max, (float) $raw));
    }

    /**
     * The string values sent under a key (single or array), limited to the
     * allowlist and de-duplicated.
     *
     * @param  list<string>  $allowlist
     * @return list<string>
     */
    private function listFilter(Request $request, string $key, array $allowlist): array
    {
        $selected = [];

        foreach (Arr::wrap($request->input($key)) as $value) {
            if (is_string($value) && in_array($value, $allowlist, true)) {
                $selected[] = $value;
            }
        }

        return array_values(array_unique($selected));
    }

    /**
     * Maps dishes onto the lean shape the menu page renders.
     *
     * @param  Collection<int, Dish>  $dishes
     * @return list<array<string, mixed>>
     */
    private function dishes(Collection $dishes): array
    {
        $mapped = [];

        foreach ($dishes as $dish) {
            $mapped[] = [
                'id' => $dish->id,
                'name' => $dish->name,
                'slug' => $dish->slug,
                'description' => $dish->description,
                'price' => $this->price($dish),
                'calories' => $dish->calories,
                'protein' => (float) $dish->protein,
                'carbs' => (float) $dish->carbs,
                'fat' => (float) $dish->fat,
                'fiber' => (float) $dish->fiber,
                'allergens' => $dish->allergens ?? [],
                'diet_tags' => $dish->diet_tags ?? [],
                'image_path' => $this->imageUrl($dish->image_path),
                'category' => $dish->category?->name,
                'available_for' => $dish->available_for ?? ['lunch', 'dinner'],
            ];
        }

        return $mapped;
    }

    /**
     * The full detail shape for one dish.
     *
     * @return array<string, mixed>
     */
    private function dish(Dish $dish): array
    {
        return [
            'id' => $dish->id,
            'name' => $dish->name,
            'slug' => $dish->slug,
            'description' => $dish->description,
            'ingredients' => $this->ingredients($dish->ingredients),
            'serving_size' => $dish->serving_size,
            'price' => $this->price($dish),
            'calories' => $dish->calories,
            'protein' => (float) $dish->protein,
            'carbs' => (float) $dish->carbs,
            'fat' => (float) $dish->fat,
            'fiber' => (float) $dish->fiber,
            'allergens' => $dish->allergens ?? [],
            'diet_tags' => $dish->diet_tags ?? [],
            'image_path' => $this->imageUrl($dish->image_path),
            'category' => $dish->category?->name,
            'available_for' => $dish->available_for ?? ['lunch', 'dinner'],
        ];
    }

    /**
     * Up to four popular active dishes from the same category, excluding
     * the dish itself.
     *
     * @return list<array<string, mixed>>
     */
    private function related(Dish $dish): array
    {
        $related = Dish::query()
            ->active()
            ->where('category_id', $dish->category_id)
            ->whereKeyNot($dish->getKey())
            ->orderByDesc('popularity_score')
            ->orderBy('name')
            ->take(4)
            ->get();

        $mapped = [];

        foreach ($related as $other) {
            $mapped[] = [
                'id' => $other->id,
                'name' => $other->name,
                'slug' => $other->slug,
                'description' => Str::limit($other->description, 110),
                'price' => $this->price($other),
                'calories' => $other->calories,
                'protein' => (float) $other->protein,
                'image_path' => $this->imageUrl($other->image_path),
            ];
        }

        return $mapped;
    }

    /**
     * Categories that hold at least one active dish, for the filter UI.
     *
     * @return list<array{id: int, name: string, slug: string}>
     */
    private function categories(): array
    {
        $mapped = [];

        $categories = Category::query()
            ->whereHas('dishes', function (Builder $query): void {
                $query->active();
            })
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get(['id', 'name', 'slug']);

        foreach ($categories as $category) {
            $mapped[] = [
                'id' => $category->id,
                'name' => $category->name,
                'slug' => $category->slug,
            ];
        }

        return $mapped;
    }

    /**
     * Splits the comma-separated ingredients string into a clean list.
     *
     * @return list<string>
     */
    private function ingredients(string $ingredients): array
    {
        $trimmed = array_map(trim(...), explode(',', $ingredients));

        return array_values(array_filter(
            $trimmed,
            static fn (string $part): bool => $part !== '',
        ));
    }

    /**
     * Formatted for display: two decimals with a peso prefix.
     */
    private function price(Dish $dish): string
    {
        return '₱'.number_format((float) $dish->price, 2);
    }

    /**
     * Public storage URL for a dish photo, null when there is none.
     */
    private function imageUrl(?string $imagePath): ?string
    {
        return $imagePath === null ? null : Storage::disk('public')->url($imagePath);
    }
}
