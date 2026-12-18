<?php

use App\Models\Category;
use App\Models\Dish;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

test('menu page renders only active dishes for a storefront', function () {
    Dish::factory()->create(['name' => 'Active Dish', 'slug' => 'active-dish']);
    Dish::factory()->inactive()->create(['name' => 'Off Dish', 'slug' => 'off-dish']);
    Dish::factory()->archived()->create(['name' => 'Old Dish', 'slug' => 'old-dish']);

    $this->get('/onyx/menu-plans')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('site/menu-plans')
            ->has('site')
            ->where('site.key', 'onyx')
            ->has('dishes', 1)
            ->where('dishes.0.name', 'Active Dish')
            ->has('categories')
            ->has('filters'),
        );
});

test('search narrows dishes by name, description and ingredients', function () {
    Dish::factory()->create([
        'name' => 'Chicken Adobo Bowl',
        'slug' => 'chicken-adobo-bowl',
        'description' => 'Classic Filipino adobo over rice.',
        'ingredients' => 'chicken, soy sauce, vinegar',
    ]);
    Dish::factory()->create([
        'name' => 'Veggie Stir Fry',
        'slug' => 'veggie-stir-fry',
        'description' => 'Tofu and greens tossed in garlic.',
        'ingredients' => 'tofu, broccoli, garlic',
    ]);

    $this->get('/onyx/menu-plans?q=chicken')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->has('dishes', 1)
            ->where('dishes.0.name', 'Chicken Adobo Bowl'),
        );

    $this->get('/onyx/menu-plans?q=broccoli')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->has('dishes', 1)
            ->where('dishes.0.name', 'Veggie Stir Fry'),
        );
});

test('category filter narrows dishes and lists categories for the UI', function () {
    $chicken = Category::factory()->create(['name' => 'Chicken', 'slug' => 'chicken']);
    Category::factory()->create(['name' => 'Seafood', 'slug' => 'seafood']);

    Dish::factory()->create(['name' => 'Chicken Skewers', 'slug' => 'chicken-skewers', 'category_id' => $chicken->id]);
    Dish::factory()->create(['name' => 'Tuna Bowl', 'slug' => 'tuna-bowl', 'category_id' => null]);

    $this->get('/onyx/menu-plans?category=chicken')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->has('dishes', 1)
            ->where('dishes.0.name', 'Chicken Skewers')
            ->where('dishes.0.category', 'Chicken')
            ->has('categories', 1)
            ->where('categories.0.slug', 'chicken'),
        );
});

test('meal filter excludes dishes not available for the slot', function () {
    Dish::factory()->create(['name' => 'Both Meal Dish', 'slug' => 'both-meal-dish']);
    Dish::factory()->forMeals(['lunch'])->create(['name' => 'Lunch Only Dish', 'slug' => 'lunch-only-dish']);
    Dish::factory()->forMeals(['dinner'])->create(['name' => 'Dinner Only Dish', 'slug' => 'dinner-only-dish']);

    $this->get('/onyx/menu-plans?meal=lunch')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->has('dishes', 2)
            ->where('dishes.0.name', 'Both Meal Dish')
            ->where('dishes.0.available_for', ['lunch', 'dinner'])
            ->where('dishes.1.name', 'Lunch Only Dish'),
        );
});

test('calorie range filters bound the results', function () {
    // 40*4 + 50*4 + 20*9 = 540 kcal.
    Dish::factory()->withMacros(40.0, 50.0, 20.0)->create(['name' => 'Heavy Dish', 'slug' => 'heavy-dish']);
    // 20*4 + 30*4 + 5*9 = 245 kcal.
    Dish::factory()->withMacros(20.0, 30.0, 5.0)->create(['name' => 'Light Dish', 'slug' => 'light-dish']);

    $this->get('/onyx/menu-plans?calorie_max=300')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->has('dishes', 1)
            ->where('dishes.0.name', 'Light Dish'),
        );

    $this->get('/onyx/menu-plans?calorie_min=400')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->has('dishes', 1)
            ->where('dishes.0.name', 'Heavy Dish'),
        );
});

test('protein filter keeps only dishes meeting the minimum', function () {
    Dish::factory()->withMacros(45.0, 30.0, 10.0)->create(['name' => 'Protein Power Bowl', 'slug' => 'protein-power-bowl']);
    Dish::factory()->withMacros(10.0, 60.0, 10.0)->create(['name' => 'Carb Loaf', 'slug' => 'carb-loaf']);

    $this->get('/onyx/menu-plans?protein_min=30')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->has('dishes', 1)
            ->where('dishes.0.name', 'Protein Power Bowl'),
        );
});

