<?php

use App\Enums\ActivityType;
use App\Enums\TrackGroup;
use App\Models\Activity;
use App\Models\ActivityRepetition;
use App\Models\ScheduleSlot;
use App\Models\User;
use App\Services\SettingsService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Livewire\Component;

new class extends Component
{
    public bool $showCourseSelection = false;

    #[Locked]
    public ?int $selectedSlotId = null;

    public function boot(SettingsService $settings): void
    {
        abort_unless(auth()->user()?->hasRole('student'), 403);
        abort_unless($settings->isPublished(SettingsService::COURSE_SELECTION_PUBLISHED), 403);
    }

    public function openCourseSelection(int $slotId): void
    {
        $this->selectedSlotId = ScheduleSlot::query()->findOrFail($slotId)->id;
        $this->resetValidation('selection');
        $this->showCourseSelection = true;
    }

    public function enroll(int $repetitionId): void
    {
        DB::transaction(function () use ($repetitionId): void {
            $user = User::query()->lockForUpdate()->findOrFail(auth()->id());
            $repetition = ActivityRepetition::query()->with(['activity', 'repetitionSlots.scheduleSlot'])
                ->lockForUpdate()->findOrFail($repetitionId);

            if ($repetition->activity->activity_type !== ActivityType::ENRICHMENT
                || ! $this->isCompatible($repetition->activity, $user)
                || $repetition->repetitionSlots->isEmpty()) {
                throw ValidationException::withMessages(['selection' => 'Questo corso non è disponibile per la tua scelta.']);
            }

            if ($repetition->students()->where('users.id', $user->id)->exists()) {
                throw ValidationException::withMessages(['selection' => 'Sei già iscritto a questa ripetizione.']);
            }

            if ($repetition->students()->count() >= $repetition->max_students) {
                throw ValidationException::withMessages(['selection' => 'Il corso è già pieno.']);
            }

            $assigned = $this->assignedRepetitions($user);
            if ($this->hasConflict($repetition, $assigned)) {
                throw ValidationException::withMessages(['selection' => 'Il corso si sovrappone a un’attività già assegnata.']);
            }

            $repetition->students()->attach($user->id);
        }, attempts: 3);

        $this->resetValidation();
        $this->showCourseSelection = false;
    }

    public function unenroll(int $repetitionId): void
    {
        DB::transaction(function () use ($repetitionId): void {
            $user = User::query()->lockForUpdate()->findOrFail(auth()->id());
            $repetition = ActivityRepetition::query()->with('activity')->lockForUpdate()->findOrFail($repetitionId);
            abort_unless($repetition->activity->activity_type === ActivityType::ENRICHMENT, 403);

            if (! $repetition->students()->where('users.id', $user->id)->exists()) {
                throw ValidationException::withMessages(['selection' => 'Non sei iscritto a questa ripetizione.']);
            }

            $repetition->students()->detach($user->id);
        }, attempts: 3);

        $this->resetValidation();
    }

    public function with(): array
    {
        $user = auth()->user();
        abort_unless($user instanceof User, 403);
        $user->loadMissing('studentProfile.schoolClass');

        $assigned = $this->assignedRepetitions($user);
        $assigned->load(['repetitionSlots.classroom', 'repetitionSlots.user', 'repetitionSlots.secondaryUser', 'user', 'secondaryUser', 'activity.user', 'activity.secondaryUser']);
        $assignments = $assigned
            ->filter(fn (ActivityRepetition $repetition) => in_array($repetition->activity->activity_type, [ActivityType::REMEDIAL, ActivityType::ENRICHMENT], true))
            ->flatMap(fn (ActivityRepetition $repetition) => $repetition->repetitionSlots
                ->each(fn ($slot) => $slot->setRelation('activityRepetition', $repetition)))->groupBy('schedule_slot_id');
        $slots = ScheduleSlot::query()->orderBy('slot_number')->orderBy('day_of_week')->get();
        $selectedSlot = $this->showCourseSelection ? $slots->firstWhere('id', $this->selectedSlotId) : null;
        $repetitions = collect();
        if ($selectedSlot !== null) {
            $repetitions = ActivityRepetition::query()
                ->whereHas('activity', fn (Builder $query) => $query->where('activity_type', ActivityType::ENRICHMENT->value))
                ->whereHas('repetitionSlots', fn (Builder $query) => $query->where('schedule_slot_id', $selectedSlot->id))
                ->whereDoesntHave('students', fn (Builder $query) => $query->where('users.id', $user->id))
                ->with(['activity', 'repetitionSlots.scheduleSlot', 'repetitionSlots.classroom', 'repetitionSlots.user', 'repetitionSlots.secondaryUser', 'user', 'secondaryUser', 'activity.user', 'activity.secondaryUser'])
                ->withCount('students')
                ->orderBy('id')
                ->get()
                ->filter(fn (ActivityRepetition $repetition) => $this->isCompatible($repetition->activity, $user))
                ->each(fn (ActivityRepetition $repetition) => $repetition->repetitionSlots
                    ->each(fn ($slot) => $slot->setRelation('activityRepetition', $repetition)));
        }

        return [
            'slotsByNumber' => $slots->groupBy('slot_number'),
            'days' => $slots->contains('day_of_week', 6) ? ScheduleSlot::DAYS : array_diff_key(ScheduleSlot::DAYS, [6 => true]),
            'assignmentsBySlot' => $assignments,
            'selectedSlot' => $selectedSlot,
            'availableRepetitions' => $repetitions,
            'conflicts' => $repetitions->mapWithKeys(fn (ActivityRepetition $repetition) => [
                $repetition->id => $this->hasConflict($repetition, $assigned),
            ]),
        ];
    }

    private function isCompatible(Activity $activity, User $user): bool
    {
        $profile = $user->studentProfile;
        $studentGroup = $profile?->trackGroup();
        $studentTrack = $profile?->schoolClass?->track;

        return ($activity->track_group === null || $activity->track_group === TrackGroup::TUTTI || $activity->track_group === $studentGroup)
            && ($activity->track === null || ($studentTrack !== null && in_array($studentTrack->value, $activity->track->includedValues(), true)));
    }

    /** @return \Illuminate\Database\Eloquent\Collection<int, ActivityRepetition> */
    private function assignedRepetitions(User $user): \Illuminate\Database\Eloquent\Collection
    {
        return ActivityRepetition::query()
            ->whereHas('students', fn (Builder $query) => $query->where('users.id', $user->id))
            ->with(['activity', 'repetitionSlots.scheduleSlot'])
            ->get();
    }

    /** @param Collection<int, ActivityRepetition> $assigned */
    private function hasConflict(ActivityRepetition $repetition, Collection $assigned): bool
    {
        foreach ($repetition->repetitionSlots as $candidate) {
            foreach ($assigned as $other) {
                if ($other->id === $repetition->id) {
                    continue;
                }

                foreach ($other->repetitionSlots as $existing) {
                    $first = $candidate->scheduleSlot;
                    $second = $existing->scheduleSlot;
                    if ($first->day_of_week === $second->day_of_week
                        && $first->start_time < $second->end_time
                        && $second->start_time < $first->end_time) {
                        return true;
                    }
                }
            }
        }

        return false;
    }
};
?>

