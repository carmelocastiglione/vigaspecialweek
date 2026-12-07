<?php

use App\Enums\ActivityType;
use App\Enums\EnrollmentOrigin;
use App\Models\ActivityRepetition;
use App\Models\ScheduleSlot;
use App\Models\User;
use App\Services\ActivityAssignmentService;
use App\Services\SettingsService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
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
        $slot = ScheduleSlot::query()->findOrFail($slotId);
        if (app(ActivityAssignmentService::class)->pendingRequests()
            ->where('activity_assignment_requests.user_id', auth()->id())
            ->where('activity_assignment_requests.schedule_slot_id', $slot->id)->exists()) {
            throw ValidationException::withMessages(['selection' => 'Annulla la richiesta di assegnazione prima di scegliere un corso per questo slot.']);
        }

        $this->selectedSlotId = $slot->id;
        $this->resetValidation('selection');
        $this->showCourseSelection = true;
    }

    public function enroll(int $repetitionId): void
    {
        app(ActivityAssignmentService::class)->assign(auth()->id(), $repetitionId, EnrollmentOrigin::STUDENT, true, respectPendingRequests: true);

        $this->resetValidation();
        $this->showCourseSelection = false;
    }

    public function requestAssignment(): void
    {
        DB::transaction(function (): void {
            $user = User::query()->lockForUpdate()->findOrFail(auth()->id());
            $slot = ScheduleSlot::query()->findOrFail($this->selectedSlotId);
            $service = app(ActivityAssignmentService::class);
            if ($slot->slot_number === 3 || $service->slotIsOccupied($slot, $service->assignedRepetitions($user))) {
                throw ValidationException::withMessages(['selection' => 'Non puoi richiedere un’assegnazione per questo slot.']);
            }
            DB::table('activity_assignment_requests')->updateOrInsert(
                ['user_id' => $user->id, 'schedule_slot_id' => $slot->id],
                ['updated_at' => now(), 'created_at' => now()],
            );
        }, attempts: 3);
        $this->resetValidation();
        $this->showCourseSelection = false;
    }

    public function cancelAssignmentRequest(int $slotId): void
    {
        DB::transaction(function () use ($slotId): void {
            $user = User::query()->lockForUpdate()->findOrFail(auth()->id());
            $request = DB::table('activity_assignment_requests')->where('user_id', $user->id)
                ->where('schedule_slot_id', $slotId);
            if ($request->exists() && ! app(ActivityAssignmentService::class)->pendingRequests()
                ->where('activity_assignment_requests.user_id', $user->id)
                ->where('activity_assignment_requests.schedule_slot_id', $slotId)->exists()) {
                throw ValidationException::withMessages(['selection' => 'Non puoi annullare una richiesta già soddisfatta.']);
            }
            $request->delete();
        }, attempts: 3);
        $this->resetValidation('selection');
    }

    public function unenroll(int $repetitionId): void
    {
        DB::transaction(function () use ($repetitionId): void {
            $repetition = ActivityRepetition::query()->with('activity')->lockForUpdate()->findOrFail($repetitionId);
            $user = User::query()->lockForUpdate()->findOrFail(auth()->id());
            abort_unless($repetition->activity->activity_type === ActivityType::ENRICHMENT, 403);

            $enrollment = $repetition->students()->where('users.id', $user->id)->first();
            if ($enrollment === null) {
                throw ValidationException::withMessages(['selection' => 'Non sei iscritto a questa ripetizione.']);
            }
            if ($enrollment->pivot->origin !== EnrollmentOrigin::STUDENT->value) {
                throw ValidationException::withMessages(['selection' => 'Non puoi annullare un’iscrizione che non hai scelto tu.']);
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

        $service = app(ActivityAssignmentService::class);
        $requestedSlots = $service->pendingRequestSlots($user);
        $assigned = $service->assignedRepetitions($user);
        $assigned->load(['repetitionSlots.user', 'repetitionSlots.secondaryUser', 'user', 'secondaryUser', 'activity.user', 'activity.secondaryUser']);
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
                ->with([
                    'activity' => fn (BelongsTo $relation) => $relation->getQuery()->withExists([
                        'likedByUsers as liked_by_current_user' => fn (Builder $query) => $query->where('users.id', $user->id),
                    ]),
                    'repetitionSlots.scheduleSlot', 'repetitionSlots.user', 'repetitionSlots.secondaryUser', 'user', 'secondaryUser', 'activity.user', 'activity.secondaryUser',
                ])
                ->withCount('students')
                ->orderBy('id')
                ->get()
                ->filter(fn (ActivityRepetition $repetition) => $repetition->students_count < $repetition->max_students
                    && $service->isCompatible($repetition->activity, $user))
                ->sortByDesc(fn (ActivityRepetition $repetition) => $repetition->activity->liked_by_current_user)
                ->each(fn (ActivityRepetition $repetition) => $repetition->repetitionSlots
                    ->each(fn ($slot) => $slot->setRelation('activityRepetition', $repetition)));
        }

        return [
            'slotsByNumber' => $slots->groupBy('slot_number'),
            'days' => $slots->contains('day_of_week', 6) ? ScheduleSlot::DAYS : array_diff_key(ScheduleSlot::DAYS, [6 => true]),
            'assignmentsBySlot' => $assignments,
            'selectedSlot' => $selectedSlot,
            'requestedSlots' => $requestedSlots->modelKeys(),
            'availableRepetitions' => $repetitions,
            'requestConflicts' => $repetitions->mapWithKeys(fn (ActivityRepetition $repetition) => [
                $repetition->id => $service->conflictsWithRequestedSlots($repetition, $requestedSlots),
            ]),
            'conflicts' => $repetitions->mapWithKeys(fn (ActivityRepetition $repetition) => [
                $repetition->id => array_map(
                    fn (ScheduleSlot $slot) => $slot->dayName().' '.$slot->timeRange(),
                    $service->conflictingSlots($repetition, $assigned),
                ),
            ]),
        ];
    }

};
?>

<div class="flex flex-col gap-8">
    <x-page-header variant="soft" eyebrow="Viga Special Week / studenti" title="Scelta corsi"
        description="Scegli i corsi di potenziamento disponibili nel tuo orario." />

    <flux:callout icon="information-circle" color="blue">
        <flux:callout.text>
            Scegli le tue attività preferite. Potrai scegliere le attività dalla durata superiore alle due ore solamente se non avranno sovrapposizioni con corsi già scelti o assegnati.
            <strong>Se non scegli nessuna attività per uno slot, ti verrà assegnata un'attività d'ufficio nei prossimi giorni</strong>
        </flux:callout.text>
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
                                <td wire:key="cell-{{ $number }}-{{ $day }}" class="border-l border-zinc-200 p-3 text-center align-top dark:border-zinc-700">
                                    @if ($slot)
                                        <div class="flex flex-col items-center gap-3">
                                            <span class="rounded-md bg-zinc-100 px-2 py-1 text-xs dark:bg-zinc-800">{{ $slot->timeRange() }}</span>
                                            @foreach ($assignmentsBySlot->get($slot->id, collect()) as $assignment)
                                                @php($repetition = $assignment->activityRepetition)
                                                @php($remedial = $repetition->activity->activity_type === ActivityType::REMEDIAL)
                                                <div wire:key="assigned-{{ $assignment->id }}" @class([
                                                    'flex w-full flex-col gap-2 rounded-lg border p-3 text-center text-xs',
                                                    'border-amber-200 bg-amber-50 dark:border-amber-800 dark:bg-amber-950' => $remedial,
                                                    'border-violet-200 bg-violet-50/70 dark:border-violet-800 dark:bg-violet-950/30' => ! $remedial,
                                                ])>
                                                    <strong class="text-sm">{{ $repetition->activity->title }}</strong>
                                                    @if (filled($repetition->name))
                                                        <span>{{ $repetition->name }}</span>
                                                    @endif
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
                                                    @if ($remedial)
                                                        <span>Rinforzo assegnato</span>
                                                    @elseif ($repetition->pivot->origin === EnrollmentOrigin::STUDENT->value)
                                                        <flux:button size="sm" wire:click="unenroll({{ $repetition->id }})" wire:loading.attr="disabled">Annulla iscrizione</flux:button>
                                                    @else
                                                        <span>Attività assegnata</span>
                                                    @endif
                                                </div>
                                            @endforeach
                                            @if ($slot->slot_number !== 3 && ! $assignmentsBySlot->has($slot->id))
                                                @if (in_array($slot->id, $requestedSlots))
                                                    <div class="flex w-full flex-col gap-2 rounded-lg border border-sky-200 bg-sky-50 p-3 text-center text-xs dark:border-sky-800 dark:bg-sky-950/30">
                                                        <strong class="text-sm">In attesa di assegnazione</strong>
                                                        <flux:button size="sm" wire:click="cancelAssignmentRequest({{ $slot->id }})" wire:loading.attr="disabled">Annulla richiesta</flux:button>
                                                    </div>
                                                @else
                                                    <flux:button size="sm" wire:click="openCourseSelection({{ $slot->id }})" wire:loading.attr="disabled"
                                                        :aria-label="'Scegli corsi per '.$slot->dayName().' '.$slot->timeRange()">
                                                        Scegli corsi
                                                    </flux:button>
                                                @endif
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
                    @foreach ($availableRepetitions as $repetition)
                        @php($assignment = $repetition->repetitionSlots->firstWhere('schedule_slot_id', $selectedSlot->id))
                        <div wire:key="available-{{ $repetition->id }}" class="flex flex-col gap-2 rounded-lg border border-violet-200 bg-violet-50/70 p-4 text-sm dark:border-violet-800 dark:bg-violet-950/30">
                            <strong>{{ $repetition->activity->title }}</strong>
                            @if ($repetition->activity->liked_by_current_user)
                                <flux:badge size="sm" color="amber" class="self-start">Attività preferita</flux:badge>
                            @endif
                            @if (filled($repetition->name))
                                <span>{{ $repetition->name }}</span>
                            @endif
                            @if (filled($repetition->activity->description))
                                <details>
                                    <summary class="cursor-pointer font-medium text-violet-700 dark:text-violet-300">Mostra descrizione</summary>
                                    <p class="mt-2 whitespace-pre-line">{{ $repetition->activity->description }}</p>
                                </details>
                            @endif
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
                            @if ($conflicts[$repetition->id] !== [])
                                <span class="rounded-lg bg-red-100 p-3 text-red-900 dark:bg-red-950 dark:text-red-100">Sovrapposizione con un'altra attività già assegnata ({{ implode('; ', $conflicts[$repetition->id]) }})</span>
                            @endif
                            @if ($requestConflicts[$repetition->id])
                                <span>Annulla la richiesta di assegnazione prima di scegliere questo corso.</span>
                            @endif
                            @if ($conflicts[$repetition->id] === [] && ! $requestConflicts[$repetition->id])
                                <flux:button size="sm" variant="primary" wire:click="enroll({{ $repetition->id }})" wire:loading.attr="disabled">Scegli</flux:button>
                            @endif
                        </div>
                    @endforeach
                    @if (! in_array($selectedSlot->id, $requestedSlots) && $selectedSlot->slot_number !== 3)
                        <div class="flex flex-col gap-2 rounded-lg border border-amber-200 bg-amber-50 p-4 text-sm dark:border-amber-800 dark:bg-amber-950/30">
                            <strong>Assegnami a un corso scelto dallo staff</strong>
                            <span>Non ho trovato nessun corso di mio gradimento o disponibile. Voglio che lo staff, nei prossimi giorni, decida per me quale corso seguire. Sono consapevole del fatto che non potrò modificare il corso che verrà scelto per me.</span>
                            <flux:button size="sm" variant="danger" wire:click="requestAssignment" wire:loading.attr="disabled">Ho capito</flux:button>
                        </div>
                    @endif
                </div>
            @endif
        </div>
    </flux:modal>
</div>
