<?php

use App\Models\Category;
use App\Models\Dish;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('only exposes active, non-archived dishes publicly', function () {
    $active = Dish::factory()->create(['name' => 'Active Dish']);
    Dish::factory()->inactive()->create(['name' => 'Inactive Dish']);
    Dish::factory()->archived()->create(['name' => 'Archived Dish']);

    $slugs = Dish::active()->pluck('slug');

    expect($slugs)->toContain($active->slug)
        ->and($slugs)->not->toContain('inactive-dish')
        ->and($slugs)->not->toContain('archived-dish');
});

it('orders featured dishes by their featured sort position', function () {
    Dish::factory()->featured(2)->create(['name' => 'Second']);
    Dish::factory()->featured(1)->create(['name' => 'First']);
    Dish::factory()->create(['name' => 'Not Featured']);

    expect(Dish::featured()->pluck('name')->all())->toBe(['First', 'Second']);
});

it('matches dishes available for a meal slot', function () {
    $both = Dish::factory()->create(['name' => 'Both Meals', 'available_for' => null]);
    $lunchOnly = Dish::factory()->create(['name' => 'Lunch Only', 'available_for' => ['lunch']]);

    $lunchSlugs = Dish::availableFor('lunch')->pluck('slug');
    $dinnerSlugs = Dish::availableFor('dinner')->pluck('slug');

    expect($lunchSlugs)->toContain($both->slug)->toContain($lunchOnly->slug)
        ->and($dinnerSlugs)->toContain($both->slug)->not->toContain($lunchOnly->slug);
});

it('keeps calories consistent with the macros', function () {
    $dish = Dish::factory()->withMacros(protein: 30, carbs: 50, fat: 20)->create();

    expect($dish->calories)->toBe(500);
});

it('belongs to a category', function () {
    $dish = Dish::factory()->for(Category::factory()->create(['name' => 'Chicken']), 'category')->create();

    expect($dish->category->name)->toBe('Chicken');
});
