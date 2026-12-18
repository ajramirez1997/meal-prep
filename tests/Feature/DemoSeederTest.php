<?php

use App\Enums\PaymentStatus;
use App\Enums\UserRole;
use App\Models\ContactMessage;
use App\Models\Delivery;
use App\Models\DeliveryArea;
use App\Models\Dish;
use App\Models\Faq;
use App\Models\Order;
use App\Models\Payment;
use App\Models\Promotion;
use App\Models\Setting;
use App\Models\Testimonial;
use App\Models\User;
use Illuminate\Support\Facades\Artisan;

/**
 * Runs the full demo seeder inside the test database and asserts the
 * invariants the spec requires: believable activity on all storefronts,
 * totals that agree with each other, and no empty pages after seeding.
 */
it('seeds a complete demo with internally consistent data', function () {
    Artisan::call('db:seed', ['--force' => true]);

    // Demo accounts and ~40 customers.
    expect(User::count())->toBeGreaterThanOrEqual(40)
        ->and(User::where('email', 'admin@example.com')->first()?->role)->toBe(UserRole::Admin)
        ->and(User::where('email', 'maria@example.com')->first()?->email_verified_at)->not->toBeNull()
        ->and(User::where('email', 'juan@example.com')->first()?->email_verified_at)->toBeNull();

    // 30+ dishes across categories, some inactive, all with prices and photos handled.
    $dishes = Dish::all();

    expect($dishes->count())->toBeGreaterThanOrEqual(30)
        ->and($dishes->where('active', true)->count())->toBeGreaterThan(25)
        ->and($dishes->where('featured', true)->count())->toBeGreaterThanOrEqual(4);

    // Activity across all storefronts and every status.
    $orders = Order::query();

    expect($orders->count())->toBeGreaterThanOrEqual(250)
        ->and($orders->distinct()->pluck('storefront')->count())->toBe(3)
        ->and(Order::where('status', 'unpaid')->count())->toBeGreaterThan(0)
        ->and(Order::where('status', 'cancelled')->count())->toBeGreaterThan(0)
        ->and(Order::where('type', 'subscription')->count())->toBeGreaterThan(0);

    // Deliveries due today for both lunch and dinner.
    expect(Delivery::today()->where('meal', 'lunch')->count())->toBeGreaterThan(0)
        ->and(Delivery::today()->where('meal', 'dinner')->count())->toBeGreaterThan(0);

    // Content that keeps pages from looking empty. 20 sample testimonials:
    // 8 for Leaf & Measure, 6 for Onyx Table, 6 for Sunny Crate.
    expect(Testimonial::count())->toBeGreaterThanOrEqual(20)
        ->and(Faq::count())->toBeGreaterThanOrEqual(8)
        ->and(ContactMessage::count())->toBeGreaterThan(0)
        ->and(Promotion::running()->count())->toBe(1)
        ->and(Setting::count())->toBeGreaterThan(10)
        ->and(DeliveryArea::count())->toBeGreaterThanOrEqual(10);
});

it('keeps order totals, payments and revenue consistent', function () {
    Artisan::call('db:seed', ['--force' => true]);

    // Every order total equals subtotal + delivery fee - discount.
    $badTotals = Order::all()
        ->filter(fn ($order) => (float) $order->total !== round((float) $order->subtotal + (float) $order->delivery_fee - (float) $order->discount, 2));

    expect($badTotals)->toBeEmpty();

    // Revenue from paid orders equals confirmed payments.
    $paidOrdersRevenue = (float) Order::whereIn('status', ['ongoing', 'completed'])->sum('total');
    $confirmedPayments = (float) Payment::where('status', PaymentStatus::Confirmed->value)->sum('amount');

    expect(round($paidOrdersRevenue, 2))->toBe(round($confirmedPayments, 2));

    // Best sellers and the popular carousel are driven by seeded orders.
    expect(Dish::where('popularity_score', '>', 0)->count())->toBeGreaterThanOrEqual(10);
});

it('refuses to run the demo seeder in production', function () {
    // isProduction() reads the app environment, not the config value.
    app()->detectEnvironment(fn () => 'production');

    Artisan::call('db:seed', ['--force' => true]);

    expect(Artisan::output())->toContain('refuses to run in production')
        // Nothing was seeded.
        ->and(User::count())->toBe(0);
});
