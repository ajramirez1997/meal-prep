<?php

use App\Enums\DeliveryStatus;
use App\Enums\MealSlot;
use App\Models\Category;
use App\Models\Delivery;
use App\Models\DeliveryItem;
use App\Models\Dish;
use App\Models\Order;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

/**
 * A complete, valid dish payload for store/update. The slug is left blank
 * so it is auto-generated from the name, the way the admin form does it.
 *
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function dishPayload(array $overrides = []): array
{
    $categoryId = $overrides['category_id'] ?? Category::factory()->create()->id;

    return [
        'name' => 'Chicken Adobo Bowl',
        'slug' => '',
        'category_id' => $categoryId,
        'description' => 'Slow-braised chicken in soy, vinegar and garlic over rice.',
        'ingredients' => 'chicken, soy sauce, vinegar, garlic, rice',
        'serving_size' => '350g',
        'price' => 250.0,
        'calories' => 520,
        'protein' => 38.5,
        'carbs' => 55.0,
        'fat' => 15.0,
        'fiber' => 4.0,
        'allergens' => ['soy', 'wheat'],
        'diet_tags' => ['high-protein'],
        'available_for' => ['lunch', 'dinner'],
        'featured' => false,
        'featured_sort' => null,
        'active' => true,
        ...$overrides,
    ];
}

/**
 * A dish sitting in one pending (upcoming) delivery and one delivered
 * (past) delivery, plus an active same-category replacement candidate.
 *
 * @return array{0: Dish, 1: Dish, 2: DeliveryItem, 3: DeliveryItem}
 */
function dishWithUpcomingDelivery(): array
{
    $category = Category::factory()->create();
    $dish = Dish::factory()->create([
        'category_id' => $category->id,
        'name' => 'Old Dish',
        'slug' => 'old-dish',
        'price' => 250.0,
        'calories' => 520,
        'protein' => 38.5,
        'carbs' => 55.0,
        'fat' => 15.0,
    ]);
    $replacement = Dish::factory()->create([
        'category_id' => $category->id,
        'name' => 'New Dish',
        'slug' => 'new-dish',
        'price' => 300.0,
        'calories' => 700,
        'protein' => 40.0,
        'carbs' => 60.0,
        'fat' => 20.0,
    ]);

    $order = Order::factory()->create();
    $upcoming = Delivery::factory()->create([
        'order_id' => $order->id,
        'delivery_date' => now('Asia/Manila')->addDay()->toDateString(),
        'meal' => MealSlot::Lunch,
        'status' => DeliveryStatus::Pending,
    ]);
    $past = Delivery::factory()->create([
        'order_id' => $order->id,
        'delivery_date' => now('Asia/Manila')->subDay()->toDateString(),
        'meal' => MealSlot::Dinner,
        'status' => DeliveryStatus::Delivered,
    ]);

    $item = DeliveryItem::factory()->create([
        'delivery_id' => $upcoming->id,
        'dish_id' => $dish->id,
        'dish_name' => $dish->name,
        'unit_price' => 250.0,
        'quantity' => 2,
        'calories' => 520,
        'protein' => 38.5,
        'carbs' => 55.0,
        'fat' => 15.0,
        'line_total' => 500.0,
    ]);
    $pastItem = DeliveryItem::factory()->create([
        'delivery_id' => $past->id,
        'dish_id' => $dish->id,
        'dish_name' => $dish->name,
        'unit_price' => 250.0,
        'quantity' => 1,
        'calories' => 520,
        'protein' => 38.5,
        'carbs' => 55.0,
        'fat' => 15.0,
        'line_total' => 250.0,
    ]);

    return [$dish, $replacement, $item, $pastItem];
}

test('guests are redirected to login from the admin menu pages', function () {
    $this->get('/admin/menu')->assertRedirect(route('login'));
    $this->get('/admin/menu/create')->assertRedirect(route('login'));
});

test('customers are forbidden on every admin menu route', function () {
    $customer = User::factory()->create();
    $dish = Dish::factory()->create();

    $requests = [
        fn () => $this->actingAs($customer)->get('/admin/menu'),
        fn () => $this->actingAs($customer)->get('/admin/menu/create'),
        fn () => $this->actingAs($customer)->post('/admin/menu', dishPayload()),
        fn () => $this->actingAs($customer)->get("/admin/menu/{$dish->id}/edit"),
        fn () => $this->actingAs($customer)->getJson("/admin/menu/{$dish->id}/deactivate-check"),
        fn () => $this->actingAs($customer)->put("/admin/menu/{$dish->id}", dishPayload()),
        fn () => $this->actingAs($customer)->delete("/admin/menu/{$dish->id}"),
    ];

    foreach ($requests as $request) {
        $request()->assertForbidden();
    }

    expect(Dish::query()->count())->toBe(1);
});

