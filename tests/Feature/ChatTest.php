<?php

use App\Models\ChatConversation;
use App\Models\ChatMessage;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

uses(RefreshDatabase::class);

const TEST_GUEST_TOKEN = 'abcdef1234567890';

beforeEach(function () {
    // Neutralize any local .env Facebook credentials; tests that need the
    // Page configured set exactly what they assert below.
    config()->set('services.facebook', [
        'page_id' => null,
        'token' => null,
        'app_secret' => null,
        'verify_token' => null,
    ]);

    // The relay never sends anything on its own: every Graph API call has
    // to be asserted explicitly by the test that expects it.
    Http::fake();

    // The inline throttle:30,1 limiter counts against the array cache,
    // which can survive between tests in one process.
    Cache::store()->clear();
});

test('a guest can post a message and gets the conversation state back', function () {
    $response = $this->postJson('/onyx/chat/messages', [
        'body' => 'Do you deliver to Quezon City?',
        'guest_token' => TEST_GUEST_TOKEN,
    ])->assertOk();

    $conversationId = $response->json('conversation_id');

    expect($conversationId)->toBeInt()
        ->and($response->json('psid_linked'))->toBeFalse()
        ->and($response->json('continue_url'))->toBeNull();

    $conversation = ChatConversation::query()->where('guest_token', TEST_GUEST_TOKEN)->sole();

    expect($conversation->id)->toBe($conversationId)
        ->and($conversation->user_id)->toBeNull()
        ->and($conversation->psid)->toBeNull()
        ->and($conversation->last_message_at)->not->toBeNull();

    $message = $conversation->messages()->sole();

    expect($message->direction)->toBe(ChatMessage::DIRECTION_SITE)
        ->and($message->body)->toBe('Do you deliver to Quezon City?');

    // Unlinked conversations are not relayed anywhere: no Graph API call.
    Http::assertNothingSent();
});

test('the same guest token reuses its conversation', function () {
    $this->postJson('/onyx/chat/messages', ['body' => 'First!', 'guest_token' => TEST_GUEST_TOKEN])->assertOk();
    $this->postJson('/onyx/chat/messages', ['body' => 'Second!', 'guest_token' => TEST_GUEST_TOKEN])->assertOk();

    $conversation = ChatConversation::query()->where('guest_token', TEST_GUEST_TOKEN)->sole();

    expect($conversation->messages()->count())->toBe(2)
        ->and(ChatConversation::query()->count())->toBe(1);
});

test('a post without any identity gets a server generated token echoed back', function () {
    $response = $this->postJson('/onyx/chat/messages', ['body' => 'Hi'])->assertOk();

    $token = $response->json('guest_token');

    expect($token)->toBeString()
        ->and(mb_strlen((string) $token))->toBe(16)
        ->and(ChatConversation::query()->where('guest_token', $token)->exists())->toBeTrue();
});

test('the post response reports the continue url while the page is configured', function () {
    config(['services.facebook.page_id' => '1234567890']);

    $this->postJson('/onyx/chat/messages', ['body' => 'Hi', 'guest_token' => TEST_GUEST_TOKEN])
        ->assertOk()
        ->assertJson([
            'psid_linked' => false,
            'continue_url' => 'https://m.me/1234567890?ref='.TEST_GUEST_TOKEN,
        ]);
});

test('linked conversations relay site messages into messenger', function () {
    config(['services.facebook.page_id' => '1234567890']);
    config(['services.facebook.token' => 'test-page-token']);

    $conversation = ChatConversation::create([
        'guest_token' => TEST_GUEST_TOKEN,
        'psid' => 'psid-alice',
    ]);

    $this->postJson('/onyx/chat/messages', ['body' => 'Hello from the site', 'guest_token' => TEST_GUEST_TOKEN])
        ->assertOk()
        ->assertJson(['conversation_id' => $conversation->id, 'psid_linked' => true]);

    Http::assertSentCount(1);
    Http::assertSent(function (Request $request) {
        return str_contains((string) $request->url(), 'graph.facebook.com/v21.0/1234567890/messages')
            && $request['access_token'] === 'test-page-token'
            && $request['messaging_type'] === 'RESPONSE'
            && $request['recipient']['id'] === 'psid-alice'
            && $request['message']['text'] === 'Hello from the site';
    });
});

