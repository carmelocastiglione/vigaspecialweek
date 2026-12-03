<?php

namespace Database\Seeders;

use App\Models\ScheduleSlot;
use Illuminate\Database\Seeder;

class ScheduleSlotSeeder extends Seeder
{
    /**
     * Moduli da 2 ore, dal lunedì al venerdì, 8–14.
     * Gli slot esistenti non vengono sovrascritti, per non perdere le modifiche dell'amministratore.
     */
    public function run(): void
    {
        $modules = [['08:00', '10:00'], ['10:00', '12:00'], ['12:00', '14:00']];

        foreach (range(1, 5) as $day) {
            foreach ($modules as $index => [$start, $end]) {
                ScheduleSlot::firstOrCreate(
                    ['day_of_week' => $day, 'slot_number' => $index + 1],
                    ['start_time' => $start.':00', 'end_time' => $end.':00'],
                );
            }
        }
    }
}
