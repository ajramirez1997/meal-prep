<?php

use App\Models\ChatConversation;
use App\Models\ChatMessage;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;

uses(RefreshDatabase::class);

const MESSENGER_WEBHOOK_URL = '/api/messenger/webhook';

// Test-only credentials written straight into config; the .env values are
// never read (let alone printed) by these tests.
const TEST_PAGE_ID = '111111111111111';
const TEST_APP_SECRET = 'test-app-secret';
const TEST_VERIFY_TOKEN = 'test-verify-token';
const TEST_PAGE_TOKEN = 'test-page-token';

beforeEach(function () {
    config()->set('services.facebook', [
        'page_id' => TEST_PAGE_ID,
        'token' => TEST_PAGE_TOKEN,
        'app_secret' => TEST_APP_SECRET,
        'verify_token' => TEST_VERIFY_TOKEN,
    ]);

    // The webhook never auto-replies any more, so NOTHING may leave the
    // app: every test ends with assertNothingSent unless it says otherwise.
    Http::fake();

    // The throttle:60,1 limiter counts against the array cache, which can
    // survive between tests in one process.
    Cache::store()->clear();
});

/**
 * A Meta "page" webhook payload delivering one text message event.
 *
 * @return array<array-key, mixed>
 */
function messengerMessageEvent(string $psid, string $text): array
{
    return [
        'object' => 'page',
        'entry' => [
            [
                'id' => TEST_PAGE_ID,
                'time' => 1765000000000,
                'messaging' => [
                    [
                        'sender' => ['id' => $psid],
                        'recipient' => ['id' => TEST_PAGE_ID],
                        'timestamp' => 1765000000000,
                        'message' => [
                            'mid' => 'mid.test.1',
                            'text' => $text,
                        ],
                    ],
                ],
            ],
        ],
    ];
}

/**
 * A Meta "page" webhook payload delivering one postback event, the shape
 * the m.me deep link (?ref=token) produces on first contact.
 *
 * @return array<array-key, mixed>
 */
function messengerPostbackEvent(string $psid, string $ref): array
{
    return [
        'object' => 'page',
        'entry' => [
            [
                'id' => TEST_PAGE_ID,
                'time' => 1765000000000,
                'messaging' => [
                    [
                        'sender' => ['id' => $psid],
                        'recipient' => ['id' => TEST_PAGE_ID],
                        'timestamp' => 1765000000000,
                        'postback' => [
                            'title' => 'Chat on Messenger',
                            'payload' => $ref,
                            'referral' => [
                                'ref' => $ref,
                                'source' => 'SHORTLINK',
                                'type' => 'OPEN_THREAD',
                            ],
                        ],
                    ],
                ],
            ],
        ],
    ];
}

/**
 * The X-Hub-Signature-256 value Meta would send for this raw body.
 */
function messengerSignature(string $body): string
{
    return 'sha256='.hash_hmac('sha256', $body, TEST_APP_SECRET);
}

/**
 * POSTs a raw body (so the signature covers the exact bytes) with an
 * optional signature header. Server variables are passed raw because the
 * signature must cover exactly these bytes, not a re-encoded array.
 */
function postMessengerWebhook(string $body, ?string $signature): TestResponse
{
    $server = ['CONTENT_TYPE' => 'application/json'];

    if ($signature !== null) {
        $server['HTTP_X_HUB_SIGNATURE_256'] = $signature;
    }

    return test()->call(
        'POST',
        MESSENGER_WEBHOOK_URL,
        [],
        [],
        [],
        $server,
        $body,
    );
}

/**
 * Encodes a payload exactly the way Meta's sample payloads are formatted
 * and returns [body, signature].
 *
 * @param  array<array-key, mixed>  $payload
 * @return array{0: string, 1: string}
 */
function signedMessengerPayload(array $payload): array
{
    $body = (string) json_encode($payload, JSON_UNESCAPED_SLASHES);

    return [$body, messengerSignature($body)];
}

test('the webhook handshake echoes the challenge for the right verify token', function () {
    $this->get('/api/messenger/webhook?hub_mode=subscribe&hub_verify_token='.TEST_VERIFY_TOKEN.'&hub_challenge=12345')
        ->assertOk()
        ->assertSee('12345');
});

