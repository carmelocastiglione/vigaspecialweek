<?php

namespace Database\Factories;

use App\Models\ActivityRepetition;
use App\Models\ActivityRepetitionSlot;
use App\Models\ScheduleSlot;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ActivityRepetitionSlot>
 */
class ActivityRepetitionSlotFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'activity_repetition_id' => ActivityRepetition::factory(),
            'schedule_slot_id' => ScheduleSlot::factory(),
            'classroom_id' => null,
            'user_id' => null,
            'secondary_user_id' => null,
            'note' => null,
            'topic' => null,
            'registered_at' => null,
        ];
    }
}
