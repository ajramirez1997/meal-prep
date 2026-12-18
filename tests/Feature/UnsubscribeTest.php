<?php

use App\Mail\PromotionAnnouncementMail;
use App\Models\Promotion;
use App\Models\PromotionEmailSend;
use App\Models\User;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\URL;

beforeEach(function () {
    Mail::fake();
});

it('clears marketing consent when a valid signed unsubscribe link is visited', function () {
    $user = User::factory()->optedIn()->create();
    $url = URL::temporarySignedRoute('unsubscribe', now()->addDays(30), ['user' => $user->getKey()]);

    $this->get($url)->assertOk();

    expect($user->fresh()->marketing_opt_in_at)->toBeNull();
});

it('changes nothing when the unsubscribe signature is tampered with', function () {
    $user = User::factory()->optedIn()->create();
    $url = URL::temporarySignedRoute('unsubscribe', now()->addDays(30), ['user' => $user->getKey()]);

    $this->get($url.'x')->assertOk();

    expect($user->fresh()->marketing_opt_in_at)->not->toBeNull();
});

it('no longer emails a customer in later campaigns after they unsubscribe', function () {
    $promotion = Promotion::factory()->create([
        'active' => true,
        'email_enabled' => true,
        'starts_at' => now()->subHour(),
        'ends_at' => now()->addDay(),
    ]);

    $subscriber = User::factory()->optedIn()->create();

    $this->artisan('promotions:send-emails')->assertSuccessful();
    Mail::assertSent(PromotionAnnouncementMail::class, 1);

    $unsubscribeUrl = URL::temporarySignedRoute('unsubscribe', now()->addDays(30), ['user' => $subscriber->getKey()]);
    $this->get($unsubscribeUrl)->assertOk();
    expect($subscriber->fresh()->marketing_opt_in_at)->toBeNull();

    // A later campaign (a different promotion reaching its start) must
    // respect the opt-out recorded through the email link.
    Promotion::factory()->create([
        'active' => true,
        'email_enabled' => true,
        'starts_at' => now()->subMinutes(30),
        'ends_at' => now()->addDays(2),
    ]);

    $this->artisan('promotions:send-emails')->assertSuccessful();

    Mail::assertSent(PromotionAnnouncementMail::class, 1);
    expect(PromotionEmailSend::query()->where('promotion_id', $promotion->id)->count())->toBe(1)
        ->and(PromotionEmailSend::query()->count())->toBe(1);
});
