<?php

use Inertia\Testing\AssertableInertia as Assert;

test('onyx storefront resolves and shares its site prop', function () {
    $this->get('/onyx')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('site/home')
            ->has('site')
            ->where('site.key', 'onyx')
            ->where('site.name', 'Onyx Table')
            ->where('site.path', 'onyx'),
        );
});

test('leaf storefront resolves and shares its site prop', function () {
    $this->get('/leaf')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('site/home')
            ->has('site')
            ->where('site.key', 'leaf')
            ->where('site.name', 'Leaf & Measure')
            ->where('site.path', 'leaf'),
        );
});

test('sunny storefront resolves and shares its site prop', function () {
    $this->get('/sunny')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('site/home')
            ->has('site')
            ->where('site.key', 'sunny')
            ->where('site.name', 'Sunny Crate')
            ->where('site.path', 'sunny'),
        );
});

test('storefront menu placeholder resolves under a site prefix', function () {
    $this->get('/onyx/menu-plans')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('site/menu-plans')
            ->where('site.key', 'onyx'),
        );
});

test('storefront contact placeholder resolves under a site prefix', function () {
    $this->get('/leaf/contact')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('site/contact')
            ->where('site.key', 'leaf'),
        );
});

test('unknown site prefix returns 404', function () {
    $this->get('/unknown-site')->assertNotFound();
});

test('launcher page renders with all sites', function () {
    $this->get('/')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('welcome')
            ->has('sites', 3)
            ->has('sites.0.key')
            ->has('sites.0.tagline'),
        );
});