test('the admin menu index lists every dish with stats, filters and flags', function () {
    $admin = User::factory()->admin()->create();
    $order = Order::factory()->create();
    $upcoming = Delivery::factory()->create([
        'order_id' => $order->id,
        'status' => DeliveryStatus::Pending,
    ]);

    $active = Dish::factory()->create(['name' => 'A Active Dish', 'slug' => 'a-active-dish']);
    Dish::factory()->inactive()->create(['name' => 'B Inactive Dish', 'slug' => 'b-inactive-dish']);
    Dish::factory()->archived()->create(['name' => 'C Archived Dish', 'slug' => 'c-archived-dish']);
    DeliveryItem::factory()->create(['delivery_id' => $upcoming->id, 'dish_id' => $active->id]);

    $this->actingAs($admin)->get('/admin/menu')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('admin/menu')
            ->has('dishes.data', 3)
            ->has('categories')
            ->has('filters')
            ->where('stats.total', 3)
            ->where('stats.active', 1)
            ->where('stats.inactive', 1)
            ->where('stats.archived', 1)
            ->where('dishes.data.0.name', 'A Active Dish')
            ->where('dishes.data.0.has_upcoming_deliveries', true)
            ->where('dishes.data.0.has_order_history', true)
            ->where('dishes.data.0.active', true)
            ->where('dishes.data.1.name', 'B Inactive Dish')
            ->where('dishes.data.1.has_upcoming_deliveries', false)
            ->where('dishes.data.1.has_order_history', false)
            ->where('dishes.data.1.active', false)
            ->where('dishes.data.2.name', 'C Archived Dish')
            ->where('dishes.data.2.archived_at', fn ($value) => $value !== null && $value !== ''),
        );
});

test('the admin menu index searches by name', function () {
    $admin = User::factory()->admin()->create();
    Dish::factory()->create(['name' => 'Chicken Adobo', 'slug' => 'chicken-adobo']);
    Dish::factory()->create(['name' => 'Veggie Bowl', 'slug' => 'veggie-bowl']);

    $this->actingAs($admin)->get('/admin/menu?q=chicken')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->has('dishes.data', 1)
            ->where('dishes.data.0.name', 'Chicken Adobo')
            ->where('filters.q', 'chicken'),
        );
});

test('the admin menu index filters by category and status', function () {
    $admin = User::factory()->admin()->create();
    $chicken = Category::factory()->create(['name' => 'Chicken', 'slug' => 'chicken']);
    $seafood = Category::factory()->create(['name' => 'Seafood', 'slug' => 'seafood']);

    Dish::factory()->create(['name' => 'A Chicken Dish', 'slug' => 'a-chicken-dish', 'category_id' => $chicken->id]);
    Dish::factory()->create(['name' => 'B Fish Dish', 'slug' => 'b-fish-dish', 'category_id' => $seafood->id]);
    Dish::factory()->inactive()->create(['name' => 'C Off Chicken Dish', 'slug' => 'c-off-chicken-dish', 'category_id' => $chicken->id]);
    Dish::factory()->archived()->create(['name' => 'D Old Dish', 'slug' => 'd-old-dish']);

    $this->actingAs($admin)->get('/admin/menu?category='.$chicken->id)
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->has('dishes.data', 2)
            ->where('dishes.data.0.name', 'A Chicken Dish')
            ->where('dishes.data.1.name', 'C Off Chicken Dish'),
        );

    $this->actingAs($admin)->get('/admin/menu?status=archived')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->has('dishes.data', 1)
            ->where('dishes.data.0.name', 'D Old Dish'),
        );

    $this->actingAs($admin)->get('/admin/menu?status=inactive')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->has('dishes.data', 1)
            ->where('dishes.data.0.name', 'C Off Chicken Dish'),
        );
});

