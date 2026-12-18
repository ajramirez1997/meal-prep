<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        // The chat log itself: site messages relayed into Messenger plus
        // the page admin's replies arriving through the webhook.
        Schema::create('chat_messages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('conversation_id')
                ->constrained('chat_conversations')
                ->cascadeOnDelete();
            // "site" = typed in the on-site widget, "facebook" = received
            // from the Messenger thread.
            $table->string('direction', 10);
            $table->text('body');
            // Immutable log: written once, never updated, pruned after the
            // 7-day window by the prune-chat-messages command.
            $table->timestamp('created_at')->index();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('chat_messages');
    }
};
