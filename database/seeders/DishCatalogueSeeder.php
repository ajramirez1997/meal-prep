<?php

namespace Database\Seeders;

use App\Models\CalorieTier;
use App\Models\Category;
use App\Models\Dish;
use Illuminate\Database\Seeder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Seeds the demo dish catalogue from database/data/demo-dishes.php and the
 * calorie tiers for the plan-based storefronts (Leaf & Measure, Sunny Crate).
 */
class DishCatalogueSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        /**
         * @var array{categories: list<string>, dishes: list<array<string, mixed>>} $catalogue
         */
        $catalogue = require database_path('data/demo-dishes.php');

        /**
         * @var Collection<string, Category> $categories
         */
        $categories = collect($catalogue['categories'])
            ->mapWithKeys(fn (string $name, int $index): array => [
                $name => Category::create([
                    'name' => $name,
                    'slug' => Str::slug($name),
                    'sort_order' => $index,
                ]),
            ]);

        foreach ($catalogue['dishes'] as $dish) {
            $slug = Str::slug($dish['name']);
            $imagePath = Storage::disk('public')->exists("dishes/{$slug}.jpg")
                ? "dishes/{$slug}.jpg"
                : null;

            Dish::create([
                'category_id' => $categories[$dish['category']]->id,
                'name' => $dish['name'],
                'slug' => $slug,
                'description' => $dish['description'],
                'ingredients' => $dish['ingredients'],
                'serving_size' => $dish['serving_size'],
                'price' => $dish['price'],
                // Calories derived from macros (4 kcal/g protein and carbs, 9 kcal/g fat).
                'calories' => (int) round($dish['protein'] * 4 + $dish['carbs'] * 4 + $dish['fat'] * 9),
                'protein' => $dish['protein'],
                'carbs' => $dish['carbs'],
                'fat' => $dish['fat'],
                'fiber' => $dish['fiber'],
                'allergens' => $dish['allergens'],
                'diet_tags' => $dish['diet_tags'],
                'image_path' => $imagePath,
                'available_for' => $dish['available_for'],
                'featured' => $dish['featured'] !== null,
                'featured_sort' => $dish['featured'],
                'active' => $dish['active'],
                'archived_at' => null,
            ]);
        }

        $this->seedCalorieTiers();
    }

    /**
     * Calorie targets for plan orders. Admin-editable later (Phase 4).
     */
    private function seedCalorieTiers(): void
    {
        $tiers = [
            ['meals' => 'lunch', 'label' => 'Light Lunch', 'calories' => 400, 'protein_target' => 25],
            ['meals' => 'lunch', 'label' => 'Standard Lunch', 'calories' => 500, 'protein_target' => 30],
            ['meals' => 'lunch', 'label' => 'Hearty Lunch', 'calories' => 700, 'protein_target' => 40],
            ['meals' => 'dinner', 'label' => 'Light Dinner', 'calories' => 400, 'protein_target' => 25],
            ['meals' => 'dinner', 'label' => 'Standard Dinner', 'calories' => 500, 'protein_target' => 30],
            ['meals' => 'dinner', 'label' => 'Hearty Dinner', 'calories' => 700, 'protein_target' => 40],
            ['meals' => 'both', 'label' => 'Light Day (800 kcal)', 'calories' => 800, 'protein_target' => 50],
            ['meals' => 'both', 'label' => 'Standard Day (1000 kcal)', 'calories' => 1000, 'protein_target' => 65],
            ['meals' => 'both', 'label' => 'Full Day (1400 kcal)', 'calories' => 1400, 'protein_target' => 90],
        ];

        foreach ($tiers as $index => $tier) {
            CalorieTier::create($tier + ['sort_order' => $index, 'active' => true]);
        }
    }
}
