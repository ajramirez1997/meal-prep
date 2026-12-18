<?php

use App\Enums\Storefront;
use App\Models\ContactMessage;
use App\Models\DeliveryArea;
use App\Models\Setting;
use Inertia\Testing\AssertableInertia as Assert;

test('contact page renders for each storefront with its own settings', function () {
    Setting::create(['storefront' => 'onyx', 'key' => 'contact_phone', 'value' => ['+63 917 555 0101']]);
    Setting::create(['storefront' => 'leaf', 'key' => 'contact_phone', 'value' => ['+63 917 555 0202']]);
    Setting::create(['storefront' => 'sunny', 'key' => 'contact_phone', 'value' => ['+63 917 555 0303']]);

    $this->get('/onyx/contact')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('site/contact')
            ->where('site.key', 'onyx')
            ->where('contact.phone', '+63 917 555 0101'),
        );

    $this->get('/leaf/contact')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('site/contact')
            ->where('site.key', 'leaf')
            ->where('contact.phone', '+63 917 555 0202'),
        );

    $this->get('/sunny/contact')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('site/contact')
            ->where('site.key', 'sunny')
            ->where('contact.phone', '+63 917 555 0303'),
        );
});

test('contact settings fall back to the global row', function () {
    Setting::create(['storefront' => null, 'key' => 'contact_email', 'value' => ['hello@example.com']]);

    $this->get('/sunny/contact')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('site.key', 'sunny')
            ->where('contact.email', 'hello@example.com'),
        );
});

test('delivery areas are scoped to the storefront with formatted fees', function () {
    DeliveryArea::factory()->create(['storefront' => 'onyx', 'name' => 'Imus', 'fee' => 50, 'sort_order' => 1]);
    DeliveryArea::factory()->create(['storefront' => null, 'name' => 'Bacoor', 'fee' => 75.5, 'sort_order' => 2]);
    DeliveryArea::factory()->create(['storefront' => 'leaf', 'name' => 'Leaf Only', 'sort_order' => 3]);
    DeliveryArea::factory()->create(['storefront' => 'onyx', 'name' => 'Closed Area', 'active' => false, 'sort_order' => 0]);

    $this->get('/onyx/contact')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->has('areas', 2)
            ->where('areas.0.name', 'Imus')
            ->where('areas.0.fee', '₱50.00')
            ->where('areas.1.name', 'Bacoor')
            ->where('areas.1.fee', '₱75.50'),
        );
});

test('a valid submission stores a message for the storefront and redirects', function () {
    $response = $this->post('/onyx/contact', [
        'name' => 'Juan Dela Cruz',
        'email' => 'juan@example.com',
        'phone' => '+63 917 555 0101',
        'message' => 'Do you deliver to General Trias on Sundays?',
    ]);

    $response->assertRedirect('/onyx/contact?sent=1');
    $response->assertSessionHas('status', 'sent');

    expect(ContactMessage::count())->toBe(1);

    $message = ContactMessage::query()->firstOrFail();

    expect($message->name)->toBe('Juan Dela Cruz')
        ->and($message->email)->toBe('juan@example.com')
        ->and($message->phone)->toBe('+63 917 555 0101')
        ->and($message->storefront)->toBe(Storefront::Onyx)
        ->and($message->handled_at)->toBeNull();
});

test('submissions record the storefront they were sent from', function () {
    $payload = [
        'name' => 'Maria Santos',
        'email' => 'maria@example.com',
        'message' => 'Are the calorie plans customizable?',
    ];

    $this->post('/leaf/contact', $payload)->assertRedirect();
    $this->post('/sunny/contact', $payload)->assertRedirect();

    expect(ContactMessage::count())->toBe(2)
        ->and(ContactMessage::query()->where('storefront', Storefront::Leaf)->count())->toBe(1)
        ->and(ContactMessage::query()->where('storefront', Storefront::Sunny)->count())->toBe(1)
        // Phone is optional.
        ->and(ContactMessage::query()->firstOrFail()->phone)->toBeNull();
});

test('missing required fields fail validation and store nothing', function () {
    $cases = [
        ['email' => 'juan@example.com', 'message' => 'A message long enough to pass.'],
        ['name' => 'Juan Dela Cruz', 'message' => 'A message long enough to pass.'],
        ['name' => 'Juan Dela Cruz', 'email' => 'juan@example.com'],
    ];

    foreach ($cases as $payload) {
        $this->from('/onyx/contact')->post('/onyx/contact', $payload)
            ->assertRedirect('/onyx/contact')
            ->assertSessionHasErrors();
    }

    expect(ContactMessage::count())->toBe(0);
});

test('a too-short message and a malformed phone are rejected', function () {
    $this->post('/onyx/contact', [
        'name' => 'Juan Dela Cruz',
        'email' => 'juan@example.com',
        'message' => 'short',
    ])->assertSessionHasErrors('message');

    $this->post('/onyx/contact', [
        'name' => 'Juan Dela Cruz',
        'email' => 'juan@example.com',
        'phone' => 'call me at nine',
        'message' => 'A message long enough to pass.',
    ])->assertSessionHasErrors('phone');

    expect(ContactMessage::count())->toBe(0);
});

test('a filled honeypot is silently discarded', function () {
    $response = $this->post('/onyx/contact', [
        'name' => 'Bad Bot',
        'email' => 'bot@example.com',
        'message' => 'Buy my products now please.',
        'website' => 'https://spam.example.com',
    ]);

    // Success-like redirect so bots do not learn the field is a trap.
    $response->assertRedirect('/onyx/contact?sent=1');
    $response->assertSessionHas('status', 'sent');
    $response->assertSessionHasNoErrors();

    expect(ContactMessage::count())->toBe(0);
});

test('the contact form is rate limited per ip', function () {
    $payload = [
        'name' => 'Juan Dela Cruz',
        'email' => 'juan@example.com',
        'message' => 'A message long enough to pass.',
    ];

    foreach (range(1, 5) as $attempt) {
        $this->post('/onyx/contact', $payload)->assertRedirect();
    }

    // The 6th submission within a minute from the same IP is blocked.
    $this->post('/onyx/contact', $payload)->assertStatus(429);
});