<div class="flex flex-col gap-8">
    <x-page-header variant="soft" eyebrow="Viga Special Week / studenti" title="Scelta corsi"
        description="Scegli i corsi di potenziamento disponibili nel tuo orario." />

    <flux:callout icon="information-circle" color="blue">
        <flux:callout.text>La scelta è immediata e riguarda tutti gli slot della ripetizione. Puoi annullarla finché la scelta corsi è attiva.</flux:callout.text>
    </flux:callout>
    <flux:error name="selection" />

    @if ($slotsByNumber->isEmpty())
        <flux:text>Nessuno slot disponibile.</flux:text>
    @else
        <div class="overflow-x-auto rounded-xl border border-zinc-200 bg-white shadow-sm dark:border-zinc-700 dark:bg-zinc-900">
            <table class="w-full min-w-[960px] table-fixed border-collapse text-left text-sm">
                <thead class="bg-zinc-50 dark:bg-zinc-800">
                    <tr>
                        <th scope="col" class="w-24 border-b border-zinc-200 px-4 py-4 dark:border-zinc-700"><span class="sr-only">Slot</span></th>
                        @foreach ($days as $day => $dayName)
                            <th scope="col" class="border-b border-l border-zinc-200 px-4 py-4 text-center font-semibold dark:border-zinc-700">{{ $dayName }}</th>
                        @endforeach
                    </tr>
                </thead>
                <tbody class="divide-y divide-zinc-200 dark:divide-zinc-700">
                    @foreach ($slotsByNumber as $number => $daySlots)
                        <tr wire:key="row-{{ $number }}">
                            <th scope="row" class="bg-zinc-50/70 px-4 py-4 text-center align-top dark:bg-zinc-800/50">Slot {{ $number }}</th>
                            @foreach ($days as $day => $dayName)
                                @php($slot = $daySlots->firstWhere('day_of_week', $day))
                                <td wire:key="cell-{{ $number }}-{{ $day }}" class="border-l border-zinc-200 p-3 align-top dark:border-zinc-700">
                                    @if ($slot)
                                        <div class="flex flex-col items-center gap-3">
                                            <span class="rounded-md bg-zinc-100 px-2 py-1 text-xs dark:bg-zinc-800">{{ $slot->timeRange() }}</span>
                                            @foreach ($assignmentsBySlot->get($slot->id, collect()) as $assignment)
                                                @php($repetition = $assignment->activityRepetition)
                                                @php($remedial = $repetition->activity->activity_type === ActivityType::REMEDIAL)
                                                <div wire:key="assigned-{{ $assignment->id }}" @class([
                                                    'flex w-full flex-col gap-2 rounded-lg border p-3 text-xs',
                                                    'border-amber-200 bg-amber-50 dark:border-amber-800 dark:bg-amber-950' => $remedial,
                                                    'border-violet-200 bg-violet-50/70 dark:border-violet-800 dark:bg-violet-950/30' => ! $remedial,
                                                ])>
                                                    <strong class="text-sm">{{ $repetition->activity->title }}</strong>
                                                    <span>{{ $repetition->name ?: ($repetition->repetition !== null ? 'Ripetizione '.$repetition->repetition : 'Ripetizione senza nome') }}</span>
                                                    @if ($repetition->repetitionSlots->count() > 1)
                                                        <span>Comprende:
                                                            @foreach ($repetition->repetitionSlots as $courseSlot)
                                                                {{ $courseSlot->scheduleSlot->dayName() }} {{ $courseSlot->scheduleSlot->timeRange() }}{{ $loop->last ? '' : ',' }}
                                                            @endforeach
                                                        </span>
                                                    @endif
                                                    @if ($assignment->effectiveTeacher())
                                                        <span>{{ $assignment->effectiveTeacher()->surname }} {{ $assignment->effectiveTeacher()->name }}</span>
                                                    @endif
                                                    @if ($assignment->effectiveSecondaryTeacher())
                                                        <span>{{ $assignment->effectiveSecondaryTeacher()->surname }} {{ $assignment->effectiveSecondaryTeacher()->name }}</span>
                                                    @endif
                                                    <span>{{ $assignment->classroom?->description ?? 'Aula non assegnata' }}</span>
                                                    @if ($remedial)
                                                        <span>Rinforzo assegnato</span>
                                                    @else
                                                        <flux:button size="sm" wire:click="unenroll({{ $repetition->id }})" wire:loading.attr="disabled">Annulla iscrizione</flux:button>
                                                    @endif
                                                </div>
                                            @endforeach
                                            @if (! $assignmentsBySlot->has($slot->id))
                                                <flux:button size="sm" wire:click="openCourseSelection({{ $slot->id }})" wire:loading.attr="disabled"
                                                    :aria-label="'Scegli corsi per '.$slot->dayName().' '.$slot->timeRange()">
                                                    Scegli corsi
                                                </flux:button>
                                            @endif
                                        </div>
                                    @else
                                        <span class="text-zinc-400">—</span>
                                    @endif
                                </td>
                            @endforeach
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif

    <flux:modal wire:model.self="showCourseSelection" class="md:w-3xl">
        <div class="flex flex-col gap-5">
            <div>
                <flux:heading size="lg">Scegli un corso</flux:heading>
                @if ($selectedSlot)
                    <flux:text>{{ $selectedSlot->dayName() }} · Slot {{ $selectedSlot->slot_number }} · {{ $selectedSlot->timeRange() }}</flux:text>
                @else
                    <flux:text>Lo slot selezionato non è più disponibile.</flux:text>
                @endif
            </div>
            <flux:error name="selection" />
            @if ($selectedSlot)
                <div class="flex max-h-[60vh] flex-col gap-3 overflow-y-auto">
                    @forelse ($availableRepetitions as $repetition)
                        @php($assignment = $repetition->repetitionSlots->firstWhere('schedule_slot_id', $selectedSlot->id))
                        <div wire:key="available-{{ $repetition->id }}" class="flex flex-col gap-2 rounded-lg border border-violet-200 bg-violet-50/70 p-4 text-sm dark:border-violet-800 dark:bg-violet-950/30">
                            <strong>{{ $repetition->activity->title }}</strong>
                            <span>{{ $repetition->name ?: ($repetition->repetition !== null ? 'Ripetizione '.$repetition->repetition : 'Ripetizione senza nome') }}</span>
                            @if ($repetition->repetitionSlots->count() > 1)
                                <span>Comprende:
                                    @foreach ($repetition->repetitionSlots as $courseSlot)
                                        {{ $courseSlot->scheduleSlot->dayName() }} {{ $courseSlot->scheduleSlot->timeRange() }}{{ $loop->last ? '' : ',' }}
                                    @endforeach
                                </span>
                            @endif
                            @if ($teacher = $assignment->effectiveTeacher())
                                <span>{{ $teacher->surname }} {{ $teacher->name }}</span>
                            @endif
                            @if ($secondaryTeacher = $assignment->effectiveSecondaryTeacher())
                                <span>{{ $secondaryTeacher->surname }} {{ $secondaryTeacher->name }}</span>
                            @endif
                            <span>{{ $assignment->classroom?->description ?? 'Aula non assegnata' }}</span>
                            <span>{{ $repetition->students_count }} / {{ $repetition->max_students }} posti</span>
                            @if ($repetition->students_count >= $repetition->max_students)
                                <span>Corso pieno</span>
                            @elseif ($conflicts[$repetition->id])
                                <span>In sovrapposizione con un'attività assegnata. Se è un potenziamento, puoi annullare prima l'iscrizione.</span>
                            @else
                                <flux:button size="sm" variant="primary" wire:click="enroll({{ $repetition->id }})" wire:loading.attr="disabled">Scegli</flux:button>
                            @endif
                        </div>
                    @empty
                        <flux:text>Nessun corso disponibile per questo slot.</flux:text>
                    @endforelse
                </div>
            @endif
        </div>
    </flux:modal>
</div>
