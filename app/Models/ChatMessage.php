<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * One exchanged chat message in the relay log: either typed in the on-site
 * widget ("site") or received from the Messenger thread ("facebook", the
 * page admin's reply). Rows are written once by ChatController /
 * MessengerWebhookController and never updated; the daily prune-chat-messages
 * command deletes anything past the 7-day window.
 *
 * @property int $id
 * @property int $conversation_id
 * @property string $direction
 * @property string $body
 * @property Carbon $created_at
 */
#[Fillable(['conversation_id', 'direction', 'body', 'created_at'])]
class ChatMessage extends Model
{
    /** Sent from the on-site widget (relayed into Messenger when linked). */
    public const DIRECTION_SITE = 'site';

    /** Received from the Messenger thread (a reply from the Page). */
    public const DIRECTION_FACEBOOK = 'facebook';

    /** Append-only log — rows are written once, never updated. */
    public const UPDATED_AT = null;

    protected function casts(): array
    {
        return [
            'created_at' => 'datetime',
        ];
    }

    /**
     * The conversation this message belongs to.
     *
     * @return BelongsTo<ChatConversation, $this>
     */
    public function conversation(): BelongsTo
    {
        return $this->belongsTo(ChatConversation::class, 'conversation_id');
    }

    /**
     * True for messages typed on the site (as opposed to received from
     * Messenger).
     */
    public function isFromSite(): bool
    {
        return $this->direction === self::DIRECTION_SITE;
    }
}
