<?php

namespace App\Services;

use App\Models\ChatConversation;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Everything the app does against the Messenger Platform: verifying Meta's
 * webhook signatures, relaying site messages into the business's Page
 * thread through the Graph API, and building the m.me deep link that binds
 * a visitor's page-scoped ID (PSID) to their site conversation. The app
 * never auto-replies: FAQs are configured in Meta's console (greeting, ice
 * breakers, quick replies) and a human answers in Meta's inbox. Credentials
 * come from config/services.php "facebook" (FB_PAGE_ID / FB_PAGE_ACCESS_TOKEN
 * / FB_APP_SECRET in .env — never hardcode or log them).
 */
class MessengerService
{
    /** Graph API version used for the /{page-id}/messages endpoint. */
    private const GRAPH_VERSION = 'v21.0';

    /**
     * Timing-safe check of Meta's X-Hub-Signature-256 header: the HMAC-SHA256
     * of the raw request body keyed with the app secret.
     */
    public function verifySignature(string $signature, string $payload): bool
    {
        $appSecret = (string) config('services.facebook.app_secret');

        if ($appSecret === '' || $signature === '') {
            return false;
        }

        $expected = 'sha256='.hash_hmac('sha256', $payload, $appSecret);

        return hash_equals($expected, $signature);
    }

    /**
     * Sends one text message to a page-scoped ID through the Graph API.
     * Only possible within Meta's 24-hour messaging window — relaying a
     * fresh site message usually satisfies it, while an out-of-window send
     * is rejected by Meta and surfaces here as false (the message stays in
     * the site chat and the widget keeps offering Continue in Messenger).
     * Logs failures and returns false instead of throwing.
     */
    public function send(string $psid, string $text): bool
    {
        $pageId = (string) config('services.facebook.page_id');
        $token = (string) config('services.facebook.token');

        if ($pageId === '' || $token === '') {
            Log::warning('Messenger send skipped: the Facebook Page credentials are not configured.');

            return false;
        }

        try {
            $response = Http::post(
                'https://graph.facebook.com/'.self::GRAPH_VERSION.'/'.$pageId.'/messages',
                [
                    'access_token' => $token,
                    'messaging_type' => 'RESPONSE',
                    'recipient' => ['id' => $psid],
                    'message' => ['text' => $text],
                ],
            );
        } catch (ConnectionException $exception) {
            Log::warning('Messenger send failed: could not reach the Graph API.', [
                'reason' => $exception->getMessage(),
            ]);

            return false;
        }

        if (! $response->successful()) {
            Log::warning('Messenger send rejected by the Graph API.', [
                'status' => $response->status(),
            ]);

            return false;
        }

        return true;
    }

    /**
     * Relays one site message into the conversation's Messenger thread.
     * Returns false when the conversation is not linked (nothing to send
     * to) or Meta rejected the send; the message stays in the site log
     * either way.
     */
    public function forward(ChatConversation $conversation, string $body): bool
    {
        $psid = $conversation->psid;

        if ($psid === null) {
            return false;
        }

        return $this->send($psid, $body);
    }

    /**
     * Binds Meta's page-scoped ID to the conversation carrying the postback
     * ref (the ?ref= token of the m.me deep link, i.e. the guest token).
     * Moving a PSID between conversations is allowed: the newest link wins
     * and the previous row is cleared. Returns null for unknown refs, where
     * the caller falls back to find-or-create by PSID alone.
     */
    public function bindRef(string $ref, string $psid): ?ChatConversation
    {
        $conversation = ChatConversation::query()
            ->where('guest_token', $ref)
            ->first();

        if ($conversation === null) {
            return null;
        }

        ChatConversation::query()
            ->where('psid', $psid)
            ->whereKeyNot($conversation->getKey())
            ->update(['psid' => null]);

        $conversation->forceFill(['psid' => $psid])->save();

        return $conversation;
    }

    /**
     * The m.me deep link that binds the conversation's Messenger thread to
     * it (the ?ref= carries the guest token the webhook echoes back), or
     * null while no Page is configured or the conversation has no token.
     */
    public function continueUrl(ChatConversation $conversation): ?string
    {
        $pageId = (string) config('services.facebook.page_id');
        $guestToken = $conversation->guest_token;

        if ($pageId === '' || $guestToken === null || $guestToken === '') {
            return null;
        }

        return 'https://m.me/'.$pageId.'?ref='.$guestToken;
    }
}
