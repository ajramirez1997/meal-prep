<?php

use App\Enums\Storefront;
use App\Mail\PromotionTestMail;
use App\Models\ContactMessage;
use App\Models\DeliveryArea;
use App\Models\Faq;
use App\Models\Promotion;
use App\Models\PromotionEmailSend;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

/**
 * A complete, valid promotion payload for store/update. The default window
 * starts yesterday and ends in five days, i.e. running right now.
 *
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function promotionPayload(array $overrides = []): array
{
    return [
        'title' => 'Weekend Feast Deal',
        'description' => 'Free delivery on subscription orders this weekend.',
        'discount_type' => 'none',
        'discount_value' => null,
        'starts_at' => now()->subDay()->format('Y-m-d\TH:i'),
        'ends_at' => now()->addDays(5)->format('Y-m-d\TH:i'),
        'active' => true,
        'email_enabled' => false,
        ...$overrides,
    ];
}

/**
 * Staggers a message's created_at (not mass-assignable) so newest-first
 * ordering is deterministic.
 */
function setContactMessageAge(ContactMessage $message, string $age): void
{
    ContactMessage::query()->whereKey($message->getKey())->update(['created_at' => now()->modify($age)]);
}

test('guests are redirected to login from the promotions and contact pages', function () {
    $this->get('/admin/promotions')->assertRedirect(route('login'));
    $this->get('/admin/contact-settings')->assertRedirect(route('login'));
});

test('customers are forbidden on every promotions and contact route', function () {
    $customer = User::factory()->create();
    $promotion = Promotion::factory()->create();
    $area = DeliveryArea::factory()->create();
    $message = ContactMessage::factory()->create(['handled_at' => null]);

    $requests = [
        fn () => $this->actingAs($customer)->get('/admin/promotions'),
        fn () => $this->actingAs($customer)->get('/admin/promotions/create'),
        fn () => $this->actingAs($customer)->post('/admin/promotions', promotionPayload()),
        fn () => $this->actingAs($customer)->get("/admin/promotions/{$promotion->id}/edit"),
        fn () => $this->actingAs($customer)->put("/admin/promotions/{$promotion->id}", promotionPayload()),
        fn () => $this->actingAs($customer)->delete("/admin/promotions/{$promotion->id}"),
        fn () => $this->actingAs($customer)->post("/admin/promotions/{$promotion->id}/send-test"),
        fn () => $this->actingAs($customer)->post("/admin/promotions/{$promotion->id}/toggle-email"),
        fn () => $this->actingAs($customer)->get('/admin/contact-settings'),
        fn () => $this->actingAs($customer)->post('/admin/contact-settings/details', [
            'contact_phone' => '+63 917 000 0000',
        ]),
        fn () => $this->actingAs($customer)->get('/admin/contact-settings/areas'),
        fn () => $this->actingAs($customer)->post('/admin/contact-settings/areas', ['name' => 'Imus', 'fee' => 50]),
        fn () => $this->actingAs($customer)->delete("/admin/contact-settings/areas/{$area->id}"),
        fn () => $this->actingAs($customer)->post("/admin/contact-messages/{$message->id}/toggle-handled"),
    ];

    foreach ($requests as $request) {
        $request()->assertForbidden();
    }

    expect(Promotion::count())->toBe(1)
        ->and(DeliveryArea::count())->toBe(1)
        ->and(ContactMessage::query()->whereNull('handled_at')->count())->toBe(1)
        ->and(Setting::count())->toBe(0);
});

