<?php

namespace App\Models;

use Database\Factories\ActivityRepetitionFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property int $activity_id
 * @property int|null $user_id
 * @property int|null $secondary_user_id
 * @property int|null $repetition Numero progressivo della ripetizione dell'attività
 * @property string|null $name
 * @property int $max_students
 */
#[Fillable(['activity_id', 'user_id', 'secondary_user_id', 'repetition', 'name', 'max_students'])]
class ActivityRepetition extends Model
{
    /** @use HasFactory<ActivityRepetitionFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'repetition' => 'integer',
            'max_students' => 'integer',
        ];
    }

    /** @return BelongsTo<Activity, $this> */
    public function activity(): BelongsTo
    {
        return $this->belongsTo(Activity::class);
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

    public function effectiveTeacher(): ?User
    {
        return $this->user ?? $this->activity->user;
    }

    public function effectiveSecondaryTeacher(): ?User
    {
        return $this->secondaryUser ?? $this->activity->secondaryUser;
    }

    /** @return HasMany<ActivityRepetitionSlot, $this> */
    public function repetitionSlots(): HasMany
    {
        return $this->hasMany(ActivityRepetitionSlot::class);
    }

    /** @return BelongsToMany<User, $this> */
    public function students(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'activity_repetition_student')->withPivot('origin')->withTimestamps();
    }
}
