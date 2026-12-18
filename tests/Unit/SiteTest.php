<?php

use App\Support\Site;

test('resolve returns null for an unknown prefix', function () {
    expect(Site::resolve('not-a-site'))->toBeNull();
});

test('resolve returns the known storefront with its config', function () {
    $site = Site::resolve('leaf');

    expect($site)->toBeInstanceOf(Site::class)
        ->and($site?->key())->toBe('leaf')
        ->and($site?->name())->toBe('Leaf & Measure')
        ->and($site?->path())->toBe('leaf')
        ->and($site?->orderStyle())->toBe('calorie')
        ->and($site?->palette()['bg'])->toBe('#F7F5EC');
});

test('resolve also accepts a site key', function () {
    $site = Site::resolve('sunny');

    expect($site)->toBeInstanceOf(Site::class)
        ->and($site?->name())->toBe('Sunny Crate');
});

test('all returns every configured site', function () {
    $sites = Site::all();

    expect($sites)->toHaveCount(3)
        ->and(array_map(fn (Site $site) => $site->key(), $sites))
        ->toBe(['onyx', 'leaf', 'sunny']);
});
