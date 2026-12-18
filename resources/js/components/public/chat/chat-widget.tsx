import { Link } from '@inertiajs/react';
import { Check, Clock, MessageCircle, Send, X } from 'lucide-react';
import { useCallback, useEffect, useRef, useState } from 'react';
import type { FormEvent, KeyboardEvent } from 'react';
import { useSite } from '@/hooks/use-site';
import type {
    ChatHistoryResponse,
    ChatRelayMessage,
    ChatSendResponse,
} from './types';

/** Poll cadence for new Messenger replies while the panel is open. */
const POLL_INTERVAL_MS = 20_000;

/** Input cap, mirrored server-side. */
const MAX_LENGTH = 1000;

/** localStorage key prefix; one guest token per browser + storefront. */
const TOKEN_STORAGE_PREFIX = 'chat-guest-token:';

/** A widget bubble as rendered: server rows plus local optimistic/error lines. */
type PanelMessage = ChatRelayMessage & {
    /** Set while the POST is still in flight. */
    pending?: boolean;
    /** Set when the POST failed; renders as an error line. */
    failed?: boolean;
};

/**
 * Reads the CSRF cookie the same way Inertia's own requests do.
 */
function readXsrfToken(): string | null {
    const match = document.cookie.match(/(?:^|;\s*)XSRF-TOKEN=([^;]*)/);

    return match ? decodeURIComponent(match[1]) : null;
}

/**
 * A random 16-character identity token for this browser + storefront,
 * generated once, kept in localStorage, and sent with every chat request.
 * It doubles as the ?ref= of the m.me deep link, so Meta's postback binds
 * the Messenger thread to exactly this conversation.
 */
function loadGuestToken(siteKey: string): string {
    const key = `${TOKEN_STORAGE_PREFIX}${siteKey}`;

    try {
        const stored = window.localStorage.getItem(key);

        if (stored !== null && stored.length > 0) {
            return stored;
        }
    } catch {
        // localStorage can be unavailable (privacy mode) — fall through to
        // a session-only token below.
    }

    const token = newGuestToken();

    try {
        window.localStorage.setItem(key, token);
    } catch {
        // Session-only token: still works for this page view.
    }

    return token;
}

/**
 * 16 characters of randomness: a UUID with its dashes stripped, or a
 * Math.random fallback for contexts without crypto.randomUUID.
 */
function newGuestToken(): string {
    const seed =
        typeof crypto !== 'undefined' &&
        typeof crypto.randomUUID === 'function'
            ? crypto.randomUUID()
            : `${Date.now().toString(16)}${Math.random().toString(16).slice(2)}`;

    return seed.replaceAll('-', '').padEnd(16, '0').slice(0, 16);
}

/**
 * On-site chat relay for all storefronts. A floating bubble opens a panel
 * where EVERY visitor can type — no login. Each message is stored on the
 * server and, once the conversation is linked to Meta's Messenger thread
 * (via the Continue in Messenger hand-off), relayed to the business's real
 * Messenger inbox; the page admin's replies arrive back here by polling
 * the history endpoint every 20 seconds. While unlinked, a prominent
 * Continue in Messenger button carries the guest token as the m.me ?ref=
 * that binds the thread.
 *
 * The bubble and panel sit above the mobile bottom bar
 * (bottom-[calc(5.5rem+env(safe-area-inset-bottom))]) so they never cover
 * it, prices or buttons.
 */