test('the admin promotions index lists promotions newest first with stats and email counts', function () {
    $admin = User::factory()->admin()->create();
    $running = Promotion::factory()->create(['title' => 'Running Deal']);
    $scheduled = Promotion::factory()->scheduled()->create();
    $ended = Promotion::factory()->expired()->create();

    // Deterministic "newest first" ordering.
    Promotion::query()->whereKey($running->id)->update(['created_at' => now()->subHours(1)]);
    Promotion::query()->whereKey($scheduled->id)->update(['created_at' => now()->subHours(2)]);
    Promotion::query()->whereKey($ended->id)->update(['created_at' => now()->subHours(3)]);

    // Phase 5 owns the campaign job, but the counts must read real rows.
    PromotionEmailSend::factory()->create(['promotion_id' => $running->id, 'status' => 'sent']);
    PromotionEmailSend::factory()->create(['promotion_id' => $running->id, 'status' => 'failed']);
    PromotionEmailSend::factory()->create(['promotion_id' => $running->id, 'status' => 'failed']);

    $this->actingAs($admin)->get('/admin/promotions')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('admin/promotions')
            ->has('promotions.data', 3)
            ->where('stats.total', 3)
            ->where('stats.running', 1)
            ->where('stats.scheduled', 1)
            ->where('stats.ended', 1)
            ->where('promotions.data.0.title', 'Running Deal')
            ->where('promotions.data.0.running', true)
            ->where('promotions.data.0.status', 'running')
            ->where('promotions.data.0.sent_count', 1)
            ->where('promotions.data.0.failed_count', 2)
            ->where('promotions.data.1.title', 'Christmas Bundle')
            ->where('promotions.data.1.status', 'scheduled')
            ->where('promotions.data.2.title', 'Back-to-School Promo')
            ->where('promotions.data.2.status', 'ended')
            ->where('promotions.data.2.sent_count', 0)
        );
});

test('the promotion create and edit pages render for admins', function () {
    $admin = User::factory()->admin()->create();
    $promotion = Promotion::factory()->create(['title' => 'Weekend Feast Deal']);

    $this->actingAs($admin)->get('/admin/promotions/create')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('admin/promotion-create'),
        );

    $this->actingAs($admin)->get("/admin/promotions/{$promotion->id}/edit")
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('admin/promotion-edit')
            ->where('promotion.title', 'Weekend Feast Deal')
            ->where('promotion.running', true)
            ->where('promotion.starts_at_local', fn ($value) => is_string($value) && preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}$/', $value) === 1),
        );
});

test('an admin can store a promotion with a percent discount', function () {
    $admin = User::factory()->admin()->create();

    $this->actingAs($admin)
        ->post('/admin/promotions', promotionPayload([
            'discount_type' => 'percent',
            'discount_value' => 15,
            'starts_at' => now()->addDay()->format('Y-m-d\TH:i'),
            'ends_at' => now()->addDays(5)->format('Y-m-d\TH:i'),
        ]))
        ->assertRedirect(route('admin.promotions.index', ['status' => 'created']));

    $promotion = Promotion::query()->where('title', 'Weekend Feast Deal')->firstOrFail();

    expect($promotion->discount_type)->toBe('percent')
        ->and((float) $promotion->discount_value)->toBe(15.0)
        ->and($promotion->active)->toBeTrue()
        ->and($promotion->email_enabled)->toBeFalse()
        ->and($promotion->email_queued_at)->toBeNull();
});

test('a promotion always applies to every storefront (null scope)', function () {
    $admin = User::factory()->admin()->create();

    $this->actingAs($admin)
        ->post('/admin/promotions', promotionPayload())
        ->assertRedirect();

    $promotion = Promotion::query()->where('title', 'Weekend Feast Deal')->firstOrFail();

    expect($promotion->storefronts)->toBeNull();

    // Updating a legacy storefront-scoped row widens it to all sites.
    $promotion->update(['storefronts' => ['onyx']]);

    $this->actingAs($admin)
        ->put("/admin/promotions/{$promotion->id}", promotionPayload())
        ->assertRedirect();

    expect($promotion->refresh()->storefronts)->toBeNull();
});

test('storing a promotion uploads its banner under promotions/ on the public disk', function () {
    Storage::fake('public');
    $admin = User::factory()->admin()->create();

    $this->actingAs($admin)
        ->post('/admin/promotions', promotionPayload([
            'banner' => UploadedFile::fake()->image('banner.jpg'),
        ]))
        ->assertRedirect();

    $promotion = Promotion::query()->where('title', 'Weekend Feast Deal')->firstOrFail();

    expect($promotion->banner_path)->not->toBeNull()
        ->and($promotion->banner_path)->toStartWith('promotions/')
        ->and($promotion->banner_path)->toEndWith('.jpg')
        ->and(Storage::disk('public')->exists((string) $promotion->banner_path))->toBeTrue();
});

