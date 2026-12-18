<?php

namespace App\Http\Controllers;

use App\Models\ChatMessage;
use App\Services\ChatConversationService;
use App\Services\MessengerService;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * The Messenger Platform webhook for the client's Facebook Page. Lives
 * outside the "web" middleware group (no session, no CSRF — Meta's servers
 * are the only caller) and is rate limited to 60 requests per minute per IP.
 *
 * GET answers Meta's one-off verification handshake (hub_challenge echoed
 * back when hub_verify_token matches). POST verifies the X-Hub-Signature-256
 * HMAC of the raw body before anything is read, then: a postback ref (the
 * ?ref= of the widget's m.me link, i.e. the guest token) binds Meta's
 * page-scoped ID (PSID) to the site conversation, and a text message from a
 * PSID is appended to its conversation's log so it appears in the on-site
 * chat. There are NO automatic replies — FAQs are configured in Meta's
 * console and the page admin answers in Meta's inbox. Every valid delivery
 * is acknowledged with 200 immediately — Meta retries on non-200 — and
 * reads, deliveries and unknown objects are ignored silently.
 */
class MessengerWebhookController extends Controller
{
    public function __construct(
        private readonly ChatConversationService $conversations,
    ) {}

    /**
     * Meta's webhook verification handshake.
     */
    public function verify(Request $request): Response
    {
        $verifyToken = (string) config('services.facebook.verify_token');

        if (
            $verifyToken !== ''
            && hash_equals($verifyToken, (string) $request->query('hub_verify_token', ''))
        ) {
            return response((string) $request->query('hub_challenge', ''))
                ->header('Content-Type', 'text/plain');
        }

        abort(403);
    }

    /**
     * Meta's event deliveries: messages, postbacks, plus reads and
     * deliveries that are ignored. Always 200 once the signature checks out.
     */
    public function receive(Request $request, MessengerService $messenger): Response
    {
        $payload = (string) $request->getContent();

        if (! $messenger->verifySignature(
            (string) $request->header('X-Hub-Signature-256', ''),
            $payload,
        )) {
            abort(403);
        }

        $data = json_decode($payload, true);

        if (is_array($data) && ($data['object'] ?? null) === 'page') {
            foreach ((array) ($data['entry'] ?? []) as $entry) {
                if (is_array($entry)) {
                    $this->handleEntry($messenger, $entry);
                }
            }
        }

        return response('', 200);
    }

    /**
     * @param  array<array-key, mixed>  $entry
     */
    private function handleEntry(MessengerService $messenger, array $entry): void
    {
        $pageId = (string) config('services.facebook.page_id');

        // Only events for our subscribed Page pass through.
        if ($pageId !== '' && ($entry['id'] ?? null) !== $pageId) {
            return;
        }

        foreach ((array) ($entry['messaging'] ?? []) as $event) {
            if (! is_array($event)) {
                continue;
            }

            $psid = (string) ($event['sender']['id'] ?? '');

            if (isset($event['postback']) && is_array($event['postback'])) {
                $this->handlePostback($messenger, $psid, $event['postback']);
            } elseif (isset($event['message']) && is_array($event['message'])) {
                $this->handleMessage($psid, $event['message']);
            }
            // Reads, deliveries and anything else fall through silently.
        }
    }

    /**
     * A postback carrying the widget's guest token (the ?ref= of the m.me
     * deep link, arriving as postback.referral.ref or a payload) binds the
     * visitor's PSID to their site conversation, so site messages relay
     * into this Messenger thread. Unknown refs still get an unbound
     * conversation by PSID — the site can bind it later if the ref arrives.
     * Nothing is sent back: there are no automatic replies.
     *
     * @param  array<array-key, mixed>  $postback
     */
    private function handlePostback(MessengerService $messenger, string $psid, array $postback): void
    {
        /** @var mixed $ref */
        $ref = $postback['referral']['ref'] ?? $postback['payload'] ?? null;

        if ($psid === '' || ! is_string($ref) || $ref === '') {
            return;
        }

        if ($messenger->bindRef($ref, $psid) === null) {
            $this->conversations->forPsid($psid);
        }
    }

    /**
     * A text message from the visitor: appended to the conversation's log
     * (direction "facebook") so it shows up in the on-site widget via
     * polling. Attachments and echoes are ignored; nothing is sent back —
     * a human answers in Meta's inbox.
     *
     * @param  array<array-key, mixed>  $message
     */
    private function handleMessage(string $psid, array $message): void
    {
        /** @var mixed $text */
        $text = $message['text'] ?? null;

        if ($psid === '' || ! is_string($text) || $text === '' || ($message['is_echo'] ?? false) === true) {
            return;
        }

        $conversation = $this->conversations->forPsid($psid);

        $conversation->appendMessage(ChatMessage::DIRECTION_FACEBOOK, $text);
    }
}
