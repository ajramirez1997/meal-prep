<?php

namespace App\Services;

use App\Models\ChatConversation;
use App\Models\User;
use Illuminate\Support\Str;

/**
 * Finds or creates the one conversation behind every chat interaction, in a
 * fixed priority: the signed-in user's row first, then the guest token from
 * the widget payload, then Meta's page-scoped ID (PSID) for webhook events.
 * The guest token doubles as the ?ref= of the m.me deep link, so the webhook
 * can bind Meta's PSID to exactly this row once the visitor opens it.
 */
class ChatConversationService
{
    /** Length of the guest tokens this service generates (the m.me ref). */
    private const TOKEN_LENGTH = 16;

    /**
     * The conversation for a site-side caller (ChatController): signed-in
     * users resolve by user_id, guests by their guest token, and a caller
     * with neither gets a fresh conversation with a server-generated token.
     * A signed-in user without a conversation adopts their guest token's
     * row when it exists (a guest who logs in keeps their history); an
     * existing user conversation gains the payload's token when it is still
     * free, so the continue link and the webhook binding work for them too.
     */
    public function resolveForSite(?User $user, ?string $guestToken): ChatConversation
    {
        if ($user !== null) {
            return $this->resolveForUser($user, $guestToken);
        }

        if ($guestToken !== null && $guestToken !== '') {
            return ChatConversation::query()->firstOrCreate([
                'guest_token' => $guestToken,
            ]);
        }

        return ChatConversation::query()->create([
            'guest_token' => $this->newGuestToken(),
        ]);
    }

    /**
     * The conversation behind Meta's page-scoped ID, created unbound when
     * the PSID was never seen (someone messaging the Page directly, or a
     * postback whose ref predates the site conversation).
     */
    public function forPsid(string $psid): ChatConversation
    {
        return ChatConversation::query()->firstOrCreate([
            'psid' => $psid,
        ]);
    }

    /**
     * A fresh guest token checked against the table for uniqueness.
     */
    public function newGuestToken(): string
    {
        do {
            $token = Str::random(self::TOKEN_LENGTH);
        } while (ChatConversation::query()->where('guest_token', $token)->exists());

        return $token;
    }

    /**
     * Resolution for signed-in users: the user's own row wins; a still
     * unbound conversation behind the guest token is adopted when the user
     * has none (a guest who logs in keeps their history); the payload's
     * token is attached to an existing row while the token is free.
     */
    private function resolveForUser(User $user, ?string $guestToken): ChatConversation
    {
        $conversation = ChatConversation::query()
            ->where('user_id', $user->id)
            ->first();

        if ($conversation !== null) {
            $this->attachGuestToken($conversation, $guestToken);

            return $conversation;
        }

        $hasToken = $guestToken !== null && $guestToken !== '';

        $guestConversation = $hasToken
            ? ChatConversation::query()->where('guest_token', $guestToken)->first()
            : null;

        // Adopt only an unbound row — a token already claimed by another
        // account (shared browser) must never leak their conversation.
        if ($guestConversation !== null && $guestConversation->user_id === null) {
            $guestConversation->forceFill(['user_id' => $user->id])->save();

            return $guestConversation;
        }

        $attributes = ['user_id' => $user->id];

        if (
            $hasToken
            && ! ChatConversation::query()->where('guest_token', $guestToken)->exists()
        ) {
            $attributes['guest_token'] = $guestToken;
        }

        return ChatConversation::query()->create($attributes);
    }

    /**
     * Attaches the payload's guest token to the user's conversation while
     * it has none and the token is free, so the continue link and the
     * webhook binding work for signed-in users too.
     */
    private function attachGuestToken(ChatConversation $conversation, ?string $guestToken): void
    {
        if (
            $conversation->guest_token !== null
            || $guestToken === null
            || $guestToken === ''
            || ChatConversation::query()->where('guest_token', $guestToken)->exists()
        ) {
            return;
        }

        $conversation->forceFill(['guest_token' => $guestToken])->save();
    }
}
