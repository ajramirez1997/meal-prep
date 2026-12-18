<?php

use Inertia\Testing\AssertableInertia as Assert;
use Laravel\Fortify\Features;

test('login screen renders with the shared sites map', function () {
    $this->get('/login')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('auth/login')
            ->has('sites', 3)
            ->has('sites.onyx')
            ->has('sites.leaf')
            ->has('sites.sunny'),
        );
});

test('the sites prop carries each storefront palette, fonts and logo for theming', function () {
    $this->get('/login?site=onyx')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('auth/login')
            ->where('sites.onyx.name', 'Onyx Table')
            ->where('sites.onyx.path', 'onyx')
            ->where('sites.onyx.logo', 'ONYX TABLE')
            ->where('sites.onyx.palette.bg', '#0A0D14')
            ->where('sites.onyx.palette.accent', '#2F6BFF')
            ->where('sites.onyx.fonts.display', 'Playfair Display')
            ->where('sites.leaf.palette.accent', '#1F5C3A')
            ->where('sites.sunny.palette.accent', '#FF7A1A'),
        );
});

test('registration screen renders with the site context available', function () {
    $this->skipUnlessFortifyHas(Features::registration());

    $this->get('/register?site=sunny')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('auth/register')
            ->where('sites.sunny.name', 'Sunny Crate')
            ->where('sites.sunny.path', 'sunny'),
        );
});