test('the webhook handshake rejects a wrong or missing verify token', function () {
    $this->get('/api/messenger/webhook?hub_mode=subscribe&hub_verify_token=wrong&hub_challenge=12345')
        ->assertForbidden();

    $this->get('/api/messenger/webhook?hub_mode=subscribe&hub_challenge=12345')
        ->assertForbidden();
});

test('a webhook post without a signature header is rejected', function () {
    [$body] = signedMessengerPayload(messengerMessageEvent('psid-guest', 'hello'));

    postMessengerWebhook($body, null)->assertForbidden();

    expect(ChatConversation::query()->count())->toBe(0)
        ->and(ChatMessage::query()->count())->toBe(0);
});

test('a webhook post with a mismatched signature is rejected', function () {
    [$body] = signedMessengerPayload(messengerMessageEvent('psid-guest', 'hello'));

    postMessengerWebhook($body, 'sha256='.str_repeat('0', 64))
        ->assertForbidden();

    expect(ChatConversation::query()->count())->toBe(0)
        ->and(ChatMessage::query()->count())->toBe(0);
});

test('a text message from a stranger is logged into an unbound conversation', function () {
    [$body, $signature] = signedMessengerPayload(messengerMessageEvent('psid-stranger', 'hello'));

    postMessengerWebhook($body, $signature)->assertOk();

    // No auto-replies: FAQs live in Meta's console, a human answers there.
    Http::assertNothingSent();

    $conversation = ChatConversation::query()->where('psid', 'psid-stranger')->sole();

    expect($conversation->guest_token)->toBeNull()
        ->and($conversation->user_id)->toBeNull()
        ->and($conversation->last_message_at)->not->toBeNull();

    $message = $conversation->messages()->sole();

    expect($message->direction)->toBe(ChatMessage::DIRECTION_FACEBOOK)
        ->and($message->body)->toBe('hello');
});

test('a message from a bound psid lands in its conversation', function () {
    $user = User::factory()->create(['name' => 'Maria Santos']);

    $conversation = ChatConversation::create([
        'user_id' => $user->id,
        'guest_token' => 'token-maria-16c',
        'psid' => 'psid-maria',
    ]);

    [$body, $signature] = signedMessengerPayload(messengerMessageEvent('psid-maria', 'Where do you deliver?'));

    postMessengerWebhook($body, $signature)->assertOk();

    Http::assertNothingSent();

    $message = $conversation->messages()->sole();

    expect($message->body)->toBe('Where do you deliver?')
        ->and($message->direction)->toBe(ChatMessage::DIRECTION_FACEBOOK)
        ->and($conversation->fresh()->user_id)->toBe($user->id);
});

test('a postback ref binds the psid to the conversation', function () {
    $conversation = ChatConversation::create(['guest_token' => 'abcdef1234567890']);

    expect($conversation->psid)->toBeNull();

    [$body, $signature] = signedMessengerPayload(messengerPostbackEvent('psid-new', 'abcdef1234567890'));

    postMessengerWebhook($body, $signature)->assertOk();

    $conversation->refresh();

    expect($conversation->psid)->toBe('psid-new')
        ->and($conversation->isLinked())->toBeTrue();

    // Binding is silent — the site widget learns about it via polling.
    Http::assertNothingSent();
    expect(ChatMessage::query()->count())->toBe(0);
});

test('rebinding the same psid to another conversation moves it', function () {
    $first = ChatConversation::create([
        'guest_token' => 'first-token-16c',
        'psid' => 'psid-shared',
    ]);

    $second = ChatConversation::create(['guest_token' => 'second-token-16c']);

    [$body, $signature] = signedMessengerPayload(messengerPostbackEvent('psid-shared', 'second-token-16c'));

    postMessengerWebhook($body, $signature)->assertOk();

    expect($first->fresh()->psid)->toBeNull()
        ->and($second->fresh()->psid)->toBe('psid-shared')
        ->and(ChatConversation::query()->whereNotNull('psid')->count())->toBe(1);
});