test('a failed messenger relay keeps the message stored', function () {
    // Page credentials configured but Meta rejects the send.
    config(['services.facebook.page_id' => '1234567890']);
    config(['services.facebook.token' => 'test-page-token']);
    Http::fake(['graph.facebook.com/*' => Http::response(['error' => ['code' => 10]], 400)]);

    $conversation = ChatConversation::create([
        'guest_token' => TEST_GUEST_TOKEN,
        'psid' => 'psid-alice',
    ]);

    $this->postJson('/onyx/chat/messages', ['body' => 'Hello', 'guest_token' => TEST_GUEST_TOKEN])
        ->assertOk()
        ->assertJson(['conversation_id' => $conversation->id, 'psid_linked' => true]);

    expect(ChatMessage::query()->where('body', 'Hello')->exists())->toBeTrue();
});

test('authenticated users bind the conversation to their account', function () {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->postJson('/onyx/chat/messages', ['body' => 'Hi from Maria', 'guest_token' => TEST_GUEST_TOKEN])
        ->assertOk();

    $conversation = ChatConversation::query()->where('user_id', $user->id)->sole();

    expect($conversation->guest_token)->toBe(TEST_GUEST_TOKEN)
        ->and($conversation->messages()->sole()->body)->toBe('Hi from Maria');

    // The signed-in user can read history without a token.
    $this->actingAs($user)
        ->getJson('/onyx/chat/messages')
        ->assertOk()
        ->assertJson(['psid_linked' => false])
        ->assertJsonCount(1, 'messages');
});

test('a guest who logs in keeps their conversation', function () {
    $conversation = ChatConversation::create(['guest_token' => TEST_GUEST_TOKEN]);
    ChatMessage::create([
        'conversation_id' => $conversation->id,
        'direction' => ChatMessage::DIRECTION_SITE,
        'body' => 'Asked while logged out',
    ]);

    $user = User::factory()->create();

    $this->actingAs($user)
        ->postJson('/onyx/chat/messages', ['body' => 'Now logged in', 'guest_token' => TEST_GUEST_TOKEN])
        ->assertOk();

    $conversation->refresh();

    expect($conversation->user_id)->toBe($user->id)
        ->and($conversation->messages()->count())->toBe(2)
        ->and(ChatConversation::query()->count())->toBe(1);

    // The adopted history is visible without the token too.
    $this->actingAs($user)
        ->getJson('/onyx/chat/messages')
        ->assertOk()
        ->assertJsonCount(2, 'messages');
});

test('a guest token claimed by another account is never adopted', function () {
    $other = User::factory()->create();
    ChatConversation::create(['user_id' => $other->id, 'guest_token' => TEST_GUEST_TOKEN]);

    $user = User::factory()->create();

    $this->actingAs($user)
        ->postJson('/onyx/chat/messages', ['body' => 'Hi', 'guest_token' => TEST_GUEST_TOKEN])
        ->assertOk();

    $conversation = ChatConversation::query()->where('user_id', $user->id)->sole();

    expect($conversation->guest_token)->toBeNull()
        ->and($conversation->messages()->count())->toBe(1);
});

test('history returns the last 7 days of both directions oldest first', function () {
    $conversation = ChatConversation::create(['guest_token' => TEST_GUEST_TOKEN]);
    ChatMessage::create(['conversation_id' => $conversation->id, 'direction' => ChatMessage::DIRECTION_SITE, 'body' => 'Old, pruned from view', 'created_at' => now()->subDays(8)]);
    ChatMessage::create(['conversation_id' => $conversation->id, 'direction' => ChatMessage::DIRECTION_SITE, 'body' => 'First kept', 'created_at' => now()->subDays(2)]);
    ChatMessage::create(['conversation_id' => $conversation->id, 'direction' => ChatMessage::DIRECTION_FACEBOOK, 'body' => 'Reply from the page', 'created_at' => now()->subHour()]);

    $this->getJson('/onyx/chat/messages?token='.TEST_GUEST_TOKEN)
        ->assertOk()
        ->assertJson(['psid_linked' => false])
        ->assertJsonCount(2, 'messages')
        ->assertJson([
            'messages' => [
                ['body' => 'First kept', 'direction' => ChatMessage::DIRECTION_SITE],
                ['body' => 'Reply from the page', 'direction' => ChatMessage::DIRECTION_FACEBOOK],
            ],
        ]);
});

test('history with an unknown token starts an empty conversation', function () {
    $this->getJson('/onyx/chat/messages?token=ffffffffffffffff')
        ->assertOk()
        ->assertJson(['psid_linked' => false, 'continue_url' => null, 'messenger' => null])
        ->assertJsonCount(0, 'messages');

    // Created so a Continue-in-Messenger postback can bind the PSID even
    // before the visitor sends their first site message.
    expect(ChatConversation::query()->where('guest_token', 'ffffffffffffffff')->exists())->toBeTrue();
});

