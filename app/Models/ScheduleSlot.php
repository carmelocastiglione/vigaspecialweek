<?php

namespace App\Models;

use Database\Factories\ScheduleSlotFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property int $day_of_week ISO weekday: 1 = lunedì, 6 = sabato
 * @property int $slot_number
 * @property string $start_time Formato H:i:s
 * @property string $end_time Formato H:i:s
 */
#[Fillable(['day_of_week', 'slot_number', 'start_time', 'end_time'])]
class ScheduleSlot extends Model
{
    /** @use HasFactory<ScheduleSlotFactory> */
    use HasFactory;

    public const DAYS = [
        1 => 'Lunedì',
        2 => 'Martedì',
        3 => 'Mercoledì',
        4 => 'Giovedì',
        5 => 'Venerdì',
        6 => 'Sabato',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'day_of_week' => 'integer',
            'slot_number' => 'integer',
        ];
    }

    /** @return HasMany<ActivityRepetitionSlot, $this> */
    public function repetitionSlots(): HasMany
    {
        return $this->hasMany(ActivityRepetitionSlot::class);
    }

    public function dayName(): string
    {
        return self::DAYS[$this->day_of_week];
    }

    public function timeRange(): string
    {
        return substr($this->start_time, 0, 5).'–'.substr($this->end_time, 0, 5);
    }
}
