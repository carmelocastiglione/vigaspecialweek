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
        Schema::table('activity_repetitions', function (Blueprint $table) {
            $table->foreignId('secondary_user_id')->nullable()->constrained('users')->nullOnDelete();
        });

        Schema::table('activity_repetition_slots', function (Blueprint $table) {
            $table->foreignId('secondary_user_id')->nullable()->constrained('users')->nullOnDelete();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('activity_repetitions', function (Blueprint $table) {
            $table->dropForeign(['secondary_user_id']);
            $table->dropColumn('secondary_user_id');
        });

        Schema::table('activity_repetition_slots', function (Blueprint $table) {
            $table->dropForeign(['secondary_user_id']);
            $table->dropColumn('secondary_user_id');
        });
    }
};
