<?php

namespace App\Models;

use App\Enums\Track;
use Carbon\Carbon;
use Database\Factories\SchoolClassFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property string|null $internal_id
 * @property string $description
 * @property int $year
 * @property string $section
 * @property Track|null $track
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['description', 'internal_id', 'year', 'section', 'track'])]

class SchoolClass extends Model
{
    /** @use HasFactory<SchoolClassFactory> */
    use HasFactory;

    protected function casts(): array
    {
        return [
            'track' => Track::class,
        ];
    }

    /** @param Builder<static> $query */
    #[Scope]
    protected function forTrack(Builder $query, Track $track): void
    {
        $query->whereIn('track', $track->includedValues());
    }

    /** @return HasMany<TeachingAssignment, $this> */
    public function teachingAssignments(): HasMany
    {
        return $this->hasMany(TeachingAssignment::class);
    }

    /** @return HasMany<StudentProfile, $this> */
    public function studentProfiles(): HasMany
    {
        return $this->hasMany(StudentProfile::class);
    }

    /** @return HasMany<TeacherProfile, $this> */
    public function coordinators(): HasMany
    {
        return $this->hasMany(TeacherProfile::class, 'coordinator_class_id');
    }
}