test('promotion validation rejects bad payloads', function () {
    $admin = User::factory()->admin()->create();

    // The end must be after the start.
    $this->actingAs($admin)->post('/admin/promotions', promotionPayload([
        'starts_at' => now()->addDays(5)->format('Y-m-d\TH:i'),
        'ends_at' => now()->addDay()->format('Y-m-d\TH:i'),
    ]))->assertInvalid('ends_at');

    // A percentage above 100 is never valid.
    $this->actingAs($admin)->post('/admin/promotions', promotionPayload([
        'discount_type' => 'percent',
        'discount_value' => 150,
    ]))->assertInvalid('discount_value');

    // A percent discount requires a value.
    $this->actingAs($admin)->post('/admin/promotions', promotionPayload([
        'discount_type' => 'percent',
        'discount_value' => null,
    ]))->assertInvalid('discount_value');

    // An oversized title fails.
    $this->actingAs($admin)->post('/admin/promotions', promotionPayload([
        'title' => str_repeat('x', 121),
    ]))->assertInvalid('title');

    expect(Promotion::count())->toBe(0);
});

test('an admin can update a promotion', function () {
    $admin = User::factory()->admin()->create();
    $promotion = Promotion::factory()->create();

    $this->actingAs($admin)
        ->put("/admin/promotions/{$promotion->id}", promotionPayload([
            'title' => 'Renamed Deal',
            'discount_type' => 'fixed',
            'discount_value' => 100,
            'active' => false,
        ]))
        ->assertRedirect(route('admin.promotions.index', ['status' => 'updated']));

    $promotion->refresh();

    expect($promotion->title)->toBe('Renamed Deal')
        ->and($promotion->discount_type)->toBe('fixed')
        ->and((float) $promotion->discount_value)->toBe(100.0)
        ->and($promotion->active)->toBeFalse();
});

test('updating a promotion replaces its banner and deletes the old file', function () {
    Storage::fake('public');
    $admin = User::factory()->admin()->create();

    $this->actingAs($admin)
        ->post('/admin/promotions', promotionPayload([
            'banner' => UploadedFile::fake()->image('first.jpg'),
        ]))
        ->assertRedirect();

    $promotion = Promotion::query()->where('title', 'Weekend Feast Deal')->firstOrFail();
    $oldPath = (string) $promotion->banner_path;

    $this->actingAs($admin)
        ->put("/admin/promotions/{$promotion->id}", promotionPayload([
            'banner' => UploadedFile::fake()->image('second.png'),
        ]))
        ->assertRedirect(route('admin.promotions.index', ['status' => 'updated']));

    $promotion->refresh();

    expect($promotion->banner_path)->not->toBe($oldPath)
        ->and($promotion->banner_path)->toEndWith('.png')
        ->and(Storage::disk('public')->exists($oldPath))->toBeFalse()
        ->and(Storage::disk('public')->exists((string) $promotion->banner_path))->toBeTrue();
});

test('a running promotion cannot be deleted', function () {
    $admin = User::factory()->admin()->create();
    $promotion = Promotion::factory()->create();

    $this->actingAs($admin)->delete("/admin/promotions/{$promotion->id}")
        ->assertRedirect(route('admin.promotions.index', ['status' => 'delete_blocked']));

    expect(Promotion::count())->toBe(1)
        ->and($promotion->refresh()->active)->toBeTrue();
});

test('an ended promotion can be deleted', function () {
    $admin = User::factory()->admin()->create();
    $promotion = Promotion::factory()->expired()->create();

    $this->actingAs($admin)->delete("/admin/promotions/{$promotion->id}")
        ->assertRedirect(route('admin.promotions.index', ['status' => 'deleted']));

    expect(Promotion::query()->whereKey($promotion->id)->exists())->toBeFalse();
});

