<?php

namespace App\Console\Commands;

use App\Models\ChatConversation;
use App\Models\ChatMessage;
use Illuminate\Console\Command;

/**
 * Keeps the chat relay log bounded: every exchange lives exactly 7 days.
 * Deletes chat_messages older than the window, then conversations created
 * before it that have no messages left (fresh conversations always keep
 * their messages — those are all inside the window by definition). Runs
 * daily via the scheduler (routes/console.php).
 */
class PruneChatMessagesCommand extends Command
{
    /** How long messages and conversations are kept. */
    private const RETENTION_DAYS = 7;

    /**
     * The name and signature of the console command.
     */
    protected $signature = 'prune-chat-messages';

    /**
     * The console command description.
     */
    protected $description = 'Delete chat messages older than 7 days and conversations that stayed empty past the window';

    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $cutoff = now()->subDays(self::RETENTION_DAYS);

        $messages = ChatMessage::query()
            ->where('created_at', '<', $cutoff)
            ->delete();

        $conversations = ChatConversation::query()
            ->where('created_at', '<', $cutoff)
            ->whereDoesntHave('messages')
            ->delete();

        $this->info(sprintf(
            'Pruned %d chat message(s) and %d conversation(s) older than %d days.',
            $messages,
            $conversations,
            self::RETENTION_DAYS,
        ));

        return self::SUCCESS;
    }
}