test('diet tag filter keeps dishes carrying at least one selected tag', function () {
    Dish::factory()->create(['name' => 'Green Tofu Bowl', 'slug' => 'green-tofu-bowl', 'diet_tags' => ['vegetarian', 'low-carb']]);
    Dish::factory()->create(['name' => 'Pork Belly Plate', 'slug' => 'pork-belly-plate', 'diet_tags' => ['comfort']]);

    $this->get('/onyx/menu-plans?diet[]=vegetarian')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->has('dishes', 1)
            ->where('dishes.0.name', 'Green Tofu Bowl'),
        );
});

test('allergen exclude filter removes matching dishes and keeps allergen-free ones', function () {
    Dish::factory()->create(['name' => 'Peanut Noodles', 'slug' => 'peanut-noodles', 'allergens' => ['peanuts', 'soy']]);
    Dish::factory()->create(['name' => 'Plain Rice Plate', 'slug' => 'plain-rice-plate', 'allergens' => null]);
    Dish::factory()->create(['name' => 'Cheesy Bake', 'slug' => 'cheesy-bake', 'allergens' => ['milk']]);

    $this->get('/onyx/menu-plans?allergens_exclude[]=peanuts')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->has('dishes', 2)
            ->where('dishes.0.name', 'Cheesy Bake')
            ->where('dishes.1.name', 'Plain Rice Plate'),
        );
});

test('price filters bound the results', function () {
    Dish::factory()->create(['name' => 'Budget Bowl', 'slug' => 'budget-bowl', 'price' => 150]);
    Dish::factory()->create(['name' => 'Premium Platter', 'slug' => 'premium-platter', 'price' => 420]);

    $this->get('/onyx/menu-plans?price_max=200')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->has('dishes', 1)
            ->where('dishes.0.name', 'Budget Bowl'),
        );

    $this->get('/onyx/menu-plans?price_min=300')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->has('dishes', 1)
            ->where('dishes.0.name', 'Premium Platter'),
        );
});

test('dishes default to popularity order', function () {
    Dish::factory()->create(['name' => 'Meh Dish', 'slug' => 'meh-dish', 'popularity_score' => 5]);
    Dish::factory()->create(['name' => 'Star Dish', 'slug' => 'star-dish', 'popularity_score' => 99]);
    Dish::factory()->create(['name' => 'Mid Dish', 'slug' => 'mid-dish', 'popularity_score' => 40]);

    $this->get('/onyx/menu-plans')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('dishes.0.name', 'Star Dish')
            ->where('dishes.1.name', 'Mid Dish')
            ->where('dishes.2.name', 'Meh Dish'),
        );
});

test('invalid sort falls back to popularity without an error', function () {
    Dish::factory()->create(['name' => 'Meh Dish', 'slug' => 'meh-dish', 'popularity_score' => 5]);
    Dish::factory()->create(['name' => 'Star Dish', 'slug' => 'star-dish', 'popularity_score' => 99]);

    $this->get('/onyx/menu-plans?sort=banana')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('filters.sort', 'popularity')
            ->where('dishes.0.name', 'Star Dish'),
        );
});

test('price sorts order dishes low to high and high to low', function () {
    Dish::factory()->create(['name' => 'Mid Price Dish', 'slug' => 'mid-price-dish', 'price' => 250]);
    Dish::factory()->create(['name' => 'Cheap Dish', 'slug' => 'cheap-dish', 'price' => 100]);
    Dish::factory()->create(['name' => 'Pricey Dish', 'slug' => 'pricey-dish', 'price' => 500]);

    $this->get('/onyx/menu-plans?sort=price_asc')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('dishes.0.name', 'Cheap Dish')
            ->where('dishes.1.name', 'Mid Price Dish')
            ->where('dishes.2.name', 'Pricey Dish'),
        );

    $this->get('/onyx/menu-plans?sort=price_desc')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('dishes.0.name', 'Pricey Dish')
            ->where('dishes.2.name', 'Cheap Dish'),
        );
});

