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
        Schema::create('activity_repetition_slots', function (Blueprint $table) {
            $table->id();
            $table->foreignId('activity_repetition_id')->constrained()->cascadeOnDelete();
            $table->foreignId('schedule_slot_id')->constrained()->restrictOnDelete();
            $table->foreignId('classroom_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->text('note')->nullable();
            $table->text('topic')->nullable();
            $table->timestamp('registered_at')->nullable();
            $table->timestamps();

            $table->unique(['activity_repetition_id', 'schedule_slot_id']);
            $table->index(['classroom_id', 'schedule_slot_id']);
            $table->index('schedule_slot_id');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('activity_repetition_slots');
    }
};
