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
        // Minimal message log so the admin can later review what the
        // Messenger bot exchanged with each visitor (no admin UI yet).
        Schema::create('messenger_messages', function (Blueprint $table) {
            $table->id();
            $table->string('psid')->index();
            // Null while the PSID is not linked to a site account; detached
            // (not deleted) if the account is ever removed.
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            // "in" = visitor to page, "out" = page to visitor.
            $table->string('direction', 3);
            $table->text('body');
            $table->timestamp('created_at')->index();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('messenger_messages');
    }
};
