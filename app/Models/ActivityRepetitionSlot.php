<?php

namespace App\Models;

use Database\Factories\ActivityRepetitionSlotFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $activity_repetition_id
 * @property int $schedule_slot_id
 * @property int|null $classroom_id
 * @property int|null $user_id
 * @property int|null $secondary_user_id
 * @property string|null $note
 * @property string|null $topic Argomento della lezione
 * @property Carbon|null $registered_at Chiusura del registro dello slot
 */
#[Fillable(['activity_repetition_id', 'schedule_slot_id', 'classroom_id', 'user_id', 'secondary_user_id', 'note', 'topic', 'registered_at'])]
class ActivityRepetitionSlot extends Model
{
    /** @use HasFactory<ActivityRepetitionSlotFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'registered_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<ActivityRepetition, $this> */
    public function activityRepetition(): BelongsTo
    {
        return $this->belongsTo(ActivityRepetition::class);
    }

    /** @return BelongsTo<ScheduleSlot, $this> */
    public function scheduleSlot(): BelongsTo
    {
        return $this->belongsTo(ScheduleSlot::class);
    }

    /** @return BelongsTo<Classroom, $this> */
    public function classroom(): BelongsTo
    {
        return $this->belongsTo(Classroom::class);
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<User, $this> */
    public function secondaryUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'secondary_user_id');
    }

    /** Docente dello slot, della ripetizione o dell'attività, in ordine di priorità. */
    public function effectiveTeacher(): ?User
    {
        return $this->user ?? $this->activityRepetition->effectiveTeacher();
    }

    /** Secondo docente dello slot, della ripetizione o dell'attività, in ordine di priorità. */
    public function effectiveSecondaryTeacher(): ?User
    {
        return $this->secondaryUser ?? $this->activityRepetition->effectiveSecondaryTeacher();
    }
}
