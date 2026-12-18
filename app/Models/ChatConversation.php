<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;

/**
 * One site-side chat thread: a visitor (signed-in user or anonymous guest
 * token) talking with the business through the on-site widget, relayed into
 * the business's real Messenger thread once Meta's page-scoped ID (PSID)
 * is bound. Every message — site and Facebook — hangs off this row, so the
 * widget's 7-day history, the webhook and the daily prune all work from a
 * single place. Exactly one identity column (user_id, guest_token, psid)
 * may be shared between rows: each is unique.
 *
 * @property int $id
 * @property int|null $user_id
 * @property string|null $guest_token
 * @property string|null $psid
 * @property Carbon|null $last_message_at
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
#[Fillable(['user_id', 'guest_token', 'psid'])]
class ChatConversation extends Model
{
    protected function casts(): array
    {
        return [
            'last_message_at' => 'datetime',
        ];
    }

    /**
     * True once Meta's page-scoped ID is bound: site messages are relayed
     * into the real Messenger thread.
     */
    public function isLinked(): bool
    {
        return $this->psid !== null;
    }

    /**
     * The signed-in customer this conversation belongs to, null for guests.
     *
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * The immutable message log, oldest first when fetched with orderBy.
     *
     * @return HasMany<ChatMessage, $this>
     */
    public function messages(): HasMany
    {
        return $this->hasMany(ChatMessage::class, 'conversation_id');
    }

    /**
     * The newest message of the conversation.
     *
     * @return HasOne<ChatMessage, $this>
     */
    public function latestMessage(): HasOne
    {
        return $this->hasOne(ChatMessage::class, 'conversation_id')->latestOfMany();
    }

    /**
     * Narrows to the conversation matching the caller's identity: the
     * signed-in user's row when a user is given, the guest-token row
     * otherwise. Callers guarantee one of the two is non-null.
     *
     * @param  Builder<ChatConversation>  $query
     */
    public function scopeForIdentity(
        Builder $query,
        ?User $user,
        ?string $guestToken,
    ): void {
        if ($user !== null) {
            $query->where('user_id', $user->id);

            return;
        }

        if ($guestToken !== null) {
            $query->where('guest_token', $guestToken);
        }
    }

    /**
     * Appends one message to the immutable log and stamps the conversation
     * so the 7-day history window and the prune command track activity.
     */
    public function appendMessage(string $direction, string $body): ChatMessage
    {
        $this->forceFill(['last_message_at' => now()])->save();

        return $this->messages()->create([
            'direction' => $direction,
            'body' => $body,
        ]);
    }
}
