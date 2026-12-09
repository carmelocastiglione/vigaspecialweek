<?php

namespace App\Services;

use App\Enums\ActivityType;
use App\Enums\EnrollmentOrigin;
use App\Enums\TrackGroup;
use App\Models\Activity;
use App\Models\ActivityRepetition;
use App\Models\ScheduleSlot;
use App\Models\User;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ActivityAssignmentService
{
    public function isCompatible(Activity $activity, User $user): bool
    {
        $user->loadMissing('studentProfile.schoolClass');
        $profile = $user->studentProfile;
        $studentGroup = $profile?->trackGroup();
        $studentTrack = $profile?->schoolClass?->track;

        return ($activity->track_group === null || $activity->track_group === TrackGroup::TUTTI || $activity->track_group === $studentGroup)
            && ($activity->track === null || ($studentTrack !== null && in_array($studentTrack->value, $activity->track->includedValues(), true)));
    }

    /** @return \Illuminate\Database\Eloquent\Collection<int, ActivityRepetition> */
    public function assignedRepetitions(User $user): \Illuminate\Database\Eloquent\Collection
    {
        return $user->assignedRepetitions()
            ->with(['activity', 'repetitionSlots.scheduleSlot'])
            ->get();
    }

    /** @param Collection<int, ActivityRepetition> $assigned
     * @return list<ScheduleSlot>
     */
    public function conflictingSlots(ActivityRepetition $repetition, Collection $assigned): array
    {
        $conflicts = [];
        foreach ($repetition->repetitionSlots as $candidate) {
            foreach ($assigned as $other) {
                if ($other->id === $repetition->id) {
                    continue;
                }

                foreach ($other->repetitionSlots as $existing) {
                    if ($this->overlaps($candidate->scheduleSlot, $existing->scheduleSlot)) {
                        $conflicts[$candidate->scheduleSlot->id] = $candidate->scheduleSlot;

                        continue 3;
                    }
                }
            }
        }

        $conflicts = array_values($conflicts);
        usort($conflicts, fn (ScheduleSlot $a, ScheduleSlot $b) => [$a->day_of_week, $a->start_time, $a->id] <=> [$b->day_of_week, $b->start_time, $b->id]);

        return $conflicts;
    }

    /** @param Collection<int, ActivityRepetition> $assigned */
    public function slotIsOccupied(ScheduleSlot $slot, Collection $assigned): bool
    {
        return $assigned->contains(fn (ActivityRepetition $repetition) => $repetition->repetitionSlots
            ->contains(fn ($assignment) => $this->overlaps($slot, $assignment->scheduleSlot)));
    }

    public function overlaps(ScheduleSlot $first, ScheduleSlot $second): bool
    {
        return $first->day_of_week === $second->day_of_week
            && $first->start_time < $second->end_time
            && $second->start_time < $first->end_time;
    }

    /** A retained request is pending whenever no assigned activity overlaps its slot. */
    public function pendingRequests(): Builder
    {
        return DB::table('activity_assignment_requests')
            ->join('schedule_slots', 'schedule_slots.id', '=', 'activity_assignment_requests.schedule_slot_id')
            ->whereNotExists(fn (Builder $query) => $query->selectRaw('1')->from('activity_repetition_student as enrollment')
                ->join('activity_repetition_slots as occupied', 'occupied.activity_repetition_id', '=', 'enrollment.activity_repetition_id')
                ->join('schedule_slots as occupied_slots', 'occupied_slots.id', '=', 'occupied.schedule_slot_id')
                ->whereColumn('enrollment.user_id', 'activity_assignment_requests.user_id')
                ->whereColumn('occupied_slots.day_of_week', 'schedule_slots.day_of_week')
                ->whereColumn('occupied_slots.start_time', '<', 'schedule_slots.end_time')
                ->whereColumn('schedule_slots.start_time', '<', 'occupied_slots.end_time'));
    }

    /** @return \Illuminate\Database\Eloquent\Collection<int, ScheduleSlot> */
    public function pendingRequestSlots(User $user): \Illuminate\Database\Eloquent\Collection
    {
        return ScheduleSlot::query()->whereIn('id', $this->pendingRequests()
            ->where('activity_assignment_requests.user_id', $user->id)
            ->select('activity_assignment_requests.schedule_slot_id'))->get();
    }

    /** @param Collection<int, ScheduleSlot> $requestedSlots */
    public function conflictsWithRequestedSlots(ActivityRepetition $repetition, Collection $requestedSlots): bool
    {
        return $repetition->repetitionSlots->contains(fn ($assignment) => $requestedSlots
            ->contains(fn (ScheduleSlot $slot) => $this->overlaps($assignment->scheduleSlot, $slot)));
    }

    public function assign(int $userId, int $repetitionId, EnrollmentOrigin $origin, bool $enforceCapacity, ?int $slotId = null, bool $respectPendingRequests = false): void
    {
        $this->assignInternal($userId, $repetitionId, $origin, $enforceCapacity, $slotId, $respectPendingRequests, false);
    }

    public function assignFromSchedule(int $userId, int $repetitionId, int $slotId): void
    {
        $this->assignInternal($userId, $repetitionId, EnrollmentOrigin::STAFF, false, $slotId, false, true);
    }

    private function assignInternal(int $userId, int $repetitionId, EnrollmentOrigin $origin, bool $enforceCapacity, ?int $slotId, bool $respectPendingRequests, bool $fromSchedule): void
    {
        DB::transaction(function () use ($userId, $repetitionId, $origin, $enforceCapacity, $slotId, $respectPendingRequests, $fromSchedule): void {
            $repetition = ActivityRepetition::query()->with(['activity.remedialActivity', 'repetitionSlots.scheduleSlot'])
                ->lockForUpdate()->findOrFail($repetitionId);
            $user = User::query()->lockForUpdate()->findOrFail($userId);
            abort_unless($user->hasRole('student') || ($fromSchedule && $user->studentProfile()->exists()), 403);

            $type = $repetition->activity->activity_type;
            if (($type !== ActivityType::ENRICHMENT && ! ($fromSchedule && $type === ActivityType::REMEDIAL))
                || ($type === ActivityType::ENRICHMENT && ! $this->isCompatible($repetition->activity, $user))
                || $repetition->repetitionSlots->isEmpty()
                || ($slotId !== null && ! $repetition->repetitionSlots->contains('schedule_slot_id', $slotId))) {
                throw ValidationException::withMessages(['selection' => 'Questo corso non è disponibile per la tua scelta.']);
            }
            if ($repetition->students()->where('users.id', $user->id)->exists()) {
                throw ValidationException::withMessages(['selection' => 'Sei già iscritto a questa ripetizione.']);
            }
            if ($enforceCapacity && $repetition->students()->count() >= $repetition->max_students) {
                throw ValidationException::withMessages(['selection' => 'Il corso è già pieno.']);
            }
            $subjectId = $type === ActivityType::REMEDIAL ? $repetition->activity->remedialActivity?->subject_id : null;
            if ($subjectId !== null && $user->assignedRepetitions()->whereHas('activity', fn ($query) => $query
                ->where('activity_type', ActivityType::REMEDIAL->value)
                ->whereHas('remedialActivity', fn ($query) => $query->where('subject_id', $subjectId)))->exists()) {
                throw ValidationException::withMessages(['selection' => 'Lo studente è già assegnato a una ripetizione di rinforzo per questa materia.']);
            }
            if ($this->conflictingSlots($repetition, $this->assignedRepetitions($user)) !== []) {
                throw ValidationException::withMessages(['selection' => 'Il corso si sovrappone a un’attività già assegnata.']);
            }
            if ($respectPendingRequests && $this->conflictsWithRequestedSlots($repetition, $this->pendingRequestSlots($user))) {
                throw ValidationException::withMessages(['selection' => 'Annulla la richiesta di assegnazione prima di scegliere questo corso.']);
            }

            $repetition->students()->attach($user->id, ['origin' => $origin->value]);
        }, attempts: 3);
    }
}
