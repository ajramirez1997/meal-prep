<?php

use App\Models\Order;
use App\Models\PromoCode;
use App\Models\User;
use App\Services\Ordering\PromoCodeValidator;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->validator = new PromoCodeValidator;
});

it('accepts a redeemable promo code', function () {
    $promo = PromoCode::factory()->create();

    $result = $this->validator->validate($promo, 1000.0, 'onyx');

    expect($result->valid)->toBeTrue()
        ->and($result->reason)->toBeNull();
});

it('rejects a missing promo code', function () {
    $result = $this->validator->validate(null, 1000.0, 'onyx');

    expect($result->valid)->toBeFalse()
        ->and($result->reason)->toBe('Promo code not found.');
});

it('rejects an inactive promo code', function () {
    $promo = PromoCode::factory()->create(['active' => false]);

    $result = $this->validator->validate($promo, 1000.0, 'onyx');

    expect($result->valid)->toBeFalse()
        ->and($result->reason)->toBe('This promo code is no longer active.');
});

it('rejects an expired promo code', function () {
    $promo = PromoCode::factory()->expired()->create();

    $result = $this->validator->validate($promo, 1000.0, 'onyx');

    expect($result->valid)->toBeFalse()
        ->and($result->reason)->toBe('This promo code has expired.');
});

it('rejects a promo code that has not started yet', function () {
    $promo = PromoCode::factory()->create([
        'starts_at' => now('Asia/Manila')->addDay(),
    ]);

    $result = $this->validator->validate($promo, 1000.0, 'onyx');

    expect($result->valid)->toBeFalse()
        ->and($result->reason)->toBe('This promo code is not active yet.');
});

it('rejects a promo code restricted to another storefront', function () {
    $promo = PromoCode::factory()->create(['storefronts' => ['onyx']]);

    expect($this->validator->validate($promo, 1000.0, 'leaf')->valid)->toBeFalse()
        ->and($this->validator->validate($promo, 1000.0, 'onyx')->valid)->toBeTrue();
});

it('rejects a storefront-restricted promo when the site is unknown', function () {
    $restricted = PromoCode::factory()->create(['storefronts' => ['onyx']]);
    $open = PromoCode::factory()->create(['storefronts' => null]);

    expect($this->validator->validate($restricted, 1000.0, '')->valid)->toBeFalse()
        ->and($this->validator->validate($open, 1000.0, '')->valid)->toBeTrue();
});

it('enforces the minimum order total', function () {
    $promo = PromoCode::factory()->create(['min_order_total' => 500]);

    $short = $this->validator->validate($promo, 499.99, 'onyx');
    $enough = $this->validator->validate($promo, 500.0, 'onyx');

    expect($short->valid)->toBeFalse()
        ->and($short->reason)->toContain('minimum order')
        ->and($enough->valid)->toBeTrue();
});

it('rejects a promo code whose global usage cap is reached', function () {
    $usedUp = PromoCode::factory()->create(['max_uses' => 1, 'used_count' => 1]);
    $fresh = PromoCode::factory()->create(['max_uses' => 1, 'used_count' => 0]);

    expect($this->validator->validate($usedUp, 1000.0, 'onyx')->valid)->toBeFalse()
        ->and($this->validator->validate($fresh, 1000.0, 'onyx')->valid)->toBeTrue();
});

it('caps redemptions per user by their past orders', function () {
    $promo = PromoCode::factory()->create(['max_uses_per_user' => 1]);
    $customer = User::factory()->create();
    $other = User::factory()->create();

    Order::factory()->create(['promo_code_id' => $promo->id, 'user_id' => $customer->id]);

    expect($this->validator->validate($promo, 1000.0, 'onyx', $customer)->valid)->toBeFalse()
        ->and($this->validator->validate($promo, 1000.0, 'onyx', $other)->valid)->toBeTrue();
});

it('allows redemptions within the per-user cap', function () {
    $promo = PromoCode::factory()->create(['max_uses_per_user' => 2]);
    $customer = User::factory()->create();

    Order::factory()->create(['promo_code_id' => $promo->id, 'user_id' => $customer->id]);

    expect($this->validator->validate($promo, 1000.0, 'onyx', $customer)->valid)->toBeTrue();
});

it('skips the per-user cap when no user is signed in', function () {
    $promo = PromoCode::factory()->create(['max_uses_per_user' => 1]);

    expect($this->validator->validate($promo, 1000.0, 'onyx', null)->valid)->toBeTrue();
});

it('records a redemption on apply', function () {
    $promo = PromoCode::factory()->create(['used_count' => 5]);

    $this->validator->apply($promo);

    expect($promo->fresh()->used_count)->toBe(6)
        ->and($promo->used_count)->toBe(6);
});
