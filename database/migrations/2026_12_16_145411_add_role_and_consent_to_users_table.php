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
            $table->string('phone', 32)->nullable()->after('password');
            $table->string('role', 20)->default('customer')->index()->after('phone');
            $table->timestamp('terms_accepted_at')->nullable()->after('role');
            $table->timestamp('marketing_opt_in_at')->nullable()->after('terms_accepted_at');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['phone', 'role', 'terms_accepted_at', 'marketing_opt_in_at']);
        });
    }
};