test('history reports the storefront messenger link as the footer fallback', function () {
    Setting::create(['storefront' => 'onyx', 'key' => 'social_messenger', 'value' => ['https://m.me/onyx.example']]);
    Setting::create(['storefront' => 'leaf', 'key' => 'social_messenger', 'value' => ['https://m.me/leaf.example']]);

    $this->getJson('/onyx/chat/messages?token='.TEST_GUEST_TOKEN)
        ->assertOk()
        ->assertJson(['messenger' => 'https://m.me/onyx.example']);

    $this->getJson('/leaf/chat/messages?token='.TEST_GUEST_TOKEN)
        ->assertOk()
        ->assertJson(['messenger' => 'https://m.me/leaf.example']);
});

test('the history messenger link falls back to the global setting', function () {
    Setting::create(['storefront' => null, 'key' => 'social_messenger', 'value' => ['https://m.me/global.example']]);

    $this->getJson('/sunny/chat/messages?token='.TEST_GUEST_TOKEN)
        ->assertOk()
        ->assertJson(['messenger' => 'https://m.me/global.example']);
});

test('the body field is required and capped at 1000 characters', function () {
    $this->postJson('/onyx/chat/messages', [])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('body');

    $this->postJson('/onyx/chat/messages', ['body' => str_repeat('a', 1001)])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('body');

    $this->postJson('/onyx/chat/messages', ['body' => str_repeat('a', 1000), 'guest_token' => TEST_GUEST_TOKEN])
        ->assertOk();
});

test('the guest token field is capped at 32 characters', function () {
    $this->postJson('/onyx/chat/messages', ['body' => 'Hi', 'guest_token' => str_repeat('a', 33)])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('guest_token');

    $this->postJson('/onyx/chat/messages', ['body' => 'Hi', 'guest_token' => str_repeat('a', 32)])
        ->assertOk();
});

test('the message endpoint is rate limited to 30 posts per minute', function () {
    foreach (range(1, 30) as $attempt) {
        $this->postJson('/onyx/chat/messages', ['body' => 'Hi', 'guest_token' => TEST_GUEST_TOKEN])->assertOk();
    }

    $this->postJson('/onyx/chat/messages', ['body' => 'Hi', 'guest_token' => TEST_GUEST_TOKEN])
        ->assertStatus(429);
});

test('the retired faq and messenger-link endpoints are gone', function () {
    $this->getJson('/onyx/chat/faqs')->assertNotFound();
    $this->postJson('/onyx/chat/message', ['message' => 'hi'])->assertNotFound();
    $this->getJson('/onyx/chat/messenger-link')->assertNotFound();
});

test('the prune command deletes messages older than 7 days and keeps fresh ones', function () {
    $conversation = ChatConversation::create(['guest_token' => TEST_GUEST_TOKEN]);
    ChatMessage::create(['conversation_id' => $conversation->id, 'direction' => ChatMessage::DIRECTION_SITE, 'body' => 'Old', 'created_at' => now()->subDays(8)]);
    ChatMessage::create(['conversation_id' => $conversation->id, 'direction' => ChatMessage::DIRECTION_FACEBOOK, 'body' => 'Fresh', 'created_at' => now()->subDays(1)]);

    Artisan::call('prune-chat-messages');

    expect(ChatMessage::query()->pluck('body')->all())->toBe(['Fresh'])
        ->and(ChatConversation::query()->whereKey($conversation->id)->exists())->toBeTrue();
});

test('the prune command removes conversations that stayed empty past the window', function () {
    $stale = ChatConversation::create(['guest_token' => 'aaaaaaaaaaaaaaaa']);
    $stale->forceFill(['created_at' => now()->subDays(8)])->save();

    $fresh = ChatConversation::create(['guest_token' => 'bbbbbbbbbbbbbbbb']);
    $fresh->forceFill(['created_at' => now()->subDays(8)])->save();
    ChatMessage::create(['conversation_id' => $fresh->id, 'direction' => ChatMessage::DIRECTION_SITE, 'body' => 'Fresh', 'created_at' => now()->subDays(1)]);

    Artisan::call('prune-chat-messages');

    expect(ChatConversation::query()->whereKey($stale->id)->exists())->toBeFalse()
        ->and(ChatConversation::query()->whereKey($fresh->id)->exists())->toBeTrue();
});
