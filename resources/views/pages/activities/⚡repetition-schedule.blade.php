<?php

use App\Enums\ActivityType;
use App\Models\Activity;
use App\Models\ActivityRepetition;
use App\Models\ActivityRepetitionSlot;
use App\Models\Classroom;
use App\Models\ScheduleSlot;
use App\Models\User;
use Flux\Flux;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Locked;
use Livewire\Component;

new class extends Component
{
    #[Locked]
    public int $activityId;

    #[Locked]
    public int $repetitionId;

    #[Locked]
    public ActivityType $activityType;

    #[Locked]
    public bool $embedded = false;

    #[Locked]
    public ?int $editingId = null;

    #[Locked]
    public int $formVersion = 0;

    #[Locked]
    public ?string $confirmationHash = null;

    #[Locked]
    public array $warnings = [];

    public ?int $scheduleSlotId = null;

    public ?int $classroomId = null;

    public ?int $teacherId = null;

    public ?int $secondaryTeacherId = null;

    public function boot(): void
    {
        abort_unless(auth()->user()?->hasRole('admin'), 403);
    }

    public function mount(
        ActivityType $activityType,
        Activity $activity,
        ActivityRepetition $repetition,
        bool $embedded = false,
        ?int $initialSlotId = null,
        ?int $initialClassroomId = null,
        ?int $initialTeacherId = null,
        ?int $initialSecondaryTeacherId = null,
        ?int $initialAssignmentId = null,
    ): void
    {
        abort_unless($activity->activity_type === $activityType && $repetition->activity_id === $activity->id, 404);
        $this->authorize('update', $activity);
        $this->activityType = $activityType;
        $this->activityId = $activity->id;
        $this->repetitionId = $repetition->id;
        $this->embedded = $embedded;
        if ($embedded && $initialAssignmentId !== null) {
            $this->edit($initialAssignmentId);
        } elseif ($embedded) {
            $this->scheduleSlotId = $initialSlotId;
            $this->classroomId = $initialClassroomId;
            $this->teacherId = $initialTeacherId;
            $this->secondaryTeacherId = $initialSecondaryTeacherId;
        }
    }

    private function activity(): Activity
    {
        $activity = Activity::query()->where('activity_type', $this->activityType->value)->findOrFail($this->activityId);
        $this->authorize('update', $activity);

        return $activity;
    }

    private function repetition(bool $lock = false): ActivityRepetition
    {
        return $this->activity()->activityRepetitions()
            ->when($lock, fn ($query) => $query->lockForUpdate())
            ->findOrFail($this->repetitionId);
    }

    public function edit(int $id): void
    {
        $repetition = $this->repetition();
        $assignment = $repetition->repetitionSlots()->findOrFail($id);
        $this->editingId = $assignment->id;
        $this->scheduleSlotId = $assignment->schedule_slot_id;
        $this->classroomId = $assignment->classroom_id;
        $this->teacherId = $assignment->user_id;
        $this->secondaryTeacherId = $assignment->secondary_user_id;
        $this->formVersion++;
        $this->reset('confirmationHash', 'warnings');
        $this->resetValidation();
    }

    public function save(): void
    {
        $this->saveAssignment(false);
    }

    public function confirmSave(): void
    {
        $this->saveAssignment(true);
    }

    private function saveAssignment(bool $confirmed): void
    {
        $saved = DB::transaction(function () use ($confirmed): bool {
            $repetition = $this->repetition(true);
            $assignment = $this->editingId === null ? null : $repetition->repetitionSlots()->lockForUpdate()->findOrFail($this->editingId);
            $validated = $this->validate([
                'scheduleSlotId' => [
                    'required', 'integer', Rule::exists('schedule_slots', 'id'),
                    Rule::unique('activity_repetition_slots', 'schedule_slot_id')->where('activity_repetition_id', $repetition->id)->ignore($assignment),
                ],
                'classroomId' => ['nullable', 'integer', Rule::exists('classrooms', 'id')],
                'teacherId' => ['nullable', 'integer', Rule::exists('users', 'id')->where(fn (Builder $query) => $query->whereIn('id', User::query()->teachers()->select('id')))],
                'secondaryTeacherId' => ['nullable', 'integer', Rule::exists('users', 'id')->where(fn (Builder $query) => $query->whereIn('id', User::query()->teachers()->select('id')))],
            ], attributes: ['scheduleSlotId' => 'slot', 'classroomId' => 'aula', 'teacherId' => 'docente', 'secondaryTeacherId' => 'secondo docente']);

            $slot = ScheduleSlot::query()->findOrFail($validated['scheduleSlotId']);
            $warnings = $this->conflicts($repetition, $slot, $assignment);
            if ($assignment?->registered_at !== null) {
                array_unshift($warnings, 'Il registro di questo slot è chiuso. La modifica manterrà i dati del registro.');
            }

            $hash = hash('sha256', json_encode([
                $validated, $assignment?->id, $assignment?->registered_at?->toJSON(), $assignment?->updated_at?->toJSON(), $warnings,
            ], JSON_THROW_ON_ERROR));

            if ($warnings !== [] && (! $confirmed || $this->confirmationHash !== $hash)) {
                $this->warnings = $warnings;
                $this->confirmationHash = $hash;

                return false;
            }

            $data = [
                'schedule_slot_id' => $slot->id,
                'classroom_id' => $validated['classroomId'],
                'user_id' => $validated['teacherId'],
                'secondary_user_id' => $validated['secondaryTeacherId'],
            ];
            if ($assignment) {
                $assignment->update($data);
            } else {
                $repetition->repetitionSlots()->create($data);
            }

            return true;
        });

        if ($saved) {
            $editing = $this->editingId !== null;
            $this->cancelEdit();
            Flux::toast(text: $editing ? 'Orario aggiornato.' : 'Slot assegnato.', variant: 'success');
            if ($this->embedded) {
                $this->dispatch('schedule-updated');
            }
        }
    }

    private function conflicts(ActivityRepetition $repetition, ScheduleSlot $slot, ?ActivityRepetitionSlot $assignment): array
    {
        $studentIds = $repetition->students()->pluck('users.id');
        $teacherIds = collect([
        $this->teacherId ?? $repetition->effectiveTeacher()?->id,
        $this->secondaryTeacherId ?? $repetition->effectiveSecondaryTeacher()?->id,
        ])->filter()->unique();
        $warnings = [];

        $others = ActivityRepetitionSlot::query()
            ->when($assignment, fn ($query) => $query->whereKeyNot($assignment->id))
            ->whereHas('scheduleSlot', fn ($query) => $query->where('day_of_week', $slot->day_of_week)
                ->where('start_time', '<', $slot->end_time)->where('end_time', '>', $slot->start_time))
            ->with([
                'scheduleSlot',
                'activityRepetition.activity.user',
                'activityRepetition.activity.secondaryUser',
                'activityRepetition.user',
                'activityRepetition.secondaryUser',
                'activityRepetition.students' => fn ($query) => $query->whereIn('users.id', $studentIds),
            ])
            ->orderBy('id')->get();

        foreach ($others as $other) {
            $reasons = [];
            if ($this->classroomId !== null && $other->classroom_id === $this->classroomId) {
                $reasons[] = 'aula';
            }
            $otherTeacherIds = [
                $other->effectiveTeacher()?->id,
                $other->effectiveSecondaryTeacher()?->id,
            ];
            if ($teacherIds->intersect(array_filter($otherTeacherIds))->isNotEmpty()) {
                $reasons[] = 'docente';
            }
            $students = $other->activityRepetition->students;
            if ($students->isNotEmpty()) {
                $reasons[] = 'studenti: '.$students->map(fn (User $student) => $student->surname.' '.$student->name)->sort()->implode(', ');
            }
            if ($reasons !== []) {
                $otherSlot = $other->scheduleSlot;
                $warnings[] = $other->activityRepetition->activity->title.' · ripetizione '.($other->activityRepetition->name ?: ($other->activityRepetition->repetition ?? $other->activityRepetition->id))
                    .' · '.$otherSlot->dayName().' '.$otherSlot->timeRange().' ('.implode('; ', $reasons).')';
            }
        }

        return $warnings;
    }

    public function cancelEdit(): void
    {
        $this->reset('editingId', 'scheduleSlotId', 'classroomId', 'teacherId', 'secondaryTeacherId', 'confirmationHash', 'warnings');
        $this->formVersion++;
        $this->resetValidation();
    }

    public function delete(int $id): void
    {
        DB::transaction(function () use ($id): void {
            $assignment = $this->repetition(true)->repetitionSlots()->lockForUpdate()->findOrFail($id);
            $assignment->delete();
        });

        if ($this->editingId === $id) {
            $this->cancelEdit();
        }
        Flux::toast(text: 'Slot rimosso dalla ripetizione.', variant: 'success');
        if ($this->embedded) {
            $this->dispatch('schedule-updated');
        }
    }

    public function with(): array
    {
        $activity = $this->activity();
        $repetition = $this->repetition()->load(['user', 'secondaryUser', 'activity.user', 'activity.secondaryUser']);

        return [
            'activity' => $activity,
            'repetition' => $repetition,
            'routePrefix' => $this->activityType === ActivityType::REMEDIAL ? 'remedial-activities' : 'enrichment-activities',
            'scheduleSlots' => ScheduleSlot::query()->orderBy('day_of_week')->orderBy('start_time')->get(),
            'classrooms' => Classroom::query()->orderBy('description')->get()
                ->sortBy(fn (Classroom $classroom) => mb_strtolower(filled($classroom->internal_id) ? $classroom->internal_id : $classroom->description)),
            'assignments' => $repetition->repetitionSlots()->with([
                'scheduleSlot',
                'classroom',
                'user',
                'secondaryUser',
                'activityRepetition.user',
                'activityRepetition.secondaryUser',
                'activityRepetition.activity.user',
                'activityRepetition.activity.secondaryUser',
            ])->get()
                ->sortBy(fn ($assignment) => sprintf('%d-%s', $assignment->scheduleSlot->day_of_week, $assignment->scheduleSlot->start_time))
                ->groupBy(fn ($assignment) => $assignment->scheduleSlot->day_of_week),
        ];
    }
};
?>

