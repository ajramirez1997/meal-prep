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
        Schema::create('messenger_links', function (Blueprint $table) {
            $table->id();
            // One linking row per user: the row is created on demand when the
            // signed-in customer opens the chat panel, so psid and linked_at
            // stay null until they actually open the m.me link on Messenger.
            $table->foreignId('user_id')->unique()->constrained()->restrictOnDelete();
            // Meta's page-scoped ID (PSID). Nullable because the token is
            // generated before the first Messenger contact; unique so a PSID
            // can only ever belong to one site account (re-linking moves it).
            $table->string('psid')->unique()->nullable();
            // The opaque ?ref= token carried by the m.me deep link and echoed
            // back in the messaging_postbacks webhook event.
            $table->string('link_token', 16)->unique();
            $table->timestamp('linked_at')->nullable();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('messenger_links');
    }
};
