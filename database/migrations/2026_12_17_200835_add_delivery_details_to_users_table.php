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
        Schema::table('users', function (Blueprint $table) {
            $table->string('landmark')->nullable()->after('address');
            $table->string('allergies')->nullable()->after('landmark');
            $table->foreignId('delivery_area_id')
                ->nullable()
                ->after('allergies')
                ->constrained('delivery_areas')
                ->nullOnDelete();
            $table->string('delivery_window')->nullable()->after('delivery_area_id');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropConstrainedForeignId('delivery_area_id');
            $table->dropColumn(['landmark', 'allergies', 'delivery_window']);
        });
    }
};
