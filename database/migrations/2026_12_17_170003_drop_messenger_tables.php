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
        // Superseded by chat_conversations + chat_messages (both tables are
        // empty — the Messenger relay rework landed before any data existed).
        Schema::dropIfExists('messenger_messages');
        Schema::dropIfExists('messenger_links');
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::create('messenger_links', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained()->restrictOnDelete();
            $table->string('psid')->unique()->nullable();
            $table->string('link_token', 16)->unique();
            $table->timestamp('linked_at')->nullable();
            $table->timestamps();
        });

        Schema::create('messenger_messages', function (Blueprint $table) {
            $table->id();
            $table->string('psid')->index();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('direction', 3);
            $table->text('body');
            $table->timestamp('created_at')->index();
        });
    }
};