test('calorie and protein sorts order dishes', function () {
    // 45*4 + 30*4 + 10*9 = 390 kcal, 45g protein.
    Dish::factory()->withMacros(45.0, 30.0, 10.0)->create(['name' => 'Strong Dish', 'slug' => 'strong-dish']);
    // 10*4 + 60*4 + 10*9 = 370 kcal, 10g protein.
    Dish::factory()->withMacros(10.0, 60.0, 10.0)->create(['name' => 'Lighter Dish', 'slug' => 'lighter-dish']);

    $this->get('/onyx/menu-plans?sort=calories')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('dishes.0.name', 'Lighter Dish')
            ->where('dishes.1.name', 'Strong Dish'),
        );

    $this->get('/onyx/menu-plans?sort=protein')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('dishes.0.name', 'Strong Dish')
            ->where('dishes.1.name', 'Lighter Dish'),
        );
});

test('the filters prop echoes the applied filters', function () {
    Dish::factory()->create(['name' => 'Echo Dish', 'slug' => 'echo-dish']);

    $this->get('/onyx/menu-plans?q=echo&meal=lunch&sort=price_asc&diet[]=vegetarian&allergens_exclude[]=eggs')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('filters.q', 'echo')
            ->where('filters.meal', 'lunch')
            ->where('filters.sort', 'price_asc')
            ->where('filters.diet', ['vegetarian'])
            ->where('filters.allergens_exclude', ['eggs']),
        );
});

test('numeric filters are clamped to sane bounds', function () {
    Dish::factory()->create(['name' => 'Clamped Dish', 'slug' => 'clamped-dish']);

    $this->get('/onyx/menu-plans?calorie_max=999999&protein_min=-5&price_max=-1')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('filters.calorie_max', 10000)
            ->where('filters.protein_min', 0)
            ->where('filters.price_max', 0),
        );
});

test('menu dishes carry the full card shape', function () {
    $category = Category::factory()->create(['name' => 'Beef', 'slug' => 'beef']);

    Dish::factory()->create([
        'name' => 'Beef Bowl',
        'slug' => 'beef-bowl',
        'category_id' => $category->id,
        'price' => 320,
        'calories' => 421,
        'protein' => 35.5,
        'carbs' => 41.5,
        'fat' => 12.5,
        'fiber' => 4.5,
        'allergens' => ['soy', 'wheat'],
        'diet_tags' => ['high-protein'],
        'available_for' => ['dinner'],
        'image_path' => 'dishes/beef-bowl.jpg',
    ]);

    $this->get('/leaf/menu-plans')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('dishes.0.price', '₱320.00')
            ->where('dishes.0.calories', 421)
            ->where('dishes.0.protein', 35.5)
            ->where('dishes.0.carbs', 41.5)
            ->where('dishes.0.fat', 12.5)
            ->where('dishes.0.fiber', 4.5)
            ->where('dishes.0.allergens', ['soy', 'wheat'])
            ->where('dishes.0.diet_tags', ['high-protein'])
            ->where('dishes.0.available_for', ['dinner'])
            ->where('dishes.0.category', 'Beef')
            ->where('dishes.0.image_path', Storage::disk('public')->url('dishes/beef-bowl.jpg')),
        );
});

test('dish detail renders the full dish', function () {
    $category = Category::factory()->create(['name' => 'Chicken', 'slug' => 'chicken']);

    Dish::factory()->create([
        'name' => 'Chicken Adobo Bowl',
        'slug' => 'chicken-adobo-bowl',
        'category_id' => $category->id,
        'description' => 'Slow-braised chicken in vinegar and soy.',
        'ingredients' => 'Chicken breast, soy sauce, vinegar, garlic',
        'serving_size' => '350g',
        'price' => 250,
        'allergens' => ['soy'],
        'diet_tags' => ['high-protein'],
        'available_for' => ['lunch'],
        'image_path' => 'dishes/adobo.jpg',
    ]);

    $this->get('/onyx/dishes/chicken-adobo-bowl')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('site/dish')
            ->where('site.key', 'onyx')
            ->where('dish.name', 'Chicken Adobo Bowl')
            ->where('dish.price', '₱250.00')
            ->where('dish.description', 'Slow-braised chicken in vinegar and soy.')
            ->has('dish.ingredients', 4)
            ->where('dish.ingredients.0', 'Chicken breast')
            ->where('dish.serving_size', '350g')
            ->where('dish.category', 'Chicken')
            ->has('dish.allergens', 1)
            ->where('dish.allergens.0', 'soy')
            ->where('dish.diet_tags.0', 'high-protein')
            ->where('dish.available_for', ['lunch'])
            ->where('dish.image_path', Storage::disk('public')->url('dishes/adobo.jpg')),
        );
});

