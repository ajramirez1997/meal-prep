<?php

/*
|--------------------------------------------------------------------------
| Storefront configuration
|--------------------------------------------------------------------------
|
| One entry per demo storefront. Brand name, colors, fonts, logo and copy
| live here so they are easy to change, and each site can move to its own
| domain later by filling in "domain" (routes and assets switch over).
|
| The palette maps to CSS variables consumed by the Tailwind theme, e.g.
| --color-bg, --color-accent. "order_style" drives the ordering flow:
| menu = pick dishes, calorie = pick a calorie target,
| hybrid = customer chooses per order.
|
*/

return [

    'default' => 'onyx',

    'sites' => [

        'onyx' => [
            'key' => 'onyx',
            'name' => 'Onyx Table',
            'path' => 'onyx',
            'domain' => null,
            'order_style' => 'menu',
            'logo' => 'ONYX TABLE',
            'tagline' => 'Chef-crafted meals, delivered polished.',
            'nav' => [
                'home' => 'Home',
                'menu' => 'Menu',
                'contact' => 'Contact Us',
            ],
            'palette' => [
                'bg' => '#0A0D14',
                'surface' => '#121722',
                'accent' => '#2F6BFF',
                'accent-strong' => '#1E4FCC',
                'on-accent' => '#FFFFFF',
                'text' => '#F4F6FB',
                'muted' => '#9AA3B8',
                'cream' => '#F4F6FB',
            ],
            'fonts' => [
                'display' => 'Playfair Display',
                'body' => 'Inter',
            ],
            'hero' => [
                'heading_line_1' => 'FINE DINING',
                'heading_line_2' => 'AT YOUR TABLE',
                'intro' => 'Restaurant-grade meals prepared by our chefs, chilled and delivered to your door. Heat, plate, impress.',
            ],
        ],

        'leaf' => [
            'key' => 'leaf',
            'name' => 'Leaf & Measure',
            'path' => 'leaf',
            'domain' => null,
            'order_style' => 'calorie',
            'logo' => 'Leaf & Measure',
            'tagline' => 'Your calories, counted and delicious.',
            'nav' => [
                'home' => 'Home',
                'menu' => 'Plans',
                'contact' => 'Contact Us',
            ],
            'palette' => [
                'bg' => '#F7F5EC',
                'surface' => '#FFFFFF',
                'accent' => '#1F5C3A',
                'accent-strong' => '#17452C',
                'on-accent' => '#FFFFFF',
                'text' => '#1C2B22',
                'muted' => '#5F6F64',
                'cream' => '#F7F5EC',
            ],
            'fonts' => [
                'display' => 'Nunito',
                'body' => 'Nunito',
            ],
            'hero' => [
                'heading_line_1' => 'EAT WELL,',
                'heading_line_2' => 'STAY MEASURED',
                'intro' => 'Pick a calorie target and we build your meals around it. Fresh ingredients, honest macros, zero guesswork.',
            ],
        ],

        'sunny' => [
            'key' => 'sunny',
            'name' => 'Sunny Crate',
            'path' => 'sunny',
            'domain' => null,
            'order_style' => 'hybrid',
            'logo' => 'SUNNY CRATE',
            'tagline' => 'Pick your dishes or let the plan pick you.',
            'nav' => [
                'home' => 'Home',
                'menu' => 'Menu & Plans',
                'contact' => 'Contact Us',
            ],
            'palette' => [
                'bg' => '#FFF9EE',
                'surface' => '#FFFFFF',
                'accent' => '#FF7A1A',
                'accent-strong' => '#E86A0C',
                'on-accent' => '#FFFFFF',
                'text' => '#3A2410',
                'muted' => '#8A7460',
                'cream' => '#FFC531',
            ],
            'fonts' => [
                'display' => 'Baloo 2',
                'body' => 'Nunito',
            ],
            'hero' => [
                'heading_line_1' => 'SUNSHINE IN',
                'heading_line_2' => 'EVERY CRATE',
                'intro' => 'Build your own box of lunches and dinners, or follow a calorie plan. Bright food for busy days.',
            ],
        ],

    ],

];