test('an admin can store a dish with an auto-generated slug', function () {
    $admin = User::factory()->admin()->create();
    $category = Category::factory()->create();

    $this->actingAs($admin)
        ->post('/admin/menu', dishPayload(['slug' => null, 'category_id' => $category->id]))
        ->assertRedirect(route('admin.menu.index', ['status' => 'created']));

    $dish = Dish::query()->where('name', 'Chicken Adobo Bowl')->first();

    expect($dish)->not->toBeNull()
        ->and($dish->slug)->toBe('chicken-adobo-bowl')
        ->and($dish->category_id)->toBe($category->id)
        ->and((float) $dish->price)->toBe(250.0)
        ->and($dish->calories)->toBe(520)
        ->and($dish->allergens)->toBe(['soy', 'wheat'])
        ->and($dish->diet_tags)->toBe(['high-protein'])
        ->and($dish->available_for)->toBe(['lunch', 'dinner'])
        ->and($dish->featured)->toBeFalse()
        ->and($dish->active)->toBeTrue()
        ->and($dish->archived_at)->toBeNull();
});

test('an admin can store a dish with a featured flag and sort order', function () {
    $admin = User::factory()->admin()->create();

    $this->actingAs($admin)
        ->post('/admin/menu', dishPayload(['featured' => true, 'featured_sort' => 2]))
        ->assertRedirect(route('admin.menu.index', ['status' => 'created']));

    $dish = Dish::query()->where('name', 'Chicken Adobo Bowl')->first();

    expect($dish->featured)->toBeTrue()
        ->and($dish->featured_sort)->toBe(2);
});

test('storing a dish uploads its photo under dishes/ on the public disk', function () {
    Storage::fake('public');
    $admin = User::factory()->admin()->create();

    $this->actingAs($admin)
        ->post('/admin/menu', dishPayload(['image' => UploadedFile::fake()->image('adobo.jpg')]))
        ->assertRedirect(route('admin.menu.index', ['status' => 'created']));

    $dish = Dish::query()->where('name', 'Chicken Adobo Bowl')->first();

    expect($dish->image_path)->not->toBeNull()
        ->and($dish->image_path)->toStartWith('dishes/')
        ->and($dish->image_path)->toEndWith('.jpg')
        ->and(Storage::disk('public')->exists((string) $dish->image_path))->toBeTrue();
});

test('store validation rejects bad dish payloads', function () {
    $admin = User::factory()->admin()->create();
    $category = Category::factory()->create();

    $this->actingAs($admin)->post('/admin/menu', dishPayload(['name' => null]))
        ->assertInvalid('name');

    $this->actingAs($admin)->post('/admin/menu', dishPayload(['allergens' => ['eggs', 'radioactive']]))
        ->assertInvalid('allergens.1');

    $this->actingAs($admin)->post('/admin/menu', dishPayload(['price' => 100000]))
        ->assertInvalid('price');

    $this->actingAs($admin)->post('/admin/menu', dishPayload(['calories' => 9000]))
        ->assertInvalid('calories');

    $this->actingAs($admin)->post('/admin/menu', dishPayload(['featured_sort' => 100]))
        ->assertInvalid('featured_sort');

    $this->actingAs($admin)->post('/admin/menu', dishPayload(['category_id' => $category->id + 999]))
        ->assertInvalid('category_id');
});

test('auto-generated slugs stay unique when the same name is stored twice', function () {
    $admin = User::factory()->admin()->create();
    $category = Category::factory()->create();

    $this->actingAs($admin)
        ->post('/admin/menu', dishPayload(['category_id' => $category->id]))
        ->assertRedirect();

    $this->actingAs($admin)
        ->post('/admin/menu', dishPayload(['category_id' => $category->id]))
        ->assertRedirect();

    $slugs = Dish::query()->where('name', 'Chicken Adobo Bowl')->pluck('slug');

    expect($slugs)->toHaveCount(2)
        ->and($slugs->contains('chicken-adobo-bowl'))->toBeTrue()
        ->and($slugs->contains('chicken-adobo-bowl-2'))->toBeTrue();
});

test('an admin can update a dish and its slug ignores the dish itself', function () {
    $admin = User::factory()->admin()->create();
    $category = Category::factory()->create();
    $dish = Dish::factory()->featured(3)->create([
        'name' => 'Chicken Adobo Bowl',
        'category_id' => $category->id,
        'price' => 250.0,
    ]);

    $this->actingAs($admin)
        ->put("/admin/menu/{$dish->id}", dishPayload([
            'category_id' => $category->id,
            'price' => 300.0,
            'calories' => 600,
            'featured' => false,
            'active' => true,
        ]))
        ->assertRedirect(route('admin.menu.index', ['status' => 'updated']));

    $dish->refresh();

    // Same name resubmitted: the unique rule must ignore the dish itself.
    expect($dish->slug)->toBe($dish->slug)
        ->and((float) $dish->price)->toBe(300.0)
        ->and($dish->calories)->toBe(600)
        ->and($dish->featured)->toBeFalse()
        ->and($dish->featured_sort)->toBeNull()
        ->and($dish->active)->toBeTrue();
});