test('toggle-email queues the promotion the first time it is enabled', function () {
    $admin = User::factory()->admin()->create();
    $promotion = Promotion::factory()->create(['email_enabled' => false, 'email_queued_at' => null]);

    $this->actingAs($admin)->post("/admin/promotions/{$promotion->id}/toggle-email")
        ->assertRedirect(route('admin.promotions.index', ['status' => 'email_on']));

    $promotion->refresh();

    expect($promotion->email_enabled)->toBeTrue()
        ->and($promotion->email_queued_at)->not->toBeNull();

    // Toggling off keeps the queued stamp...
    $this->actingAs($admin)->post("/admin/promotions/{$promotion->id}/toggle-email");
    $promotion->refresh();

    expect($promotion->email_enabled)->toBeFalse()
        ->and($promotion->email_queued_at)->not->toBeNull();

    // ...and toggling back on never moves it.
    $stamp = $promotion->email_queued_at;
    $this->actingAs($admin)->post("/admin/promotions/{$promotion->id}/toggle-email");
    $promotion->refresh();

    expect($promotion->email_enabled)->toBeTrue()
        ->and($promotion->email_queued_at->equalTo($stamp))->toBeTrue();
});

test('send-test emails the promotion to the authenticated admin', function () {
    Mail::fake();
    $admin = User::factory()->admin()->create();
    $promotion = Promotion::factory()->create(['title' => 'Weekend Feast Deal']);

    $this->actingAs($admin)
        ->post("/admin/promotions/{$promotion->id}/send-test")
        ->assertRedirect(route('admin.promotions.index', ['status' => 'test_sent']));

    Mail::assertSent(PromotionTestMail::class, function (PromotionTestMail $mail) use ($admin, $promotion): bool {
        return $mail->hasTo($admin->email) && $mail->promotion->is($promotion);
    });
    Mail::assertSentCount(1);
});

test('saving contact details upserts shared storefront-null rows in the seeder JSON shape', function () {
    $admin = User::factory()->admin()->create();
    $from = '/admin/contact-settings?tab=details';

    $values = [
        'contact_phone' => '+63 917 000 0000',
        'contact_email' => 'hello@example.com',
        'contact_address' => '1 Test Street, Imus, Cavite',
        'opening_hours' => 'Monday to Saturday, 9:00 AM - 5:00 PM',
        'social_facebook' => 'https://facebook.com/example',
        'social_messenger' => 'https://m.me/example',
        'map_query' => 'Aguinaldo Highway, Imus, Cavite',
    ];

    $this->actingAs($admin)
        ->from($from)
        ->post('/admin/contact-settings/details', $values)
        ->assertRedirect($from)
        ->assertSessionHas('success', 'Contact details saved.');

    foreach ($values as $key => $value) {
        // Shared rows (storefront = null) store a JSON array whose first
        // element is the scalar — the exact shape the public reader falls
        // back to.
        expect(Setting::query()->whereNull('storefront')->where('key', $key)->value('value'))
            ->toBe([$value]);
    }

    expect(Setting::query()->whereNull('storefront')->count())->toBe(7)
        ->and(Setting::query()->whereNotNull('storefront')->count())->toBe(0);
});

test('saving twice updates the same shared rows instead of duplicating them', function () {
    $admin = User::factory()->admin()->create();
    $from = '/admin/contact-settings?tab=details';

    $this->actingAs($admin)->from($from)->post('/admin/contact-settings/details', [
        'contact_phone' => '+63 917 000 0101',
    ])->assertRedirect($from);

    $this->actingAs($admin)->from($from)->post('/admin/contact-settings/details', [
        'contact_phone' => '+63 917 000 0202',
    ])->assertRedirect($from);

    expect(Setting::query()->whereNull('storefront')->where('key', 'contact_phone')->value('value'))
        ->toBe(['+63 917 000 0202'])
        ->and(Setting::query()->where('key', 'contact_phone')->count())->toBe(1);
});

