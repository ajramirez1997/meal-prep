<?php

use App\Enums\OrderStatus;
use App\Models\Order;
use App\Models\Payment;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

// Frozen Manila noon so the chart buckets (months and days) are
// deterministic no matter when the suite runs.
beforeEach(function () {
    Carbon::setTestNow('2026-12-16 12:00:00');
});

afterEach(function () {
    Carbon::setTestNow();
});

/**
 * A numeric assertion tolerant of the int/float ambiguity of JSON numbers
 * (a whole-peso total may arrive as 500 or 500.0 over the wire).
 */
function chartPeso(float $expected): Closure
{
    return fn (mixed $actual): bool => abs((float) $actual - $expected) < 0.005;
}

/**
 * An ongoing order with a confirmed payment — the minimal "paid order".
 *
 * @param  array<string, mixed>  $paymentOverrides
 */
function chartPaidOrder(User $user, array $paymentOverrides = []): Order
{
    $order = Order::factory()->for($user)->create([
        'status' => OrderStatus::Ongoing,
    ]);

    Payment::factory()->for($order)->confirmed()->create($paymentOverrides);

    return $order;
}

test('the chart defaults to three monthly buckets when no range is sent', function () {
    $user = User::factory()->create();
    chartPaidOrder($user, ['amount' => 500]);

    $this->actingAs(User::factory()->admin()->create())
        ->get('/admin')
        ->assertInertia(
            fn (Assert $page) => $page
                ->where('chart.range', '3m')
                ->has('chart.buckets', 3)
                ->where('chart.buckets.0.label', 'Oct 2026')
                ->where('chart.buckets.1.label', 'Nov 2026')
                ->where('chart.buckets.2.label', 'Dec 2026')
                ->where('chart.buckets.2.total', chartPeso(500.0))
                ->where('chart.buckets.0.total', chartPeso(0.0)),
        );
});

test('this month buckets revenue by day from the first through today', function () {
    $user = User::factory()->create();

    // Confirmed on the 5th at 09:00: the Dec 5 bucket.
    chartPaidOrder($user, [
        'amount' => 250,
        'confirmed_at' => now()->startOfMonth()->addDays(4)->addHours(9),
    ]);
    // Confirmed now (the 16th): the Dec 16 bucket.
    chartPaidOrder($user, ['amount' => 500]);
    // A pending payment is never charted, even today.
    $pending = Order::factory()->for($user)->create(['status' => OrderStatus::Ongoing]);
    Payment::factory()->for($pending)->create(['amount' => 999]);

    $this->actingAs(User::factory()->admin()->create())
        ->get('/admin?range=this_month')
        ->assertInertia(
            fn (Assert $page) => $page
                ->where('chart.range', 'this_month')
                ->has('chart.buckets', 16)
                ->where('chart.buckets.0.label', 'Dec 1')
                ->where('chart.buckets.4.label', 'Dec 5')
                ->where('chart.buckets.4.total', chartPeso(250.0))
                ->where('chart.buckets.15.label', 'Dec 16')
                ->where('chart.buckets.15.total', chartPeso(500.0)),
        );
});

test('wider ranges produce the right monthly bucket count and labels', function () {
    $admin = User::factory()->admin()->create();

    $this->actingAs($admin)->get('/admin?range=6m')
        ->assertInertia(
            fn (Assert $page) => $page
                ->where('chart.range', '6m')
                ->has('chart.buckets', 6)
                ->where('chart.buckets.0.label', 'Jul 2026')
                ->where('chart.buckets.5.label', 'Dec 2026'),
        );

    $this->actingAs($admin)->get('/admin?range=12m')
        ->assertInertia(
            fn (Assert $page) => $page
                ->where('chart.range', '12m')
                ->has('chart.buckets', 12)
                ->where('chart.buckets.0.label', 'Jan 2026')
                ->where('chart.buckets.11.label', 'Dec 2026'),
        );

    $this->actingAs($admin)->get('/admin?range=this_year')
        ->assertInertia(
            fn (Assert $page) => $page
                ->where('chart.range', 'this_year')
                ->has('chart.buckets', 12)
                ->where('chart.buckets.0.label', 'Jan 2026')
                ->where('chart.buckets.11.label', 'Dec 2026'),
        );
});

test('an unknown chart range falls back to the default', function () {
    $this->actingAs(User::factory()->admin()->create())
        ->get('/admin?range=nonsense')
        ->assertInertia(
            fn (Assert $page) => $page
                ->where('chart.range', '3m')
                ->has('chart.buckets', 3),
        );
});

test('chart buckets count confirmed revenue payments only', function () {
    $user = User::factory()->create();

    // Today: the current month bucket (Dec 2026).
    chartPaidOrder($user, ['amount' => 500]);
    // Two months ago (Oct 2026): its own monthly bucket.
    chartPaidOrder($user, [
        'amount' => 700,
        'confirmed_at' => now()->subMonths(2),
    ]);
    // Thirteen months ago (Nov 2025): outside every window.
    chartPaidOrder($user, [
        'amount' => 200,
        'confirmed_at' => now()->subMonths(13),
    ]);

    // A pending payment is never revenue.
    $pending = Order::factory()->for($user)->create(['status' => OrderStatus::Ongoing]);
    Payment::factory()->for($pending)->create(['amount' => 999]);

    // A confirmed payment on a cancelled order is a refund, not revenue.
    $cancelled = Order::factory()->for($user)->create(['status' => OrderStatus::Cancelled]);
    Payment::factory()->for($cancelled)->confirmed()->create(['amount' => 888]);

    $this->actingAs(User::factory()->admin()->create())
        ->get('/admin')
        ->assertInertia(
            fn (Assert $page) => $page
                ->where('chart.buckets.0.total', chartPeso(700.0))
                ->where('chart.buckets.1.total', chartPeso(0.0))
                ->where('chart.buckets.2.total', chartPeso(500.0)),
        );

    $this->actingAs(User::factory()->admin()->create())
        ->get('/admin?range=12m')
        ->assertInertia(
            fn (Assert $page) => $page
                ->where('chart.buckets.9.total', chartPeso(700.0))
                ->where('chart.buckets.10.total', chartPeso(0.0))
                ->where('chart.buckets.11.total', chartPeso(500.0)),
        );
});

test('the chart is available as a partial reload on its own', function () {
    $user = User::factory()->create();
    chartPaidOrder($user, ['amount' => 500]);

    $this->actingAs(User::factory()->admin()->create())
        ->get('/admin')
        ->assertInertia(
            fn (Assert $page) => $page
                ->has('chart')
                ->reloadOnly('chart', fn (Assert $reload) => $reload
                    ->has('chart.buckets', 3)
                    ->where('chart.range', '3m')
                    ->missing('revenue')
                    ->missing('cards')),
        );
});
