<?php

namespace Database\Factories;

use App\Models\ScheduleSlot;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ScheduleSlot>
 */
class ScheduleSlotFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'day_of_week' => fake()->numberBetween(1, 6),
            'slot_number' => fake()->unique()->numberBetween(1, 1000),
            'start_time' => '08:00:00',
            'end_time' => '10:00:00',
        ];
    }
}