<div class="flex flex-col gap-6">
    @unless ($embedded)
    <div><flux:link :href="route($routePrefix.'.repetitions', $activity)" wire:navigate>Torna alle ripetizioni</flux:link></div>
    @endunless
    <div class="space-y-2">
        @php($repetitionTeacher = $repetition->effectiveTeacher())
        @php($repetitionSecondaryTeacher = $repetition->effectiveSecondaryTeacher())
        <flux:heading size="xl" level="1">Gestisci orario</flux:heading>
        <flux:subheading size="lg">{{ $activity->title }} · {{ filled($repetition->name) ? $repetition->name : ($repetition->repetition !== null ? 'Ripetizione '.$repetition->repetition : 'Ripetizione senza nome') }}</flux:subheading>
        <flux:text>
            Docente della ripetizione: {{ $repetitionTeacher ? $repetitionTeacher->name.' '.$repetitionTeacher->surname : 'Non assegnato' }}
            · Secondo docente: {{ $repetitionSecondaryTeacher ? $repetitionSecondaryTeacher->name.' '.$repetitionSecondaryTeacher->surname : 'Non assegnato' }}
        </flux:text>
    </div>
    <flux:card class="space-y-4">
        <flux:heading level="2">{{ $editingId === null ? 'Assegna uno slot' : 'Modifica assegnazione' }}</flux:heading>
        @if ($scheduleSlots->isEmpty())
            <flux:text>Nessuno slot disponibile. Configura prima gli slot nelle impostazioni amministrative.</flux:text>
            <flux:link :href="route('settings.admin.slots')" wire:navigate>Configura slot</flux:link>
        @else
            <form wire:submit="save" class="grid gap-4 sm:grid-cols-2">
                <flux:select wire:model="scheduleSlotId" label="Slot orario">
                    <flux:select.option value="">Seleziona uno slot</flux:select.option>
                    @foreach ($scheduleSlots as $slot)
                        <flux:select.option :value="$slot->id" wire:key="option-slot-{{ $slot->id }}">{{ $slot->dayName() }} · Slot {{ $slot->slot_number }} · {{ $slot->timeRange() }}</flux:select.option>
                    @endforeach
                </flux:select>
                <flux:select wire:model="classroomId" label="Aula (facoltativa)">
                    <flux:select.option value="">Nessuna aula</flux:select.option>
                    @foreach ($classrooms as $classroom)
                        <flux:select.option :value="$classroom->id" wire:key="classroom-{{ $classroom->id }}">{{ $classroom->description }}{{ filled($classroom->internal_id) ? ' ('.$classroom->internal_id.')' : '' }}</flux:select.option>
                    @endforeach
                </flux:select>
                <div>
                    <livewire:user-search-select wire:model="teacherId" label="Docente dello slot (facoltativo)" :teachers-only="true" :key="'schedule-teacher-'.$formVersion" />
                    <flux:error name="teacherId" />
                    <flux:description>Se lasci vuoto, viene ereditato dalla ripetizione o dall'attività: {{ $repetitionTeacher ? $repetitionTeacher->name.' '.$repetitionTeacher->surname : 'nessun docente assegnato' }}.</flux:description>
                </div>
                <div>
                    <livewire:user-search-select wire:model="secondaryTeacherId" label="Secondo docente dello slot (facoltativo)" :teachers-only="true" :key="'schedule-secondary-teacher-'.$formVersion" />
                    <flux:error name="secondaryTeacherId" />
                    <flux:description>Se lasci vuoto, viene ereditato dalla ripetizione o dall'attività: {{ $repetitionSecondaryTeacher ? $repetitionSecondaryTeacher->name.' '.$repetitionSecondaryTeacher->surname : 'nessun secondo docente assegnato' }}.</flux:description>
                </div>
                @if ($warnings !== [])
                    <div class="space-y-2 rounded-lg border border-amber-400 p-4 sm:col-span-2">
                        <flux:heading>Conferma necessaria</flux:heading>
                        @foreach ($warnings as $warning)
                            <flux:text wire:key="warning-{{ $loop->index }}">{{ $warning }}</flux:text>
                        @endforeach
                        <flux:button type="button" variant="primary" wire:click="confirmSave" wire:loading.attr="disabled" wire:target="confirmSave">Conferma e salva</flux:button>
                    </div>
                @endif
                <div class="flex flex-wrap gap-2 sm:col-span-2">
                    <flux:button type="submit" variant="primary" wire:loading.attr="disabled" wire:target="save">{{ $editingId === null ? 'Assegna slot' : 'Salva modifiche' }}</flux:button>
                    @if (! $embedded && ($editingId !== null || $warnings !== []))
                        <flux:button type="button" wire:click="cancelEdit">Annulla</flux:button>
                    @endif
                    @if ($embedded && $editingId !== null)
                        <flux:button type="button" variant="danger" wire:click="delete({{ $editingId }})" wire:confirm="Rimuovere lo slot? Anche se il registro è chiuso, saranno eliminati i suoi dati, incluse note e argomento.">Rimuovi</flux:button>
                    @endif
                </div>
            </form>
        @endif
    </flux:card>
    @unless ($embedded)
    <flux:card class="space-y-4">
        <flux:heading level="2">Slot assegnati</flux:heading>
        @forelse ($assignments as $day => $dayAssignments)
            <section wire:key="day-{{ $day }}" class="space-y-3 border-t border-zinc-200 pt-4 dark:border-zinc-700">
                <flux:heading>{{ ScheduleSlot::DAYS[$day] }}</flux:heading>
                <div class="space-y-3">
                    @foreach ($dayAssignments as $assignment)
                        @php($slotPrimaryTeacher = $assignment->effectiveTeacher())
                        @php($slotSecondaryTeacher = $assignment->effectiveSecondaryTeacher())
                        <article wire:key="assignment-{{ $assignment->id }}" class="rounded-xl border border-zinc-200 p-4 dark:border-zinc-700">
                            <div class="flex flex-wrap items-start justify-between gap-4">
                                <div class="min-w-0 flex-1">
                                    <div class="flex flex-wrap items-center gap-2">
                                        <flux:heading size="sm">Slot {{ $assignment->scheduleSlot->slot_number }} · {{ $assignment->scheduleSlot->timeRange() }}</flux:heading>
                                        @if ($assignment->registered_at)
                                            <flux:badge size="sm" color="amber">Registro chiuso</flux:badge>
                                        @endif
                                    </div>
                                    <dl class="mt-3 grid gap-x-6 gap-y-3 sm:grid-cols-2 lg:grid-cols-3">
                                        <div>
                                            <dt class="text-sm text-zinc-500 dark:text-zinc-400">Aula</dt>
                                            <dd class="font-medium">{{ $assignment->classroom?->description ?? 'Non assegnata' }}{{ filled($assignment->classroom?->internal_id) ? ' ('.$assignment->classroom->internal_id.')' : '' }}</dd>
                                        </div>
                                        <div>
                                            <dt class="text-sm text-zinc-500 dark:text-zinc-400">Docente</dt>
                                            <dd class="font-medium">{{ $slotPrimaryTeacher ? $slotPrimaryTeacher->name.' '.$slotPrimaryTeacher->surname : 'Non assegnato' }}</dd>
                                        </div>
                                        <div>
                                            <dt class="text-sm text-zinc-500 dark:text-zinc-400">Secondo docente</dt>
                                            <dd class="font-medium">{{ $slotSecondaryTeacher ? $slotSecondaryTeacher->name.' '.$slotSecondaryTeacher->surname : 'Non assegnato' }}</dd>
                                        </div>
                                    </dl>
                                </div>
                                <div class="flex gap-2">
                                    <flux:button type="button" size="sm" wire:click="edit({{ $assignment->id }})">Modifica</flux:button>
                                    <flux:button type="button" size="sm" variant="danger" wire:click="delete({{ $assignment->id }})" wire:confirm="Rimuovere lo slot? Anche se il registro è chiuso, saranno eliminati i suoi dati, incluse note e argomento." wire:loading.attr="disabled" wire:target="delete({{ $assignment->id }})">Rimuovi</flux:button>
                                </div>
                            </div>
                        </article>
                    @endforeach
                </div>
            </section>
        @empty
            <flux:text>Nessuno slot assegnato a questa ripetizione.</flux:text>
        @endforelse
    </flux:card>
    @endunless
</div>