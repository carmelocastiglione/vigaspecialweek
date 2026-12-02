<?php

namespace App\Models;

use App\Enums\TrackGroup;
use Database\Factories\StudentProfileFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

#[Fillable(['school_class_id', 'internal_id'])]
class StudentProfile extends Model
{
    /** @use HasFactory<StudentProfileFactory> */
    use HasFactory;

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<SchoolClass, $this> */
    public function schoolClass(): BelongsTo
    {
        return $this->belongsTo(SchoolClass::class);
    }

    /** Biennio for years 1-2, triennio for years 3-5, null when the student has no class. */
    public function trackGroup(): ?TrackGroup
    {
        $year = $this->schoolClass?->year;

        return match (true) {
            $year === null => null,
            $year <= 2 => TrackGroup::BIENNIO,
            default => TrackGroup::TRIENNIO,
        };
    }

    /** @return BelongsToMany<TeachingAssignment, $this> */
    public function recommendingAssignments(): BelongsToMany
    {
        return $this->belongsToMany(TeachingAssignment::class, 'recovery_recommendations')->withTimestamps();
    }
}
