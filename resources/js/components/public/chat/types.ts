/** Direction of one relayed chat message. */
export type ChatMessageDirection = 'site' | 'facebook';

/** One exchanged chat line from the server's 7-day history. */
export type ChatRelayMessage = {
    id: number;
    direction: ChatMessageDirection;
    body: string;
    /** ISO-8601 timestamp of when the message was stored. */
    created_at: string;
};

/** Response shape of GET /{site}/chat/messages. */
export type ChatHistoryResponse = {
    /** True once Meta's PSID is bound: site messages relay into Messenger. */
    psid_linked: boolean;
    /**
     * The conversation's m.me deep link (carries the guest token as ref),
     * null while the Facebook Page is not configured or the conversation
     * has no token yet.
     */
    continue_url: string | null;
    /** The storefront's plain m.me link (footer fallback), null when unset. */
    messenger: string | null;
    /** Both directions, oldest first, last 7 days only. */
    messages: ChatRelayMessage[];
};

/** Response shape of POST /{site}/chat/messages. */
export type ChatSendResponse = {
    conversation_id: number;
    psid_linked: boolean;
    continue_url: string | null;
    /**
     * The conversation's guest token, echoed back so a caller that posted
     * without one can adopt it (the widget always sends its own).
     */
    guest_token: string | null;
};