test('dish detail defaults null meal slots and allergens to clean values', function () {
    Dish::factory()->create([
        'name' => 'Anytime Dish',
        'slug' => 'anytime-dish',
        'allergens' => null,
        'diet_tags' => null,
        'available_for' => null,
    ]);

    $this->get('/onyx/dishes/anytime-dish')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('dish.available_for', ['lunch', 'dinner'])
            ->where('dish.allergens', []),
        );
});

test('unknown dish slug returns 404', function () {
    Dish::factory()->create(['name' => 'Real Dish', 'slug' => 'real-dish']);

    $this->get('/onyx/dishes/nope')->assertNotFound();
});

test('inactive and archived dishes return 404 on the detail page', function () {
    Dish::factory()->inactive()->create(['name' => 'Ghost Dish', 'slug' => 'ghost-dish']);
    Dish::factory()->archived()->create(['name' => 'Tomb Dish', 'slug' => 'tomb-dish']);

    $this->get('/onyx/dishes/ghost-dish')->assertNotFound();
    $this->get('/onyx/dishes/tomb-dish')->assertNotFound();
});

test('related dishes come from the same category, exclude the dish and cap at four', function () {
    $category = Category::factory()->create(['name' => 'Chicken', 'slug' => 'chicken']);
    $other = Category::factory()->create(['name' => 'Seafood', 'slug' => 'seafood']);

    Dish::factory()->create([
        'name' => 'Target Dish',
        'slug' => 'target-dish',
        'category_id' => $category->id,
        'popularity_score' => 100,
    ]);

    Dish::factory()->create(['name' => 'Relative One', 'slug' => 'relative-one', 'category_id' => $category->id, 'popularity_score' => 4]);
    Dish::factory()->create(['name' => 'Relative Two', 'slug' => 'relative-two', 'category_id' => $category->id, 'popularity_score' => 3]);
    Dish::factory()->create(['name' => 'Relative Three', 'slug' => 'relative-three', 'category_id' => $category->id, 'popularity_score' => 2]);
    Dish::factory()->create(['name' => 'Relative Four', 'slug' => 'relative-four', 'category_id' => $category->id, 'popularity_score' => 1]);

    Dish::factory()->inactive()->create(['name' => 'Hidden Relative', 'slug' => 'hidden-relative', 'category_id' => $category->id]);
    Dish::factory()->create(['name' => 'Outsider Dish', 'slug' => 'outsider-dish', 'category_id' => $other->id]);

    $this->get('/onyx/dishes/target-dish')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->has('related', 4)
            ->where('related.0.slug', 'relative-one')
            ->where('related.1.slug', 'relative-two')
            ->where('related.2.slug', 'relative-three')
            ->where('related.3.slug', 'relative-four'),
        );
});

test('the count endpoint returns the filtered dish count', function () {
    Dish::factory()->create(['name' => 'Adobo Bowl', 'calories' => 500]);
    Dish::factory()->create(['name' => 'Salmon Plate', 'calories' => 300]);

    $this->getJson('/onyx/menu-plans/count')
        ->assertOk()
        ->assertJson(['count' => 2]);

    $this->getJson('/onyx/menu-plans/count?calorie_max=400')
        ->assertOk()
        ->assertJson(['count' => 1]);
});

test('the count endpoint honors search, diet and allergen filters', function () {
    Dish::factory()->create([
        'name' => 'Chicken Adobo',
        'diet_tags' => ['high-protein'],
        'allergens' => ['soy'],
    ]);
    Dish::factory()->create([
        'name' => 'Veggie Bowl',
        'diet_tags' => ['vegetarian'],
        'allergens' => [],
    ]);

    $this->getJson('/onyx/menu-plans/count?q=chicken')
        ->assertOk()
        ->assertJson(['count' => 1]);

    $this->getJson('/onyx/menu-plans/count?diet[]=vegetarian')
        ->assertOk()
        ->assertJson(['count' => 1]);

    $this->getJson('/onyx/menu-plans/count?allergens_exclude[]=soy')
        ->assertOk()
        ->assertJson(['count' => 1]);
});
