<?php

use Inertia\Testing\AssertableInertia as Assert;

test('shared site prop exposes palette and fonts', function () {
    $this->get('/onyx')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->has('site.palette')
            ->has('site.fonts')
            ->where('site.palette.accent', '#2F6BFF')
            ->where('site.palette.bg', '#0A0D14')
            ->where('site.fonts.display', 'Playfair Display')
            ->where('site.fonts.body', 'Inter'),
        );
});

test('shared site prop exposes nav labels and order style', function () {
    $this->get('/leaf')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->has('site.nav')
            ->where('site.nav.menu', 'Plans')
            ->where('site.order_style', 'calorie'),
        );
});
