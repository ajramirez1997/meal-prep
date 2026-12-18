<?php

use App\Models\DeliveryArea;
use App\Models\Dish;
use App\Models\PromoCode;
use App\Models\Setting;
use App\Services\Ordering\OrderItem;
use App\Services\Ordering\PriceCalculator;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('sums line totals into the subtotal', function () {
    $dish = Dish::factory()->create(['price' => 250.00]);
    $pricier = Dish::factory()->create(['price' => 120.50]);

    $breakdown = (new PriceCalculator)->calculate([
        OrderItem::fromDish($dish, 2),
        OrderItem::fromDish($pricier, 1),
    ]);

    expect($breakdown->subtotal)->toBe(620.50)
        ->and($breakdown->deliveryFee)->toBe(0.0)
        ->and($breakdown->discount)->toBe(0.0)
        ->and($breakdown->total)->toBe(620.50)
        ->and($breakdown->items)->toHaveCount(2)
        ->and($breakdown->items[0])->toBeInstanceOf(OrderItem::class);
});

it('charges the delivery area fee', function () {
    $dish = Dish::factory()->create(['price' => 300.00]);
    $area = DeliveryArea::factory()->create(['fee' => 75.50]);

    $breakdown = (new PriceCalculator)->calculate(
        [OrderItem::fromDish($dish)],
        $area,
    );

    expect($breakdown->deliveryFee)->toBe(75.50)
        ->and($breakdown->total)->toBe(375.50);
});

it('charges the outside-zone fee when no area matches', function () {
    Setting::create(['storefront' => null, 'key' => 'outside_zone_fee', 'value' => [250]]);
    $dish = Dish::factory()->create(['price' => 300.00]);

    $breakdown = (new PriceCalculator)->calculate([OrderItem::fromDish($dish)]);

    expect($breakdown->deliveryFee)->toBe(250.0)
        ->and($breakdown->total)->toBe(550.0);
});

it('lets a storefront-specific outside-zone fee win over the global one', function () {
    Setting::create(['storefront' => null, 'key' => 'outside_zone_fee', 'value' => [250]]);
    Setting::create(['storefront' => 'onyx', 'key' => 'outside_zone_fee', 'value' => [99]]);
    $dish = Dish::factory()->create(['price' => 300.00]);

    $calculator = new PriceCalculator;

    expect($calculator->calculate([OrderItem::fromDish($dish)], null, null, 'onyx')->deliveryFee)->toBe(99.0)
        ->and($calculator->calculate([OrderItem::fromDish($dish)], null, null, 'leaf')->deliveryFee)->toBe(250.0);
});

it('applies a percentage discount from the promo value', function () {
    $dish = Dish::factory()->create(['price' => 400.00]);
    $promo = PromoCode::factory()->create(['discount_type' => 'percent', 'discount_value' => 15]);

    $breakdown = (new PriceCalculator)->calculate([OrderItem::fromDish($dish)], null, $promo, 'onyx');

    expect($breakdown->discount)->toBe(60.0)
        ->and($breakdown->total)->toBe(340.0);
});

it('applies a fixed discount from the promo value', function () {
    $dish = Dish::factory()->create(['price' => 400.00]);
    $promo = PromoCode::factory()->fixed(100)->create();

    $breakdown = (new PriceCalculator)->calculate([OrderItem::fromDish($dish)], null, $promo, 'onyx');

    expect($breakdown->discount)->toBe(100.0)
        ->and($breakdown->total)->toBe(300.0);
});

it('never discounts past the subtotal', function () {
    $dish = Dish::factory()->create(['price' => 300.00]);
    $promo = PromoCode::factory()->fixed(500)->create();

    $breakdown = (new PriceCalculator)->calculate([OrderItem::fromDish($dish)], null, $promo, 'onyx');

    expect($breakdown->discount)->toBe(300.0)
        ->and($breakdown->total)->toBe(0.0);
});

it('floors the total at zero for oversized discounts', function () {
    $dish = Dish::factory()->create(['price' => 100.00]);
    $promo = PromoCode::factory()->create(['discount_type' => 'percent', 'discount_value' => 150]);

    $breakdown = (new PriceCalculator)->calculate([OrderItem::fromDish($dish)], null, $promo, 'onyx');

    expect($breakdown->discount)->toBe(100.0)
        ->and($breakdown->total)->toBe(0.0);
});

it('skips the discount when the promo minimum is not reached', function () {
    $dish = Dish::factory()->create(['price' => 300.00]);
    $promo = PromoCode::factory()->create([
        'discount_type' => 'percent',
        'discount_value' => 50,
        'min_order_total' => 500,
    ]);

    $breakdown = (new PriceCalculator)->calculate([OrderItem::fromDish($dish)], null, $promo, 'onyx');

    expect($breakdown->discount)->toBe(0.0)
        ->and($breakdown->total)->toBe(300.0);
});

it('ignores promos that fail validation', function () {
    $dish = Dish::factory()->create(['price' => 300.00]);
    $promo = PromoCode::factory()->expired()->create(['discount_type' => 'percent', 'discount_value' => 50]);

    $breakdown = (new PriceCalculator)->calculate([OrderItem::fromDish($dish)], null, $promo, 'onyx');

    expect($breakdown->discount)->toBe(0.0)
        ->and($breakdown->total)->toBe(300.0);
});

it('stays centavo-accurate on float-unfriendly subtotals', function () {
    $a = Dish::factory()->create(['price' => 0.10]);
    $b = Dish::factory()->create(['price' => 0.20]);

    $breakdown = (new PriceCalculator)->calculate([
        OrderItem::fromDish($a),
        OrderItem::fromDish($b),
    ]);

    expect($breakdown->subtotal)->toBe(0.3)
        ->and($breakdown->total)->toBe(0.3);
});

it('rounds discounts to centavos', function () {
    $dish = Dish::factory()->create(['price' => 9.99]);
    $promo = PromoCode::factory()->create(['discount_type' => 'percent', 'discount_value' => 10]);

    $breakdown = (new PriceCalculator)->calculate([
        OrderItem::fromDish($dish, 3),
    ], null, $promo, 'onyx');

    expect($breakdown->subtotal)->toBe(29.97)
        ->and($breakdown->discount)->toBe(3.0)
        ->and($breakdown->total)->toBe(26.97);
});

it('snapshots the dish onto the order item', function () {
    $dish = Dish::factory()->withMacros(protein: 30, carbs: 50, fat: 20)->create([
        'name' => 'Chicken Bowl',
        'price' => 199.99,
    ]);

    $item = OrderItem::fromDish($dish, 2);

    expect($item->dishId)->toBe($dish->id)
        ->and($item->name)->toBe('Chicken Bowl')
        ->and($item->unitPrice)->toBe(199.99)
        ->and($item->quantity)->toBe(2)
        ->and($item->lineTotal())->toBe(399.98)
        ->and($item->calories)->toBe(500)
        ->and($item->protein)->toBe(30.0)
        ->and($item->snapshot()['dish_name'])->toBe('Chicken Bowl')
        ->and($item->snapshot()['line_total'])->toBe(399.98);
});

it('rejects order items without a quantity', function () {
    $dish = Dish::factory()->create();

    expect(fn () => OrderItem::fromDish($dish, 0))
        ->toThrow(InvalidArgumentException::class);
});
