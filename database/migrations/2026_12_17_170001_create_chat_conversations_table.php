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
        Schema::create('chat_conversations', function (Blueprint $table) {
            $table->id();
            // The signed-in customer behind the conversation, bound at
            // resolution time (or adopted later when a guest's token row is
            // claimed after login). Nullable because guests are identified
            // by their guest token instead; unique because one account has
            // exactly one conversation.
            $table->foreignId('user_id')->nullable()->unique()->constrained()->nullOnDelete();
            // The guest's identity: a random 16-character token the widget
            // generates per browser + storefront. It doubles as the ?ref=
            // of the m.me deep link, echoed back by Meta's
            // messaging_postbacks webhook event, which is how a conversation
            // becomes linked. Nullable because webhook-only visitors have
            // no site side yet.
            $table->string('guest_token', 32)->nullable()->unique();
            // Meta's page-scoped ID (PSID), bound by the webhook postback.
            // Nullable while unlinked; unique so one Messenger thread maps
            // to exactly one conversation (re-binding moves it).
            $table->string('psid')->nullable()->unique();
            // Stamped whenever a message is appended; drives the 7-day
            // history window and the daily prune command.
            $table->timestamp('last_message_at')->nullable()->index();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('chat_conversations');
    }
};
