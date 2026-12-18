<?php

use App\Mail\PromotionAnnouncementMail;
use App\Models\Promotion;
use App\Models\PromotionEmailSend;
use App\Models\User;
use Illuminate\Support\Facades\Mail;

beforeEach(function () {
    Mail::fake();
});

it('emails exactly the verified opted-in customers once a queued promotion starts', function () {
    $promotion = Promotion::factory()->create([
        'active' => true,
        'email_enabled' => true,
        'starts_at' => now()->subHour(),
        'ends_at' => now()->addDay(),
    ]);

    $subscriber = User::factory()->optedIn()->create();
    User::factory()->create(); // verified, never opted in
    User::factory()->unverified()->optedIn()->create();

    $this->artisan('promotions:send-emails')->assertSuccessful();

    Mail::assertSent(PromotionAnnouncementMail::class, 1);
    Mail::assertSent(PromotionAnnouncementMail::class, fn (PromotionAnnouncementMail $mail) => $mail->hasTo($subscriber->email));

    expect(PromotionEmailSend::query()->where('promotion_id', $promotion->id)->count())->toBe(1)
        ->and(PromotionEmailSend::query()->where('status', 'sent')->count())->toBe(1)
        ->and(PromotionEmailSend::query()->where('user_id', $subscriber->id)->first()->sent_at)->not->toBeNull();
});

it('never emails anyone twice — a second run is a no-op', function () {
    Promotion::factory()->create([
        'active' => true,
        'email_enabled' => true,
        'starts_at' => now()->subHour(),
        'ends_at' => now()->addDay(),
    ]);

    User::factory()->optedIn()->count(2)->create();

    $this->artisan('promotions:send-emails')->assertSuccessful();
    $this->artisan('promotions:send-emails')->assertSuccessful();

    Mail::assertSent(PromotionAnnouncementMail::class, 2);
});

it('does not email for a promotion that ended before its campaign ran', function () {
    Promotion::factory()->create([
        'active' => true,
        'email_enabled' => true,
        'starts_at' => now()->subDays(3),
        'ends_at' => now()->subDay(),
    ]);

    User::factory()->optedIn()->create();

    $this->artisan('promotions:send-emails')->assertSuccessful();

    Mail::assertNothingSent();
    expect(PromotionEmailSend::query()->count())->toBe(0);
});
