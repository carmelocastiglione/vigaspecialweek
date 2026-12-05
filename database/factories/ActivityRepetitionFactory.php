<?php

namespace Database\Factories;

use App\Models\Activity;
use App\Models\ActivityRepetition;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ActivityRepetition>
 */
class ActivityRepetitionFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'activity_id' => Activity::factory(),
            'user_id' => null,
            'secondary_user_id' => null,
            'repetition' => null,
            'name' => null,
            'max_students' => 20,
        ];
    }
}
