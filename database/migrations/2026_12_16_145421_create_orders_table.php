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
        Schema::create('orders', function (Blueprint $table) {
            $table->id();
            $table->string('order_number', 30)->unique();
            $table->foreignId('user_id')->constrained()->cascadeOnUpdate()->restrictOnDelete();
            $table->string('storefront', 20)->index();
            $table->string('type', 20); // single, subscription
            $table->string('mode', 20)->nullable(); // menu, calorie (site B / C plans)
            $table->string('status', 20)->default('unpaid')->index();
            $table->string('meals', 10); // lunch, dinner, both
            $table->unsignedInteger('days');
            $table->date('start_date');
            $table->date('end_date');
            $table->foreignId('calorie_tier_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('promo_code_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('delivery_area_id')->nullable()->constrained()->nullOnDelete();
            $table->string('contact_name');
            $table->string('phone', 32);
            $table->string('address');
            $table->string('landmark')->nullable();
            $table->string('delivery_window', 50)->nullable();
            $table->text('notes')->nullable();
            $table->text('allergies')->nullable();
            $table->decimal('subtotal', 10, 2)->default(0);
            $table->decimal('delivery_fee', 8, 2)->default(0);
            $table->decimal('discount', 10, 2)->default(0);
            $table->decimal('total', 10, 2)->default(0);
            $table->timestamps();

            $table->index(['status', 'storefront']);
            $table->index(['user_id', 'created_at']);
            $table->index(['start_date', 'end_date']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('orders');
    }
};