export default function ChatWidget() {
    const site = useSite();

    const [open, setOpen] = useState(false);
    const [messages, setMessages] = useState<PanelMessage[]>([]);
    const [linked, setLinked] = useState(false);
    const [loaded, setLoaded] = useState(false);
    const [continueUrl, setContinueUrl] = useState<string | null>(null);
    const [messenger, setMessenger] = useState<string | null>(null);
    const [draft, setDraft] = useState('');
    const [sending, setSending] = useState(false);

    const bubbleRef = useRef<HTMLButtonElement>(null);
    const inputRef = useRef<HTMLInputElement>(null);
    const listRef = useRef<HTMLDivElement>(null);
    const tokenRef = useRef<string | null>(null);
    const localIdRef = useRef(0);
    const everOpenedRef = useRef(false);

    const guestToken = useCallback((): string => {
        if (tokenRef.current === null) {
            tokenRef.current = loadGuestToken(site.key);
        }

        return tokenRef.current;
    }, [site.key]);

    /**
     * The conversation's history (7 days, both directions) plus the link
     * state. Called on open, after each send and by the poll timer — this
     * is how the page admin's Messenger replies appear.
     */
    const loadHistory = useCallback(async () => {
        try {
            const response = await fetch(
                `/${site.path}/chat/messages?token=${encodeURIComponent(guestToken())}`,
                {
                    headers: {
                        Accept: 'application/json',
                        'X-Requested-With': 'XMLHttpRequest',
                    },
                },
            );

            if (!response.ok) {
                throw new Error(`Chat history failed: ${response.status}`);
            }

            const data = (await response.json()) as ChatHistoryResponse;

            setMessages(data.messages.map((message) => ({ ...message })));
            setLinked(data.psid_linked);
            setContinueUrl(data.continue_url);
            setMessenger(data.messenger);
            setLoaded(true);
        } catch {
            // Keep the last known state; the next poll retries.
        }
    }, [site.path, guestToken]);

    const send = useCallback(async () => {
        const trimmed = draft.trim();

        if (trimmed.length === 0 || sending) {
            return;
        }

        setDraft('');
        localIdRef.current -= 1;

        const localId = localIdRef.current;

        setMessages((current) => [
            ...current,
            {
                id: localId,
                direction: 'site',
                body: trimmed,
                created_at: new Date().toISOString(),
                pending: true,
            },
        ]);
        setSending(true);

        try {
            const xsrf = readXsrfToken();

            const response = await fetch(`/${site.path}/chat/messages`, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    Accept: 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                    ...(xsrf === null ? {} : { 'X-XSRF-TOKEN': xsrf }),
                },
                body: JSON.stringify({
                    body: trimmed,
                    guest_token: guestToken(),
                }),
            });

            if (!response.ok) {
                throw new Error(`Chat send failed: ${response.status}`);
            }

            const data = (await response.json()) as ChatSendResponse;

            if (data.guest_token !== null && data.guest_token !== guestToken()) {
                // The server had to generate a token (first contact without
                // a stored one) — adopt it for every later request.
                tokenRef.current = data.guest_token;

                try {
                    window.localStorage.setItem(
                        `${TOKEN_STORAGE_PREFIX}${site.key}`,
                        data.guest_token,
                    );
                } catch {
                    // Session-only adoption is fine.
                }
            }

            // Re-fetch the log: the message becomes a stored row with its
            // real id, and psid_linked / continue_url update together.
            await loadHistory();
        } catch {
            setMessages((current) =>
                current.map((message) =>
                    message.id === localId
                        ? { ...message, pending: false, failed: true }
                        : message,
                ),
            );
        } finally {
            setSending(false);
        }
    }, [draft, sending, site.path, site.key, guestToken, loadHistory]);

    const openPanel = useCallback(() => {
        setOpen(true);
        void loadHistory();
    }, [loadHistory]);

    const closePanel = useCallback(() => {
        setOpen(false);
    }, []);

    // Poll for new Messenger replies while the panel is open; the interval
    // is cleared on close and unmount.
    useEffect(() => {
        if (!open) {
            return;
        }

        const interval = window.setInterval(() => {
            void loadHistory();
        }, POLL_INTERVAL_MS);

        return () => {
            window.clearInterval(interval);
        };
    }, [open, loadHistory]);

    // Focus moves into the panel on open and back to the bubble on close.
    // The ref guard keeps page load and StrictMode's double effects from
    // stealing focus before the first open.
    useEffect(() => {
        if (!everOpenedRef.current) {
            return;
        }

        if (open) {
            inputRef.current?.focus();
        } else {
            bubbleRef.current?.focus();
        }
    }, [open]);

    // Keep the newest message in view.
    useEffect(() => {
        const list = listRef.current;

        if (list !== null) {
            list.scrollTop = list.scrollHeight;
        }
    }, [messages, sending]);

    const handlePanelKeyDown = (event: KeyboardEvent<HTMLDivElement>) => {
        if (event.key === 'Escape') {
            event.stopPropagation();
            closePanel();
        }
    };

    const handleSubmit = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        void send();
    };

    if (!open) {
        return (
            <button
                ref={bubbleRef}
                type="button"
                onClick={openPanel}
                aria-label="Open chat"
                aria-expanded={false}
                className="fixed right-4 bottom-[calc(5.5rem+env(safe-area-inset-bottom))] z-50 flex size-14 cursor-pointer items-center justify-center rounded-full bg-site-accent text-site-on-accent shadow-lg transition-colors hover:bg-site-accent-strong md:right-6 md:bottom-6"
            >
                <MessageCircle className="size-6" aria-hidden="true" />
            </button>
        );
    }

    // The Continue hand-off prefers the conversation's own binding link;
    // the storefront's plain m.me link stands in while unbindable.
    const messengerHref = continueUrl ?? messenger;

    return (
        <div
            role="dialog"
            aria-label="Chat"
            onKeyDown={handlePanelKeyDown}
            className="fixed right-4 bottom-[calc(5.5rem+env(safe-area-inset-bottom))] z-50 flex h-[min(32rem,70dvh)] w-[min(24rem,calc(100vw-2rem))] flex-col overflow-hidden rounded-2xl border border-site-muted/20 bg-site-surface text-site-text shadow-xl md:right-6 md:bottom-6"
        >
            <header className="flex items-center justify-between gap-2 bg-site-accent px-4 py-2.5 text-site-on-accent">
                <div className="min-w-0">
                    <p className="truncate text-sm font-semibold">
                        {site.name} chat
                    </p>
                    <p className="text-xs opacity-80">
                        {linked
                            ? 'Relaying to Messenger — replies land here'
                            : 'We reply in this chat or via Messenger'}
                    </p>
                </div>
                <button
                    type="button"
                    onClick={closePanel}
                    aria-label="Close chat"
                    className="flex size-11 shrink-0 cursor-pointer items-center justify-center rounded-full transition-colors hover:bg-white/15"
                >
                    <X className="size-5" aria-hidden="true" />
                </button>
            </header>

            <div
                ref={listRef}
                aria-live="polite"
                className="flex-1 space-y-2.5 overflow-y-auto px-4 py-4"
            >
                <p className="max-w-[85%] rounded-2xl rounded-bl-sm bg-site-accent/10 px-3.5 py-2.5 text-sm text-site-text">
                    Hi! Send us a message — our team replies here, usually
                    through Messenger.
                </p>
                {messages.map((message) => (
                    <div
                        key={message.id}
                        className={
                            message.direction === 'site'
                                ? 'flex flex-col items-end gap-0.5'
                                : 'flex flex-col items-start gap-0.5'
                        }
                    >
                        <p
                            className={`max-w-[85%] rounded-2xl px-3.5 py-2.5 text-sm ${
                                message.failed
                                    ? 'bg-site-accent/10 text-site-muted'
                                    : message.direction === 'site'
                                      ? 'ml-auto rounded-br-sm bg-site-accent text-site-on-accent'
                                      : 'rounded-bl-sm bg-site-accent/10 text-site-text'
                            } ${message.pending ? 'opacity-80' : ''}`}
                        >
                            {message.body}
                        </p>
                        {!message.failed && message.direction === 'site' && (
                            <span className="flex items-center gap-1 pr-1 text-xs text-site-muted">
                                {message.pending ? (
                                    <>
                                        <Clock
                                            className="size-3"
                                            aria-hidden="true"
                                        />
                                        Sending…
                                    </>
                                ) : linked ? (
                                    <>
                                        <Check
                                            className="size-3"
                                            aria-hidden="true"
                                        />
                                        Sent
                                    </>
                                ) : (
                                    <>
                                        <Clock
                                            className="size-3"
                                            aria-hidden="true"
                                        />
                                        Pending — continue in Messenger
                                    </>
                                )}
                            </span>
                        )}
                        {message.failed && (
                            <span className="pr-1 text-xs text-site-muted">
                                Not sent — try again
                            </span>
                        )}
                    </div>
                ))}
            </div>

            <div className="border-t border-site-muted/20 px-3 pt-2 pb-3">
                {loaded && !linked && messengerHref !== null && (
                    <>
                        <p className="mb-1 px-1 text-xs text-site-muted">
                            Replies arrive in Messenger — tap to open your
                            chat with us.
                        </p>
                        <a
                            href={messengerHref}
                        target="_blank"
                        rel="noreferrer"
                        className="mb-2 flex min-h-11 w-full cursor-pointer items-center justify-center gap-2 rounded-full bg-site-accent px-4 text-sm font-medium text-site-on-accent transition-colors hover:bg-site-accent-strong"
                    >
                        <MessageCircle
                            className="size-4"
                            aria-hidden="true"
                        />
                            Continue in Messenger
                        </a>
                    </>
                )}

                <form className="flex items-center gap-2" onSubmit={handleSubmit}>
                    <label htmlFor="chat-widget-input" className="sr-only">
                        Type your message
                    </label>
                    <input
                        ref={inputRef}
                        id="chat-widget-input"
                        value={draft}
                        onChange={(event) => setDraft(event.target.value)}
                        maxLength={MAX_LENGTH}
                        autoComplete="off"
                        placeholder="Type your message…"
                        className="min-h-11 w-full rounded-full border border-site-muted/30 bg-site-bg px-4 text-sm text-site-text outline-none placeholder:text-site-muted focus:border-site-accent"
                    />
                    <button
                        type="submit"
                        disabled={draft.trim().length === 0 || sending}
                        aria-label="Send message"
                        className="flex size-11 shrink-0 cursor-pointer items-center justify-center rounded-full bg-site-accent text-site-on-accent transition-colors hover:bg-site-accent-strong disabled:opacity-50"
                    >
                        <Send className="size-4" aria-hidden="true" />
                    </button>
                </form>

                <div className="mt-2 flex flex-wrap items-center justify-between gap-x-3 gap-y-1 text-xs">
                    {messengerHref !== null && (
                        <a
                            href={messengerHref}
                            target="_blank"
                            rel="noreferrer"
                            className="font-medium text-site-accent underline-offset-2 hover:underline"
                        >
                            Chat with us on Messenger
                        </a>
                    )}
                    <Link
                        href={`/${site.path}/contact`}
                        className="text-site-muted underline-offset-2 hover:underline"
                    >
                        Contact Us
                    </Link>
                </div>
            </div>
        </div>
    );
}
