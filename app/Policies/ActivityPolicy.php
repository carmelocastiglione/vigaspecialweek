<?php

namespace App\Policies;

use App\Enums\ActivityType;
use App\Enums\TrackGroup;
use App\Models\Activity;
use App\Models\User;

class ActivityPolicy
{
    public function browseStudentActivities(User $user): bool
    {
        return $user->hasRole('student');
    }

    public function viewStudentActivity(User $user, Activity $activity): bool
    {
        if (! $user->hasRole('student') || $activity->activity_type !== ActivityType::ENRICHMENT) {
            return false;
        }

        $studentGroup = $user->studentProfile?->trackGroup();

        return $studentGroup === null
            || $activity->track_group === null
            || in_array($activity->track_group, [TrackGroup::TUTTI, $studentGroup], true);
    }

    public function likeActivityAsStudent(User $user, Activity $activity): bool
    {
        return $this->viewStudentActivity($user, $activity);
    }

    /**
     * Determine whether the user can view any models.
     */
    public function viewAny(User $user): bool
    {
        return false;
    }

    /**
     * Determine whether the user can view the model.
     */
    public function view(User $user, Activity $model): bool
    {
        return $user->can('activities.view');
    }

    /**
     * Determine whether the user can create models.
     */
    public function create(User $user): bool
    {
        return $user->can('activities.create');
    }

    /**
     * Determine whether the user can update the model.
     */
    public function update(User $user, Activity $model): bool
    {
        return $user->can('activities.edit');
    }

    /**
     * Determine whether the user can delete the model.
     */
    public function delete(User $user, Activity $model): bool
    {
        return $user->can('activities.delete');
    }

    /**
     * Determine whether the user can restore the model.
     */
    public function restore(User $user, Activity $model): bool
    {
        return $user->can('activities.restore');
    }

    /**
     * Determine whether the user can permanently delete the model.
     */
    public function forceDelete(User $user, Activity $model): bool
    {
        return $user->can('activities.forceDelete');
    }
}