test('an unknown postback ref gets an unbound psid conversation', function () {
    [$body, $signature] = signedMessengerPayload(messengerPostbackEvent('psid-stranger', 'no-such-token'));

    postMessengerWebhook($body, $signature)->assertOk();

    Http::assertNothingSent();
    expect(ChatMessage::query()->count())->toBe(0);

    // Unbound on purpose: the site can still bind it later if the ref
    // arrives (the visitor opens the widget's continue link afterwards).
    $conversation = ChatConversation::query()->where('psid', 'psid-stranger')->sole();

    expect($conversation->guest_token)->toBeNull();
});

test('an echo of our own page message is ignored', function () {
    $event = messengerMessageEvent(TEST_PAGE_ID, 'Outgoing copy');
    $event['entry'][0]['messaging'][0]['message']['is_echo'] = true;

    [$body, $signature] = signedMessengerPayload($event);

    postMessengerWebhook($body, $signature)->assertOk();

    Http::assertNothingSent();
    expect(ChatConversation::query()->count())->toBe(0)
        ->and(ChatMessage::query()->count())->toBe(0);
});

test('reads deliveries and other objects are ignored silently', function () {
    $read = [
        'object' => 'page',
        'entry' => [
            [
                'id' => TEST_PAGE_ID,
                'time' => 1765000000000,
                'messaging' => [
                    [
                        'sender' => ['id' => TEST_PAGE_ID],
                        'recipient' => ['id' => 'psid-stranger'],
                        'timestamp' => 1765000000000,
                        'read' => ['watermark' => 1765000000000],
                    ],
                ],
            ],
        ],
    ];

    [$readBody, $readSignature] = signedMessengerPayload($read);
    postMessengerWebhook($readBody, $readSignature)->assertOk();

    $delivery = [
        'object' => 'page',
        'entry' => [
            [
                'id' => TEST_PAGE_ID,
                'time' => 1765000000000,
                'messaging' => [
                    [
                        'sender' => ['id' => TEST_PAGE_ID],
                        'recipient' => ['id' => 'psid-stranger'],
                        'timestamp' => 1765000000000,
                        'delivery' => ['watermark' => 1765000000000],
                    ],
                ],
            ],
        ],
    ];

    [$deliveryBody, $deliverySignature] = signedMessengerPayload($delivery);
    postMessengerWebhook($deliveryBody, $deliverySignature)->assertOk();

    $otherObject = [
        'object' => 'instagram',
        'entry' => [['id' => TEST_PAGE_ID, 'time' => 1765000000000]],
    ];

    [$otherBody, $otherSignature] = signedMessengerPayload($otherObject);
    postMessengerWebhook($otherBody, $otherSignature)->assertOk();

    Http::assertNothingSent();
    expect(ChatConversation::query()->count())->toBe(0)
        ->and(ChatMessage::query()->count())->toBe(0);
});

test('events for another page and messages without text are ignored', function () {
    $otherPage = messengerMessageEvent('psid-stranger', 'hello');
    $otherPage['entry'][0]['id'] = '999999999999999';

    [$otherBody, $otherSignature] = signedMessengerPayload($otherPage);
    postMessengerWebhook($otherBody, $otherSignature)->assertOk();

    $attachment = [
        'object' => 'page',
        'entry' => [
            [
                'id' => TEST_PAGE_ID,
                'time' => 1765000000000,
                'messaging' => [
                    [
                        'sender' => ['id' => 'psid-stranger'],
                        'recipient' => ['id' => TEST_PAGE_ID],
                        'timestamp' => 1765000000000,
                        'message' => [
                            'mid' => 'mid.test.2',
                            'attachments' => [
                                ['type' => 'image', 'payload' => ['url' => 'https://example.com/image.png']],
                            ],
                        ],
                    ],
                ],
            ],
        ],
    ];

    [$attachmentBody, $attachmentSignature] = signedMessengerPayload($attachment);
    postMessengerWebhook($attachmentBody, $attachmentSignature)->assertOk();

    Http::assertNothingSent();
    expect(ChatConversation::query()->count())->toBe(0)
        ->and(ChatMessage::query()->count())->toBe(0);
});

test('unparsable signed payloads are acknowledged without effects', function () {
    $body = '{"object": "page", "entry": [ broken';

    postMessengerWebhook($body, messengerSignature($body))->assertOk();

    Http::assertNothingSent();
    expect(ChatConversation::query()->count())->toBe(0)
        ->and(ChatMessage::query()->count())->toBe(0);
});