test('clearing a detail stores a null value on the shared row', function () {
    $admin = User::factory()->admin()->create();
    $from = '/admin/contact-settings?tab=details';

    $this->actingAs($admin)->from($from)->post('/admin/contact-settings/details', [
        'contact_phone' => '+63 917 000 0000',
    ])->assertRedirect($from);

    $this->actingAs($admin)->from($from)->post('/admin/contact-settings/details', [
        'contact_phone' => '',
    ])->assertRedirect($from);

    expect(Setting::query()->whereNull('storefront')->where('key', 'contact_phone')->value('value'))
        ->toBeNull();
});

test('contact detail validation rejects malformed phones and emails', function () {
    $admin = User::factory()->admin()->create();
    $from = '/admin/contact-settings?tab=details';

    $this->actingAs($admin)->from($from)->post('/admin/contact-settings/details', [
        'contact_phone' => 'call me at nine',
    ])->assertSessionHasErrors('contact_phone');

    $this->actingAs($admin)->from($from)->post('/admin/contact-settings/details', [
        'contact_email' => 'not-an-email',
    ])->assertSessionHasErrors('contact_email');

    expect(Setting::count())->toBe(0);
});

test('the contact page loads the shared details, areas and messages without FAQ data', function () {
    $admin = User::factory()->admin()->create();
    Setting::create(['storefront' => null, 'key' => 'contact_phone', 'value' => ['+63 917 555 0101']]);
    DeliveryArea::factory()->create(['name' => 'Shared Area', 'storefront' => null, 'sort_order' => 1]);
    // Legacy per-storefront rows are not shown by the shared admin.
    DeliveryArea::factory()->create(['name' => 'Onyx Area', 'storefront' => 'onyx', 'sort_order' => 2]);
    // The FAQ editor is retired (FAQs live in Meta's console), but the
    // faqs table and its data are kept — they are simply never exposed.
    Faq::factory()->create(['question' => 'What is on your menu?']);
    ContactMessage::factory()->create(['storefront' => Storefront::Onyx, 'handled_at' => null]);

    $this->actingAs($admin)->get('/admin/contact-settings?tab=areas')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('admin/contact')
            ->where('tab', 'areas')
            ->has('areas', 1)
            ->where('areas.0.name', 'Shared Area')
            ->has('messages', 1)
            ->missing('faqs')
            ->where('unreadCount', 1)
            // The details prop always carries the shared values, whatever
            // the active tab.
            ->where('details.contact_phone', '+63 917 555 0101'),
        );

    expect(Faq::count())->toBe(1);
});

test('an admin can add, update and delete delivery areas', function () {
    $admin = User::factory()->admin()->create();
    $from = '/admin/contact-settings?tab=areas';

    $this->actingAs($admin)->from($from)->post('/admin/contact-settings/areas', [
        'name' => 'General Trias',
        'province' => 'Cavite',
        'fee' => 90,
        'active' => '1',
    ])->assertRedirect($from)->assertSessionHas('success', 'Delivery area saved.');

    $area = DeliveryArea::query()->where('name', 'General Trias')->firstOrFail();

    expect($area->storefront)->toBeNull()
        ->and((float) $area->fee)->toBe(90.0)
        ->and($area->active)->toBeTrue();

    $this->actingAs($admin)->from($from)->post('/admin/contact-settings/areas', [
        'id' => $area->id,
        'name' => 'General Trias City',
        'province' => 'Cavite',
        'fee' => 95.5,
        'active' => '0',
    ])->assertRedirect($from);

    $area->refresh();

    expect($area->name)->toBe('General Trias City')
        ->and((float) $area->fee)->toBe(95.5)
        ->and($area->active)->toBeFalse()
        // Editing never moves a row between scopes.
        ->and($area->storefront)->toBeNull();

    $this->actingAs($admin)->from($from)->delete("/admin/contact-settings/areas/{$area->id}")
        ->assertRedirect($from)->assertSessionHas('success', 'Delivery area deleted.');

    expect(DeliveryArea::query()->whereKey($area->id)->exists())->toBeFalse();
});