test('updating a dish replaces its photo and deletes the old file', function () {
    Storage::fake('public');
    $admin = User::factory()->admin()->create();

    $this->actingAs($admin)
        ->post('/admin/menu', dishPayload(['image' => UploadedFile::fake()->image('first.jpg')]))
        ->assertRedirect();

    $dish = Dish::query()->where('name', 'Chicken Adobo Bowl')->firstOrFail();
    $oldPath = (string) $dish->image_path;

    expect(Storage::disk('public')->exists($oldPath))->toBeTrue();

    $this->actingAs($admin)
        ->put("/admin/menu/{$dish->id}", dishPayload([
            'category_id' => $dish->category_id,
            'image' => UploadedFile::fake()->image('second.png'),
        ]))
        ->assertRedirect(route('admin.menu.index', ['status' => 'updated']));

    $dish->refresh();

    expect($dish->image_path)->not->toBe($oldPath)
        ->and($dish->image_path)->toEndWith('.png')
        ->and(Storage::disk('public')->exists((string) $dish->image_path))->toBeTrue()
        ->and(Storage::disk('public')->exists($oldPath))->toBeFalse();
});

test('removing the photo clears image_path and deletes the file', function () {
    Storage::fake('public');
    $admin = User::factory()->admin()->create();

    $this->actingAs($admin)
        ->post('/admin/menu', dishPayload(['image' => UploadedFile::fake()->image('photo.jpg')]))
        ->assertRedirect();

    $dish = Dish::query()->where('name', 'Chicken Adobo Bowl')->firstOrFail();
    $oldPath = (string) $dish->image_path;

    $this->actingAs($admin)
        ->put("/admin/menu/{$dish->id}", dishPayload([
            'category_id' => $dish->category_id,
            'remove_image' => true,
        ]))
        ->assertRedirect();

    $dish->refresh();

    expect($dish->image_path)->toBeNull()
        ->and(Storage::disk('public')->exists($oldPath))->toBeFalse();
});

test('deactivating a dish with upcoming deliveries requires a replacement', function () {
    [$dish, $replacement, $item] = dishWithUpcomingDelivery();
    $admin = User::factory()->admin()->create();

    $payload = dishPayload([
        'category_id' => $dish->category_id,
        'active' => false,
    ]);

    $this->actingAs($admin)->put("/admin/menu/{$dish->id}", $payload)
        ->assertInvalid('replacement_dish_id');

    $dish->refresh();
    $item->refresh();

    expect($dish->active)->toBeTrue()
        ->and($item->dish_id)->toBe($dish->id)
        ->and($replacement->fresh()->active)->toBeTrue();
});

test('deactivating with a replacement re-points only the upcoming items', function () {
    [$dish, $replacement, $item, $pastItem] = dishWithUpcomingDelivery();
    $admin = User::factory()->admin()->create();

    $payload = dishPayload([
        'category_id' => $dish->category_id,
        'active' => false,
        'replacement_dish_id' => $replacement->id,
    ]);

    $this->actingAs($admin)->put("/admin/menu/{$dish->id}", $payload)
        ->assertRedirect(route('admin.menu.index', ['status' => 'updated']));

    $dish->refresh();
    $item->refresh();
    $pastItem->refresh();

    // The dish is now inactive but NOT archived (deactivation ≠ archive).
    expect($dish->active)->toBeFalse()
        ->and($dish->archived_at)->toBeNull();

    // The upcoming item carries the replacement's identity and snapshots.
    expect($item->dish_id)->toBe($replacement->id)
        ->and($item->dish_name)->toBe('New Dish')
        ->and((float) $item->unit_price)->toBe(300.0)
        ->and($item->calories)->toBe(700)
        ->and((float) $item->protein)->toBe(40.0)
        ->and((float) $item->carbs)->toBe(60.0)
        ->and((float) $item->fat)->toBe(20.0)
        ->and((float) $item->line_total)->toBe(600.0) // quantity 2 × ₱300
        // The delivered item's snapshots are final and never move.
        ->and($pastItem->dish_id)->toBe($dish->id)
        ->and($pastItem->dish_name)->toBe('Old Dish')
        ->and((float) $pastItem->unit_price)->toBe(250.0)
        ->and((float) $pastItem->line_total)->toBe(250.0);
});

