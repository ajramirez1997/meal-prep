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
        Schema::create('dishes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('category_id')->nullable()->constrained()->cascadeOnUpdate()->nullOnDelete();
            $table->string('name');
            $table->string('slug')->unique();
            $table->text('description');
            $table->text('ingredients');
            $table->string('serving_size', 50)->default('1 serving');
            $table->decimal('price', 8, 2);
            $table->unsignedInteger('calories');
            $table->decimal('protein', 6, 1);
            $table->decimal('carbs', 6, 1);
            $table->decimal('fat', 6, 1);
            $table->decimal('fiber', 6, 1)->default(0);
            $table->json('allergens')->nullable();
            $table->json('diet_tags')->nullable();
            $table->string('image_path')->nullable();
            $table->json('available_for')->nullable(); // ['lunch', 'dinner']; null = both
            $table->boolean('featured')->default(false);
            $table->unsignedInteger('featured_sort')->nullable();
            $table->boolean('active')->default(true);
            $table->timestamp('archived_at')->nullable();
            $table->unsignedInteger('popularity_score')->default(0); // maintained from paid orders for pre-order sorting
            $table->timestamps();

            $table->index(['active', 'featured']);
            $table->index(['category_id', 'active']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('dishes');
    }
};
