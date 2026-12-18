<?php

use App\Models\Dish;
use App\Models\Promotion;
use App\Models\Setting;
use App\Models\Testimonial;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

test('home page returns every prop the storefront needs', function () {
    Dish::factory()->featured(1)->create();
    Testimonial::factory()->create();

    $this->get('/onyx')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('site/home')
            ->has('promotion')
            ->has('bestSellers')
            ->has('popular')
            ->has('testimonials')
            ->has('businessHours')
            ->has('businessHours.cutoff_time')
            ->has('businessHours.delivery_window_options'),
        );
});

test('best sellers are capped at exactly four featured dishes', function () {
    Dish::factory()->featured(1)->create(['name' => 'First']);
    Dish::factory()->featured(2)->create(['name' => 'Second']);
    Dish::factory()->featured(3)->create(['name' => 'Third']);
    Dish::factory()->featured(4)->create(['name' => 'Fourth']);
    Dish::factory()->featured(5)->create(['name' => 'Fifth']);
    Dish::factory()->featured(6)->create(['name' => 'Sixth']);

    $this->get('/onyx')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->has('bestSellers', 4)
            ->where('bestSellers.0.name', 'First')
            ->where('bestSellers.3.name', 'Fourth'),
        );
});

test('popular dishes are capped at ten ordered by popularity', function () {
    Dish::factory()->create(['name' => 'Top Dish', 'popularity_score' => 50]);
    Dish::factory()->create(['name' => 'Low Dish', 'popularity_score' => 1]);
    Dish::factory()->count(12)->create(['popularity_score' => 10]);

    $this->get('/onyx')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->has('popular', 10)
            ->where('popular.0.name', 'Top Dish'),
        );
});

test('popular dishes carry macros and formatted prices', function () {
    Dish::factory()->create([
        'name' => 'Priced Dish',
        'price' => 1250,
        'image_path' => 'dishes/priced-dish.jpg',
    ]);

    $this->get('/onyx')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('popular.0.name', 'Priced Dish')
            ->where('popular.0.price', '₱1,250.00')
            ->where('popular.0.image_path', Storage::disk('public')->url('dishes/priced-dish.jpg'))
            ->has('popular.0.carbs')
            ->has('popular.0.fiber'),
        );
});

test('the promotion is hidden when nothing is running', function () {
    Promotion::factory()->expired()->create();
    Promotion::factory()->scheduled()->create();

    $this->get('/onyx')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('promotion', null),
        );
});

test('the running promotion is exposed with ISO dates', function () {
    Promotion::factory()->create([
        'title' => 'Subscription Launch Special',
        'storefronts' => ['onyx'],
    ]);

    $this->get('/onyx')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('promotion.title', 'Subscription Launch Special')
            ->has('promotion.starts_at')
            ->has('promotion.ends_at'),
        );
});

test('testimonials are scoped to the requested storefront', function () {
    $onyxOnly = Testimonial::factory()->create(['storefront' => 'onyx', 'sort_order' => 1]);
    $leafOnly = Testimonial::factory()->create(['storefront' => 'leaf', 'sort_order' => 1]);
    Testimonial::factory()->create(['storefront' => null, 'sort_order' => 2]);

    $this->get('/onyx')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->has('testimonials', 2)
            ->where('testimonials.0.id', $onyxOnly->id),
        );

    $this->get('/leaf')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->has('testimonials', 2)
            ->where('testimonials.0.id', $leafOnly->id),
        );
});

test('testimonial cards expose the sample flag', function () {
    Testimonial::factory()->create(['is_sample' => true]);

    $this->get('/sunny')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('testimonials.0.is_sample', true)
            ->has('testimonials.0.rating'),
        );
});

test('business hours come from global settings with scalar normalization', function () {
    Setting::create(['storefront' => null, 'key' => 'cutoff_time', 'value' => ['16:30']]);
    Setting::create([
        'storefront' => null,
        'key' => 'delivery_window_options',
        'value' => ['8:00 AM - 10:00 AM', '5:00 PM - 7:00 PM'],
    ]);

    $this->get('/leaf')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('businessHours.cutoff_time', '16:30')
            ->has('businessHours.delivery_window_options', 2)
            ->where('businessHours.delivery_window_options.0', '8:00 AM - 10:00 AM'),
        );
});

test('dishes without a photo expose a null image path', function () {
    Dish::factory()->create(['image_path' => null]);

    $this->get('/onyx')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('popular.0.image_path', null),
        );
});
