import { Head } from '@inertiajs/react';

/**
 * The landing page for the signed unsubscribe link in promotion emails.
 * Opened straight from an email client — usually on a phone and often
 * while logged out — so it stays simple and brand-neutral. The server
 * decides the state: a valid signature confirms the opt-out, a tampered
 * or expired one shows the "link expired" message and changed nothing.
 */
type UnsubscribeState = 'unsubscribed' | 'already-unsubscribed' | 'expired';

export default function Unsubscribe({ state }: { state: UnsubscribeState }) {
    const copy = {
        unsubscribed: {
            icon: '✓',
            title: "You're unsubscribed",
            body: 'This email address has been removed from our promotional list. You will no longer receive promotion emails from us. You will still receive emails about your own orders, like delivery updates.',
        },
        'already-unsubscribed': {
            icon: '✓',
            title: 'Already unsubscribed',
            body: 'This email address was already removed from our promotional list, so there is nothing more to do.',
        },
        expired: {
            icon: '!',
            title: 'Link expired',
            body: 'Unsubscribe links expire 30 days after the email was sent. If you are still receiving promotional emails, contact us and we will take you off the list.',
        },
    }[state];

    return (
        <div className="mx-auto max-w-2xl px-6 py-16">
            <Head title="Unsubscribe" />

            <div className="rounded-xl border border-border bg-card p-6 sm:p-8">
                <span
                    aria-hidden
                    className={
                        'inline-flex size-12 items-center justify-center rounded-full text-xl font-bold text-white ' +
                        (state === 'expired'
                            ? 'bg-amber-500'
                            : 'bg-emerald-600')
                    }
                >
                    {copy.icon}
                </span>

                <h1 className="mt-4 text-2xl font-bold sm:text-3xl">{copy.title}</h1>

                <p className="mt-3 text-sm leading-relaxed text-muted-foreground">
                    {copy.body}
                </p>
            </div>
        </div>
    );
}
