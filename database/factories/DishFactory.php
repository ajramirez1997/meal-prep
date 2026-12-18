<?php

namespace Database\Factories;

use App\Models\Category;
use App\Models\Dish;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Dish>
 */
class DishFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $name = ucfirst(fake()->unique()->word()).' '.ucfirst(fake()->word());

        // Keep calories roughly consistent with macros (4/4/9 kcal per gram).
        $protein = fake()->randomFloat(1, 10, 45);
        $carbs = fake()->randomFloat(1, 20, 70);
        $fat = fake()->randomFloat(1, 5, 30);
        $calories = (int) round($protein * 4 + $carbs * 4 + $fat * 9);

        return [
            'category_id' => Category::factory(),
            'name' => $name,
            'slug' => Str::slug($name),
            'description' => fake()->sentence(12),
            'ingredients' => fake()->words(6, true),
            'serving_size' => fake()->randomElement(['250g', '300g', '350g', '1 bowl']),
            'price' => fake()->randomFloat(2, 120, 420),
            'calories' => max(150, $calories),
            'protein' => $protein,
            'carbs' => $carbs,
            'fat' => $fat,
            'fiber' => fake()->randomFloat(1, 1, 8),
            'allergens' => fake()->randomElements(['eggs', 'milk', 'fish', 'shellfish', 'peanuts', 'soy', 'wheat'], random_int(0, 3)),
            'diet_tags' => fake()->randomElements(['high-protein', 'low-carb', 'spicy', 'comfort'], random_int(0, 2)),
            'available_for' => null,
            'featured' => false,
            'featured_sort' => null,
            'active' => true,
            'archived_at' => null,
            'popularity_score' => 0,
        ];
    }

    /**
     * A dish with explicit macros; calories stay consistent (4/4/9 kcal per gram).
     */
    public function withMacros(float $protein, float $carbs, float $fat): static
    {
        return $this->state(fn (array $attributes) => [
            'protein' => $protein,
            'carbs' => $carbs,
            'fat' => $fat,
            'calories' => (int) round($protein * 4 + $carbs * 4 + $fat * 9),
        ]);
    }

    /**
     * An inactive dish that never shows publicly.
     */
    public function inactive(): static
    {
        return $this->state(fn (array $attributes) => [
            'active' => false,
        ]);
    }

    /**
     * An archived dish kept for order history, never shown or ordered again.
     */
    public function archived(): static
    {
        return $this->state(fn (array $attributes) => [
            'active' => false,
            'archived_at' => now(),
        ]);
    }

    /**
     * A featured dish for best-seller slots.
     */
    public function featured(int $sort = 1): static
    {
        return $this->state(fn (array $attributes) => [
            'featured' => true,
            'featured_sort' => $sort,
        ]);
    }

    /**
     * Available only for the given meal slots, e.g. ['lunch'].
     *
     * @param  list<string>  $meals
     */
    public function forMeals(array $meals): static
    {
        return $this->state(fn (array $attributes) => [
            'available_for' => $meals,
        ]);
    }
}
