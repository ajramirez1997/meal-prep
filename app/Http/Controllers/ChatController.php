<?php

namespace App\Http\Controllers;

use App\Models\ChatConversation;
use App\Models\ChatMessage;
use App\Models\Setting;
use App\Services\ChatConversationService;
use App\Services\MessengerService;
use App\Support\Site;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Powers the on-site chat relay shared by all storefronts. One controller
 * serves /onyx, /leaf and /sunny; the Site resolved by the "site" middleware
 * drives the storefront. Every message typed in the widget is stored in the
 * conversation's log and, once the conversation is linked to Meta's
 * page-scoped ID (PSID), relayed into the business's real Messenger thread;
 * the page admin answers in Meta's inbox and the webhook writes those
 * replies back into this log. Both endpoints are public — guests chat via
 * their guest token, conversations bind to signed-in users when there is
 * one — and the history shown is kept for the last 7 days. There are no
 * automatic answers: FAQs are configured in Meta's console (Option B).
 *
 * @phpstan-type ChatRelayMessage array{id: int, direction: string, body: string, created_at: string}
 * @phpstan-type ChatHistoryPayload array{psid_linked: bool, continue_url: string|null, messenger: string|null, messages: list<ChatRelayMessage>}
 * @phpstan-type ChatSendPayload array{conversation_id: int, psid_linked: bool, continue_url: string|null, guest_token: string|null}
 */
class ChatController extends Controller
{
    /** How long exchanged messages stay visible in the widget. */
    private const HISTORY_DAYS = 7;

    public function __construct(
        private readonly ChatConversationService $conversations,
        private readonly MessengerService $messenger,
    ) {}

    /**
     * The conversation's message log (both directions, oldest first) for
     * the last 7 days, plus the state the widget needs: psid_linked (are
     * site messages relayed into Messenger?) and continue_url (the m.me
     * deep link that binds the conversation while unlinked). Public:
     * guests pass their guest token, signed-in users may omit it.
     */
    public function index(Request $request): JsonResponse
    {
        $site = Site::current();

        abort_if($site === null, 404);

        $validated = $request->validate([
            'token' => ['nullable', 'string', 'max:32'],
        ]);

        $conversation = $this->conversations->resolveForSite(
            $request->user(),
            $validated['token'] ?? null,
        );

        /** @var ChatHistoryPayload $payload */
        $payload = [
            'psid_linked' => $conversation->isLinked(),
            'continue_url' => $this->messenger->continueUrl($conversation),
            'messenger' => $this->messengerUrl($site),
            'messages' => $this->messagesPayload($conversation),
        ];

        return response()->json($payload);
    }

    /**
     * Stores one site message in the conversation's log and relays it into
     * the linked Messenger thread. When the conversation is unlinked (or
     * Meta rejects the send, e.g. outside the 24-hour window) the message
     * stays stored and the widget offers Continue in Messenger, whose
     * postback binds the PSID. Public — the guest token identifies guests;
     * a caller without any identity gets a server-generated token back.
     */
    public function store(Request $request): JsonResponse
    {
        $site = Site::current();

        abort_if($site === null, 404);

        $validated = $request->validate([
            'body' => ['required', 'string', 'max:1000'],
            'guest_token' => ['nullable', 'string', 'max:32'],
        ]);

        $body = (string) $validated['body'];

        $conversation = $this->conversations->resolveForSite(
            $request->user(),
            $validated['guest_token'] ?? null,
        );

        $conversation->appendMessage(ChatMessage::DIRECTION_SITE, $body);

        $this->messenger->forward($conversation, $body);

        /** @var ChatSendPayload $payload */
        $payload = [
            'conversation_id' => $conversation->id,
            'psid_linked' => $conversation->isLinked(),
            'continue_url' => $this->messenger->continueUrl($conversation),
            'guest_token' => $conversation->guest_token,
        ];

        return response()->json($payload);
    }

    /**
     * The conversation's messages inside the 7-day window, oldest first,
     * shaped for the widget.
     *
     * @return list<ChatRelayMessage>
     */
    private function messagesPayload(ChatConversation $conversation): array
    {
        $mapped = $conversation->messages()
            ->where('created_at', '>=', now()->subDays(self::HISTORY_DAYS))
            ->orderBy('created_at')
            ->get(['id', 'direction', 'body', 'created_at'])
            ->map(fn (ChatMessage $message): array => [
                'id' => $message->id,
                'direction' => $message->direction,
                'body' => $message->body,
                'created_at' => $message->created_at->toISOString(),
            ])
            ->all();

        return array_values($mapped);
    }

    /**
     * The storefront's Messenger link, storefront row first with a global
     * fallback — the widget footer's stand-in while no conversation-specific
     * continue link exists. Rows store their value as a JSON array; the
     * canonical scalar is the first element (same shape as ContactController).
     */
    private function messengerUrl(Site $site): ?string
    {
        $value = Setting::query()
            ->where('key', 'social_messenger')
            ->where('storefront', $site->key())
            ->value('value');

        if ($value === null) {
            $value = Setting::query()
                ->where('key', 'social_messenger')
                ->whereNull('storefront')
                ->value('value');
        }

        if (is_array($value)) {
            $value = $value[0] ?? null;
        }

        return is_string($value) ? $value : null;
    }
}