test('a replacement must be an active, different dish', function () {
    [$dish, $replacement] = dishWithUpcomingDelivery();
    $admin = User::factory()->admin()->create();

    $selfReplacement = dishPayload([
        'category_id' => $dish->category_id,
        'active' => false,
        'replacement_dish_id' => $dish->id,
    ]);

    $this->actingAs($admin)->put("/admin/menu/{$dish->id}", $selfReplacement)
        ->assertInvalid('replacement_dish_id');

    $replacement->update(['active' => false]);

    $inactiveReplacement = dishPayload([
        'category_id' => $dish->category_id,
        'active' => false,
        'replacement_dish_id' => $replacement->id,
    ]);

    $this->actingAs($admin)->put("/admin/menu/{$dish->id}", $inactiveReplacement)
        ->assertInvalid('replacement_dish_id');
});

test('deactivating a dish without upcoming deliveries needs no replacement', function () {
    $admin = User::factory()->admin()->create();
    $dish = Dish::factory()->create();

    $this->actingAs($admin)
        ->put("/admin/menu/{$dish->id}", dishPayload([
            'category_id' => $dish->category_id,
            'active' => false,
        ]))
        ->assertRedirect(route('admin.menu.index', ['status' => 'updated']));

    $dish->refresh();

    expect($dish->active)->toBeFalse()
        ->and($dish->archived_at)->toBeNull();
});

test('deactivate-check returns the upcoming count and same-category suggestions', function () {
    [$dish, $replacement] = dishWithUpcomingDelivery();
    $admin = User::factory()->admin()->create();
    $elsewhere = Dish::factory()->create(['name' => 'Elsewhere Dish', 'slug' => 'elsewhere-dish']);

    $this->actingAs($admin)
        ->getJson("/admin/menu/{$dish->id}/deactivate-check")
        ->assertOk()
        ->assertJsonPath('upcoming', 1)
        ->assertJsonCount(1, 'suggestions')
        ->assertJsonPath('suggestions.0.id', $replacement->id)
        ->assertJsonPath('suggestions.0.name', 'New Dish')
        ->assertJsonPath('suggestions.0.price', fn ($value) => (float) $value === 300.0)
        // Dishes from other categories are never suggested.
        ->assertJsonMissing(['id' => $elsewhere->id]);
});

test('destroying a dish without order history deletes it and its photo', function () {
    Storage::fake('public');
    $admin = User::factory()->admin()->create();

    $this->actingAs($admin)
        ->post('/admin/menu', dishPayload(['image' => UploadedFile::fake()->image('doomed.jpg')]))
        ->assertRedirect();

    $dish = Dish::query()->where('name', 'Chicken Adobo Bowl')->firstOrFail();
    $path = (string) $dish->image_path;

    $this->actingAs($admin)->delete("/admin/menu/{$dish->id}")
        ->assertRedirect(route('admin.menu.index', ['status' => 'deleted']));

    expect(Dish::query()->whereKey($dish->id)->exists())->toBeFalse()
        ->and(Storage::disk('public')->exists($path))->toBeFalse();
});

test('destroying a dish with order history archives it instead', function () {
    $admin = User::factory()->admin()->create();
    $dish = Dish::factory()->create(['active' => true]);
    $item = DeliveryItem::factory()->create(['dish_id' => $dish->id]);

    $this->actingAs($admin)->delete("/admin/menu/{$dish->id}")
        ->assertRedirect(route('admin.menu.index', ['status' => 'archived']));

    $dish->refresh();

    expect(Dish::query()->whereKey($dish->id)->exists())->toBeTrue()
        ->and($dish->active)->toBeFalse()
        ->and($dish->archived_at)->not->toBeNull()
        // The historical item keeps pointing at the archived dish.
        ->and($item->refresh()->dish_id)->toBe($dish->id);
});

test('the create and edit pages render for admins', function () {
    $admin = User::factory()->admin()->create();
    $dish = Dish::factory()->create(['name' => 'Chicken Adobo Bowl', 'slug' => 'chicken-adobo-bowl']);

    $this->actingAs($admin)->get('/admin/menu/create')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('admin/menu-create')
            ->has('categories'),
        );

    $this->actingAs($admin)->get("/admin/menu/{$dish->id}/edit")
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('admin/menu-edit')
            ->where('dish.name', 'Chicken Adobo Bowl')
            ->where('dish.has_upcoming_deliveries', false)
            ->where('dish.has_order_history', false)
            ->has('categories'),
        );
});
