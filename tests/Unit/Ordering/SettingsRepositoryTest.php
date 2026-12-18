<?php

use App\Models\Setting;
use App\Support\SettingsRepository;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

it('prefers the storefront-specific row over the global one', function () {
    Setting::create(['storefront' => null, 'key' => 'cutoff_time', 'value' => ['17:00']]);
    Setting::create(['storefront' => 'onyx', 'key' => 'cutoff_time', 'value' => ['16:30']]);

    $settings = new SettingsRepository;

    expect($settings->get('cutoff_time', 'onyx'))->toBe('16:30')
        ->and($settings->get('cutoff_time', 'leaf'))->toBe('17:00')
        ->and($settings->get('cutoff_time'))->toBe('17:00');
});

it('unwraps single-value settings to their scalar', function () {
    Setting::create(['storefront' => null, 'key' => 'outside_zone_fee', 'value' => [250]]);

    expect((new SettingsRepository)->get('outside_zone_fee'))->toBe(250);
});

it('keeps list settings as lists', function () {
    Setting::create(['storefront' => null, 'key' => 'closed_weekdays', 'value' => [0]]);
    Setting::create([
        'storefront' => null,
        'key' => 'delivery_window_options',
        'value' => ['9:00 AM - 11:00 AM', '4:00 PM - 6:00 PM'],
    ]);

    $settings = new SettingsRepository;

    expect($settings->get('closed_weekdays'))->toBe([0])
        ->and($settings->get('delivery_window_options'))->toBe(['9:00 AM - 11:00 AM', '4:00 PM - 6:00 PM']);
});

it('returns the default for missing keys', function () {
    $settings = new SettingsRepository;

    expect($settings->get('outside_zone_fee'))->toBeNull()
        ->and($settings->get('outside_zone_fee', null, 250))->toBe(250);
});

it('caches reads per key to avoid duplicate queries', function () {
    Setting::create(['storefront' => null, 'key' => 'cutoff_time', 'value' => ['17:00']]);

    $settings = new SettingsRepository;

    DB::enableQueryLog();
    $settings->get('cutoff_time');
    $settings->get('cutoff_time');
    $queryCount = count(DB::getQueryLog());
    DB::disableQueryLog();

    expect($queryCount)->toBe(1);
});

it('re-reads after a flush', function () {
    Setting::create(['storefront' => null, 'key' => 'cutoff_time', 'value' => ['17:00']]);

    $settings = new SettingsRepository;

    expect($settings->get('cutoff_time'))->toBe('17:00');

    Setting::query()->where('key', 'cutoff_time')->update(['value' => json_encode(['18:00'])]);

    expect($settings->get('cutoff_time'))->toBe('17:00');

    $settings->flush();

    expect($settings->get('cutoff_time'))->toBe('18:00');
});

it('reads settings through the string helper', function () {
    Setting::create(['storefront' => null, 'key' => 'cutoff_time', 'value' => ['17:00']]);
    Setting::create(['storefront' => null, 'key' => 'closed_weekdays', 'value' => [0]]);

    $settings = new SettingsRepository;

    expect($settings->string('cutoff_time'))->toBe('17:00')
        ->and($settings->string('closed_weekdays'))->toBeNull()
        ->and($settings->string('missing_key', null, '17:00'))->toBe('17:00');
});
