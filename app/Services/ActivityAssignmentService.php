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
use LogicException;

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
                    $candidateSlot = $candidate->scheduleSlot
                        ?? throw new LogicException("Slot orario {$candidate->schedule_slot_id} non disponibile.");
                    $existingSlot = $existing->scheduleSlot
                        ?? throw new LogicException("Slot orario {$existing->schedule_slot_id} non disponibile.");

                    if ($this->overlaps($candidateSlot, $existingSlot)) {
                        $conflicts[$candidateSlot->id] = $candidateSlot;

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

    /**
     * @param  list<array{user_id: int, repetition_id: int, slot_id: int}>  $assignments
     * @return array<string, list<string>>
     */
    public function previewMany(array $assignments): array
    {
        [, $errors] = $this->validateMany($assignments, false);

        return $errors;
    }

    /**
     * @param  list<array{user_id: int, repetition_id: int, slot_id: int}>  $assignments
     */
    public function assignMany(array $assignments): void
    {
        if ($assignments === []) {
            throw ValidationException::withMessages(['selection' => 'Seleziona almeno uno slot da assegnare.']);
        }

        DB::transaction(function () use ($assignments): void {
            [$validatedAssignments, $errors] = $this->validateMany($assignments, true);

            if ($errors !== []) {
                throw ValidationException::withMessages([
                    'selection' => collect($errors)->flatten()->first(),
                ]);
            }

            foreach ($validatedAssignments as $assignment) {
                $assignment['repetition']->students()->attach($assignment['user_id'], [
                    'origin' => EnrollmentOrigin::STAFF->value,
                ]);
            }
        }, attempts: 3);
    }

    private function assignInternal(int $userId, int $repetitionId, EnrollmentOrigin $origin, bool $enforceCapacity, ?int $slotId, bool $respectPendingRequests, bool $fromSchedule): void
    {
        DB::transaction(function () use ($userId, $repetitionId, $origin, $enforceCapacity, $slotId, $respectPendingRequests, $fromSchedule): void {
            $repetition = ActivityRepetition::query()->with(['activity.remedialActivity', 'repetitionSlots.scheduleSlot'])
                ->lockForUpdate()->findOrFail($repetitionId);
            $user = User::query()->with(['roles', 'studentProfile.schoolClass'])->lockForUpdate()->findOrFail($userId);
            $assigned = $this->assignedRepetitions($user);

            $this->assertAssignmentAllowed($user, $repetition, $assigned, $enforceCapacity, $slotId, $respectPendingRequests, $fromSchedule);

            $repetition->students()->attach($user->id, ['origin' => $origin->value]);
        }, attempts: 3);
    }

    /**
     * @param  list<array{user_id: int, repetition_id: int, slot_id: int}>  $assignments
     * @return array{
     *     0: list<array{user_id: int, repetition: ActivityRepetition}>,
     *     1: array<string, list<string>>
     * }
     */
    private function validateMany(array $assignments, bool $lock): array
    {
        $assignments = $this->orderedAssignments($assignments);
        if ($assignments === []) {
            return [[], []];
        }

        $userIds = array_values(array_unique(array_column($assignments, 'user_id')));
        $repetitionIds = array_values(array_unique(array_column($assignments, 'repetition_id')));

        $usersQuery = User::query()->with(['roles', 'studentProfile.schoolClass'])->whereKey($userIds)->orderBy('id');
        $repetitionsQuery = ActivityRepetition::query()
            ->with(['activity.remedialActivity', 'repetitionSlots.scheduleSlot'])
            ->whereKey($repetitionIds)
            ->orderBy('id');

        if ($lock) {
            $usersQuery->lockForUpdate();
            $repetitionsQuery->lockForUpdate();
        }

        $users = $usersQuery->get()->keyBy('id');
        $repetitions = $repetitionsQuery->get()->keyBy('id');

        $existingEnrollments = DB::table('activity_repetition_student')
            ->whereIn('user_id', $userIds)
            ->get(['user_id', 'activity_repetition_id']);
        $existingRepetitionIds = $existingEnrollments->pluck('activity_repetition_id')->unique()->all();
        $existingRepetitions = $existingRepetitionIds === []
            ? collect()
            : ActivityRepetition::query()
                ->with(['activity.remedialActivity', 'repetitionSlots.scheduleSlot'])
                ->whereKey($existingRepetitionIds)
                ->get()
                ->keyBy('id');
        $assignedByUser = $existingEnrollments->groupBy('user_id')
            ->map(fn ($enrollments) => $enrollments->map(fn ($enrollment) => $existingRepetitions->get($enrollment->activity_repetition_id))
                ->filter()->values())
            ->all();

        $validated = [];
        $errors = [];

        foreach ($assignments as $assignment) {
            $userId = $assignment['user_id'];
            $repetitionId = $assignment['repetition_id'];
            $slotId = $assignment['slot_id'];
            $user = $users->get($userId);
            $repetition = $repetitions->get($repetitionId);
            $assigned = $assignedByUser[$userId] ?? collect();

            if (! $user instanceof User || ! $repetition instanceof ActivityRepetition) {
                $errors[$userId.':'.$slotId] = ['Lo studente o il corso selezionato non è più disponibile.'];

                continue;
            }

            try {
                $this->assertAssignmentAllowed($user, $repetition, $assigned, false, $slotId, false, false);
            } catch (ValidationException $exception) {
                $errors[$userId.':'.$slotId] = $exception->errors()['selection'] ?? ['Assegnazione non valida.'];

                continue;
            }

            $validated[] = ['user_id' => $userId, 'repetition' => $repetition];
            $assignedByUser[$userId] = $assigned->push($repetition);
        }

        return [$validated, $errors];
    }

    /**
     * @param  list<array{user_id: int, repetition_id: int, slot_id: int}>  $assignments
     * @return list<array{user_id: int, repetition_id: int, slot_id: int}>
     */
    private function orderedAssignments(array $assignments): array
    {
        usort($assignments, fn (array $first, array $second) => [
            $first['user_id'],
            $first['slot_id'],
            $first['repetition_id'],
        ] <=> [
            $second['user_id'],
            $second['slot_id'],
            $second['repetition_id'],
        ]);

        return $assignments;
    }

    /**
     * @param  Collection<int, ActivityRepetition>  $assigned
     */
    private function assertAssignmentAllowed(
        User $user,
        ActivityRepetition $repetition,
        Collection $assigned,
        bool $enforceCapacity,
        ?int $slotId,
        bool $respectPendingRequests,
        bool $fromSchedule,
    ): void {
        abort_unless($user->hasRole('student') || ($fromSchedule && $user->studentProfile()->exists()), 403);

        $type = $repetition->activity->activity_type;
        $typeAllowed = match ($type) {
            ActivityType::ENRICHMENT => $this->isCompatible($repetition->activity, $user),
            ActivityType::REMEDIAL => $fromSchedule,
        };
        if (! $typeAllowed
            || $repetition->repetitionSlots->isEmpty()
            || ($slotId !== null && ! $repetition->repetitionSlots->contains('schedule_slot_id', $slotId))) {
            throw ValidationException::withMessages(['selection' => 'Questo corso non è disponibile per la tua scelta.']);
        }
        if ($assigned->contains('id', $repetition->id)) {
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
        if ($this->conflictingSlots($repetition, $assigned) !== []) {
            throw ValidationException::withMessages(['selection' => 'Il corso si sovrappone a un’attività già assegnata.']);
        }
        if ($respectPendingRequests && $this->conflictsWithRequestedSlots($repetition, $this->pendingRequestSlots($user))) {
            throw ValidationException::withMessages(['selection' => 'Annulla la richiesta di assegnazione prima di scegliere questo corso.']);
        }
    }
}
