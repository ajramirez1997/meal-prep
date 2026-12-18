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
        Schema::create('promotions', function (Blueprint $table) {
            $table->id();
            $table->string('title');
            $table->text('description');
            $table->string('banner_path')->nullable();
            $table->string('discount_type', 20)->default('none'); // none, percent, fixed
            $table->decimal('discount_value', 8, 2)->nullable();
            $table->timestamp('starts_at');
            $table->timestamp('ends_at');
            $table->json('storefronts')->nullable(); // null = all storefronts
            $table->boolean('active')->default(true);
            $table->boolean('email_enabled')->default(false);
            $table->timestamp('email_queued_at')->nullable();
            $table->timestamps();

            $table->index(['active', 'starts_at', 'ends_at']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('promotions');
    }
};