test('a storefront key on the payload is ignored — areas are always shared', function () {
    $admin = User::factory()->admin()->create();
    $from = '/admin/contact-settings?tab=areas';

    $this->actingAs($admin)->from($from)->post('/admin/contact-settings/areas', [
        'name' => 'Sunny Exclusive',
        'province' => 'Cavite',
        'fee' => 60,
        'active' => '1',
        'storefront' => 'sunny',
    ])->assertRedirect($from);

    $area = DeliveryArea::query()->where('name', 'Sunny Exclusive')->firstOrFail();

    expect($area->storefront)->toBeNull();
});

test('area validation rejects bad fees and names', function () {
    $admin = User::factory()->admin()->create();
    $from = '/admin/contact-settings?tab=areas';
    $payload = ['name' => 'Imus', 'province' => 'Cavite', 'fee' => 50, 'active' => '1'];

    $this->actingAs($admin)->from($from)->post('/admin/contact-settings/areas', [...$payload, 'fee' => 20000])
        ->assertSessionHasErrors('fee');

    $this->actingAs($admin)->from($from)->post('/admin/contact-settings/areas', [...$payload, 'fee' => -1])
        ->assertSessionHasErrors('fee');

    $this->actingAs($admin)->from($from)->post('/admin/contact-settings/areas', [...$payload, 'name' => ''])
        ->assertSessionHasErrors('name');

    $this->actingAs($admin)->from($from)->post('/admin/contact-settings/areas', [...$payload, 'name' => str_repeat('x', 81)])
        ->assertSessionHasErrors('name');

    expect(DeliveryArea::count())->toBe(0);
});

test('marking handled toggles handled_at on and off', function () {
    $admin = User::factory()->admin()->create();
    $message = ContactMessage::factory()->create(['handled_at' => null]);

    $this->actingAs($admin)->post("/admin/contact-messages/{$message->id}/toggle-handled")
        ->assertRedirect()
        ->assertSessionHas('success', 'Message marked as handled.');

    expect($message->refresh()->handled_at)->not->toBeNull();

    $this->actingAs($admin)->post("/admin/contact-messages/{$message->id}/toggle-handled")
        ->assertRedirect()
        ->assertSessionHas('success', 'Message marked as unhandled.');

    expect($message->refresh()->handled_at)->toBeNull();
});

test('the inbox lists every message newest first in one shared list', function () {
    $admin = User::factory()->admin()->create();
    $oldest = ContactMessage::factory()->create(['storefront' => Storefront::Onyx, 'handled_at' => now()]);
    $middle = ContactMessage::factory()->create(['storefront' => Storefront::Leaf, 'handled_at' => null]);
    $newest = ContactMessage::factory()->create(['storefront' => Storefront::Onyx, 'handled_at' => null]);

    setContactMessageAge($oldest, '-3 days');
    setContactMessageAge($middle, '-2 days');
    setContactMessageAge($newest, '-1 day');

    $this->actingAs($admin)->get('/admin/contact-settings?tab=inbox')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('tab', 'inbox')
            ->has('messages', 3)
            ->where('messages.0.id', $newest->id)
            ->where('messages.0.handled', false)
            ->where('messages.1.id', $middle->id)
            ->where('messages.2.id', $oldest->id)
            ->where('messages.2.handled', true)
            ->where('unreadCount', 2),
        );
});

test('the retired admin FAQ editor routes are gone but the data is kept', function () {
    $admin = User::factory()->admin()->create();

    // The client moved FAQs to Meta's Messenger console, so every admin
    // FAQ route was removed — nothing answers on /admin/faqs anymore.
    $this->actingAs($admin)->get('/admin/faqs')->assertNotFound();
    $this->actingAs($admin)->post('/admin/faqs', [
        'question' => 'Q?',
        'answer' => 'A.',
    ])->assertNotFound();
    $this->actingAs($admin)->put('/admin/faqs/1', [
        'question' => 'Q?',
        'answer' => 'A.',
    ])->assertNotFound();
    $this->actingAs($admin)->delete('/admin/faqs/1')->assertNotFound();

    // The faqs table itself stays in the database, untouched.
    expect(Faq::count())->toBe(0);

    Faq::factory()->create(['question' => 'Kept for history']);

    expect(Faq::query()->where('question', 'Kept for history')->exists())->toBeTrue();
});
