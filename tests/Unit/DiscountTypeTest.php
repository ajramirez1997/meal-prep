<?php

use App\Enums\DiscountType;

it('computes percentage discounts', function () {
    expect(DiscountType::Percent->amountFor(1000.0, 15.0))->toBe(150.0);
});

it('computes fixed discounts', function () {
    expect(DiscountType::Fixed->amountFor(1000.0, 50.0))->toBe(50.0);
});

it('never discounts below zero', function () {
    expect(DiscountType::Fixed->amountFor(100.0, 500.0))->toBe(100.0)
        ->and(DiscountType::Percent->amountFor(100.0, 150.0))->toBe(100.0);
});

it('applies no discount when the type is none', function () {
    expect(DiscountType::None->amountFor(1000.0, 50.0))->toBe(0.0)
        ->and(DiscountType::None->amountFor(1000.0, null))->toBe(0.0);
});
