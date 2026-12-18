<?php

use App\Enums\MealSelection;
use App\Enums\MealSlot;
use App\Models\BusinessClosure;
use App\Models\Setting;
use App\Services\Ordering\DeliveryPlan;
use App\Services\Ordering\DeliverySchedule;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;

uses(RefreshDatabase::class);

afterEach(function () {
    Carbon::setTestNow();
});

it('generates one plan per day per meal slot', function () {
    $plans = (new DeliverySchedule)->generate(
        CarbonImmutable::parse('2026-01-05', 'Asia/Manila'),
        3,
        MealSelection::Both,
    );

    expect($plans)->toHaveCount(6)
        ->and($plans[0])->toBeInstanceOf(DeliveryPlan::class)
        ->and($plans[0]->date->toDateString())->toBe('2026-01-05')
        ->and($plans[0]->slot)->toBe(MealSlot::Lunch)
        ->and($plans[1]->slot)->toBe(MealSlot::Dinner)
        ->and($plans[2]->date->toDateString())->toBe('2026-01-06')
        ->and($plans[5]->date->toDateString())->toBe('2026-01-07');
});

it('honours lunch-only and dinner-only selections', function () {
    $schedule = new DeliverySchedule;
    $start = CarbonImmutable::parse('2026-01-05', 'Asia/Manila');

    $lunch = $schedule->generate($start, 2, MealSelection::Lunch);
    $dinner = $schedule->generate($start, 2, MealSelection::Dinner);

    expect($lunch)->toHaveCount(2)
        ->and($lunch[0]->slot)->toBe(MealSlot::Lunch)
        ->and($lunch[1]->slot)->toBe(MealSlot::Lunch)
        ->and($dinner)->toHaveCount(2)
        ->and($dinner[0]->slot)->toBe(MealSlot::Dinner);
});

it('skips business closure dates', function () {
    BusinessClosure::factory()->create(['date' => '2026-01-06', 'storefront' => null]);

    $plans = (new DeliverySchedule)->generate(
        CarbonImmutable::parse('2026-01-05', 'Asia/Manila'),
        3,
        MealSelection::Lunch,
    );

    expect(array_map(
        fn (DeliveryPlan $plan) => $plan->date->toDateString(),
        $plans,
    ))->toBe(['2026-01-05', '2026-01-07', '2026-01-08']);
});

it('applies storefront-specific closures only to that site', function () {
    BusinessClosure::factory()->create(['date' => '2026-01-06', 'storefront' => 'onyx']);

    $schedule = new DeliverySchedule;
    $start = CarbonImmutable::parse('2026-01-06', 'Asia/Manila');

    $onyx = $schedule->generate($start, 1, MealSelection::Lunch, 'onyx');
    $leaf = $schedule->generate($start, 1, MealSelection::Lunch, 'leaf');

    expect($onyx[0]->date->toDateString())->toBe('2026-01-07')
        ->and($leaf[0]->date->toDateString())->toBe('2026-01-06');
});

it('skips weekdays closed by the settings', function () {
    // 0 = Sunday.
    Setting::create(['storefront' => null, 'key' => 'closed_weekdays', 'value' => [0]]);

    // Friday 2026-01-02: the Sunday after is skipped, Monday fills in.
    $plans = (new DeliverySchedule)->generate(
        CarbonImmutable::parse('2026-01-02', 'Asia/Manila'),
        3,
        MealSelection::Lunch,
    );

    expect(array_map(
        fn (DeliveryPlan $plan) => $plan->date->toDateString(),
        $plans,
    ))->toBe(['2026-01-02', '2026-01-03', '2026-01-05']);
});

it('lets a storefront override the closed weekdays', function () {
    Setting::create(['storefront' => null, 'key' => 'closed_weekdays', 'value' => [0]]);
    Setting::create(['storefront' => 'onyx', 'key' => 'closed_weekdays', 'value' => [0, 6]]);

    $schedule = new DeliverySchedule;
    $saturday = CarbonImmutable::parse('2026-01-03', 'Asia/Manila');

    $onyx = $schedule->generate($saturday, 1, MealSelection::Lunch, 'onyx');
    $leaf = $schedule->generate($saturday, 1, MealSelection::Lunch, 'leaf');

    expect($onyx[0]->date->toDateString())->toBe('2026-01-05')
        ->and($leaf[0]->date->toDateString())->toBe('2026-01-03');
});

it('does not close weekends unless the settings say so', function () {
    $plans = (new DeliverySchedule)->generate(
        CarbonImmutable::parse('2026-01-03', 'Asia/Manila'),
        2,
        MealSelection::Lunch,
    );

    expect(array_map(
        fn (DeliveryPlan $plan) => $plan->date->toDateString(),
        $plans,
    ))->toBe(['2026-01-03', '2026-01-04']);
});

it('suggests tomorrow when ordering before the cutoff', function () {
    Carbon::setTestNow(CarbonImmutable::parse('2026-01-15 16:59', 'Asia/Manila'));

    expect(DeliverySchedule::suggestStartDate()->toDateString())->toBe('2026-01-16');
});

it('suggests the day after tomorrow at or after the cutoff', function () {
    Carbon::setTestNow(CarbonImmutable::parse('2026-01-15 17:00', 'Asia/Manila'));

    expect(DeliverySchedule::suggestStartDate()->toDateString())->toBe('2026-01-17');
});

it('suggests from the configured cutoff time', function () {
    Setting::create(['storefront' => null, 'key' => 'cutoff_time', 'value' => ['12:00']]);

    Carbon::setTestNow(CarbonImmutable::parse('2026-01-15 12:30', 'Asia/Manila'));

    expect(DeliverySchedule::suggestStartDate()->toDateString())->toBe('2026-01-17');
});

it('refuses to schedule zero days', function () {
    expect(fn () => (new DeliverySchedule)->generate(
        CarbonImmutable::parse('2026-01-05', 'Asia/Manila'),
        0,
        MealSelection::Lunch,
    ))->toThrow(InvalidArgumentException::class);
});

it('gives up when the kitchen is closed every day', function () {
    Setting::create([
        'storefront' => null,
        'key' => 'closed_weekdays',
        'value' => [0, 1, 2, 3, 4, 5, 6],
    ]);

    expect(fn () => (new DeliverySchedule)->generate(
        CarbonImmutable::parse('2026-01-05', 'Asia/Manila'),
        5,
        MealSelection::Lunch,
    ))->toThrow(RuntimeException::class);
});
