<?php

use App\Enums\ActivityType;
use App\Models\Activity;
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
    public ActivityType $activityType;

    #[Locked]
    public ?int $editingId = null;

    #[Locked]
    public int $formVersion = 0;

    #[Locked]
    public ?int $suggestedNumber = null;

    #[Locked]
    public bool $noNextNumber = false;

    public ?int $number = null;

    public ?string $name = null;

    public ?int $teacherId = null;

    public ?int $secondaryTeacherId = null;

    public int $maxStudents = 20;

    public function boot(): void
    {
        abort_unless(auth()->user()?->hasRole('admin'), 403);
    }

    public function mount(ActivityType $activityType, Activity $activity): void
    {
        abort_unless($activity->activity_type === $activityType, 404);
        $this->authorize('update', $activity);
        $this->activityType = $activityType;
        $this->activityId = $activity->id;
        $this->setCreationDefaults($activity);
    }

    private function activity(): Activity
    {
        $activity = Activity::query()->where('activity_type', $this->activityType->value)->findOrFail($this->activityId);
        $this->authorize('update', $activity);

        return $activity;
    }

    public function edit(int $id): void
    {
        $repetition = $this->activity()->activityRepetitions()->findOrFail($id);
        $this->editingId = $repetition->id;
        $this->number = $repetition->repetition;
        $this->name = $repetition->name;
        $this->teacherId = $repetition->user_id;
        $this->secondaryTeacherId = $repetition->secondary_user_id;
        $this->maxStudents = $repetition->max_students;
        $this->formVersion++;
        $this->resetValidation();
    }

    public function save(): void
    {
        $activity = $this->activity();
        $repetition = $this->editingId === null
            ? null
            : $activity->activityRepetitions()->findOrFail($this->editingId);

        $validated = $this->validate([
            'number' => [
                'nullable', 'integer', 'min:0', 'max:32767',
                Rule::unique('activity_repetitions', 'repetition')->where('activity_id', $activity->id)->ignore($repetition),
            ],
            'name' => ['nullable', 'string', 'max:255'],
            'teacherId' => ['nullable', 'integer', Rule::exists('users', 'id')->where(fn (Builder $query) => $query->whereIn('id', User::query()->teachers()->select('id')))],
            'secondaryTeacherId' => ['nullable', 'integer', Rule::exists('users', 'id')->where(fn (Builder $query) => $query->whereIn('id', User::query()->teachers()->select('id')))],
            'maxStudents' => ['required', 'integer', 'min:0', 'max:2147483647'],
        ], attributes: [
            'number' => 'numero',
            'name' => 'nome',
            'teacherId' => 'docente',
            'secondaryTeacherId' => 'secondo docente',
            'maxStudents' => 'numero massimo di studenti',
        ]);

        $data = [
            'repetition' => $validated['number'],
            'name' => filled($validated['name']) ? $validated['name'] : null,
            'user_id' => $validated['teacherId'],
            'secondary_user_id' => $validated['secondaryTeacherId'],
            'max_students' => $validated['maxStudents'],
        ];

        if ($repetition) {
            $repetition->update($data);
        } else {
            $activity->activityRepetitions()->create($data);
        }

        $this->cancelEdit();
        Flux::toast(text: $repetition ? 'Ripetizione aggiornata.' : 'Ripetizione aggiunta.', variant: 'success');
    }

    public function cancelEdit(): void
    {
        $activity = $this->activity();
        $this->reset('editingId', 'number', 'name', 'teacherId', 'secondaryTeacherId');
        $this->formVersion++;
        $this->resetValidation();
        $this->setCreationDefaults($activity);
    }

    private function setCreationDefaults(Activity $activity): void
    {
        $this->teacherId = null;
        $this->secondaryTeacherId = null;
        $this->maxStudents = $activity->max_students;
        $this->suggestNextNumber($activity);
    }

    private function suggestNextNumber(Activity $activity): void
    {
        $highest = (int) $activity->activityRepetitions()->max('repetition');
        $this->suggestedNumber = $highest < 32767 ? $highest + 1 : null;
        $this->number = $this->suggestedNumber;
        $this->noNextNumber = $this->number === null;
        $this->resetValidation('number');
    }

    public function delete(int $id): void
    {
        $activity = $this->activity();
        $deleted = DB::transaction(function () use ($activity, $id): bool {
            $repetition = $activity->activityRepetitions()->lockForUpdate()->findOrFail($id);

            if ($repetition->students()->exists() || $repetition->repetitionSlots()->exists()) {
                return false;
            }

            $repetition->delete();

            return true;
        });

        if (! $deleted) {
            Flux::toast(text: 'Impossibile eliminare la ripetizione: sono presenti studenti o slot collegati.', variant: 'danger');

            return;
        }

        if ($this->editingId === $id) {
            $this->cancelEdit();
        } elseif ($this->editingId === null && $this->number === $this->suggestedNumber) {
            $this->suggestNextNumber($activity);
        }

        Flux::toast(text: 'Ripetizione eliminata.', variant: 'success');
    }

    public function with(): array
    {
        $activity = $this->activity()->load(['user', 'secondaryUser']);

        return [
            'activity' => $activity,
            'routePrefix' => $this->activityType === ActivityType::REMEDIAL ? 'remedial-activities' : 'enrichment-activities',
            'pluralLabel' => $this->activityType === ActivityType::REMEDIAL ? 'rinforzi' : 'potenziamenti',
            'singularLabel' => $this->activityType === ActivityType::REMEDIAL ? 'rinforzo' : 'potenziamento',
            'repetitions' => $activity->activityRepetitions()
                ->with(['user', 'secondaryUser', 'activity.user', 'activity.secondaryUser', 'repetitionSlots.scheduleSlot'])
                ->withCount('students')
                ->orderBy('repetition')
                ->orderBy('id')
                ->get(),
        ];
    }
};
?>

<div class="flex flex-col gap-6">
    <div>
        <flux:link :href="route($routePrefix.'.index')" wire:navigate>Torna ai {{ $pluralLabel }}</flux:link>
    </div>

    <div>
        <flux:heading size="xl" level="1">Ripetizioni</flux:heading>
        <flux:subheading size="lg">{{ $activity->title }}</flux:subheading>
    </div>

    <flux:card>
        <flux:heading level="2">{{ $editingId === null ? 'Nuova ripetizione' : 'Modifica ripetizione' }}</flux:heading>
        <form wire:submit="save" class="mt-4 grid gap-4 sm:grid-cols-2">
            <div>
                <flux:input wire:model="number" type="number" min="0" max="32767" label="Numero progressivo (facoltativo)" />
                @if ($editingId === null && $noNextNumber)
                    <flux:description>Non è disponibile un numero progressivo successivo. Scegli un numero libero oppure lascia il campo vuoto.</flux:description>
                @endif
            </div>
            <flux:input wire:model="name" type="text" maxlength="255" label="Titolo (facoltativo)" />
            <div>
                <livewire:user-search-select wire:model="teacherId" label="Docente della ripetizione (facoltativo)" :teachers-only="true" :key="'teacher-'.$formVersion" />
                <flux:error name="teacherId" />
                <flux:description>Se lasci vuoto, viene ereditato dall'attività: {{ $activity->user ? $activity->user->name.' '.$activity->user->surname : 'nessun docente assegnato' }}.</flux:description>
            </div>
            <div>
                <livewire:user-search-select wire:model="secondaryTeacherId" label="Secondo docente della ripetizione (facoltativo)" :teachers-only="true" :key="'secondary-teacher-'.$formVersion" />
                <flux:error name="secondaryTeacherId" />
                <flux:description>Se lasci vuoto, viene ereditato dall'attività: {{ $activity->secondaryUser ? $activity->secondaryUser->name.' '.$activity->secondaryUser->surname : 'nessun secondo docente assegnato' }}.</flux:description>
            </div>
            <flux:input wire:model="maxStudents" type="number" min="0" max="2147483647" label="Numero massimo di studenti" />
            <div class="flex flex-wrap gap-2 sm:items-end">
                <flux:button type="submit" variant="primary" wire:loading.attr="disabled" wire:target="save">
                    {{ $editingId === null ? 'Aggiungi ripetizione' : 'Salva modifiche' }}
                </flux:button>
                @if ($editingId !== null)
                    <flux:button type="button" wire:click="cancelEdit">Annulla</flux:button>
                @endif
            </div>
        </form>
    </flux:card>

    <flux:card>
        <flux:heading level="2">Ripetizioni create ({{ $repetitions->count() }})</flux:heading>
        <div class="mt-4 space-y-3">
            @forelse ($repetitions as $repetition)
                @php($repetitionTeacher = $repetition->effectiveTeacher())
                @php($repetitionSecondaryTeacher = $repetition->effectiveSecondaryTeacher())
                <article wire:key="repetition-{{ $repetition->id }}" class="rounded-xl border border-zinc-200 p-4 dark:border-zinc-700">
                    <div class="flex flex-wrap items-start justify-between gap-4">
                        <div class="min-w-0 flex-1">
                            <flux:heading size="lg">
                                {{ filled($repetition->name) ? $repetition->name : ($repetition->repetition !== null ? 'Ripetizione '.$repetition->repetition : 'Ripetizione senza nome') }}
                            </flux:heading>
                            <dl class="mt-3 grid gap-x-6 gap-y-3 sm:grid-cols-2 lg:grid-cols-4">
                                <div>
                                    <dt class="text-sm text-zinc-500 dark:text-zinc-400">Numero</dt>
                                    <dd class="font-medium">{{ $repetition->repetition ?? 'Non specificato' }}</dd>
                                </div>
                                <div>
                                    <dt class="text-sm text-zinc-500 dark:text-zinc-400">Docente</dt>
                                    <dd class="font-medium">{{ $repetitionTeacher ? $repetitionTeacher->name.' '.$repetitionTeacher->surname : 'Non assegnato' }}</dd>
                                </div>
                                <div>
                                    <dt class="text-sm text-zinc-500 dark:text-zinc-400">Secondo docente</dt>
                                    <dd class="font-medium">{{ $repetitionSecondaryTeacher ? $repetitionSecondaryTeacher->name.' '.$repetitionSecondaryTeacher->surname : 'Non assegnato' }}</dd>
                                </div>
                                <div>
                                    <dt class="text-sm text-zinc-500 dark:text-zinc-400">Studenti</dt>
                                    <dd class="font-medium">{{ $repetition->students_count }} / {{ $repetition->max_students }}</dd>
                                </div>
                            </dl>
                        </div>
                        <div class="flex flex-wrap gap-2">
                            <flux:button :href="route($routePrefix.'.repetitions.students', [$activity, $repetition])" wire:navigate size="sm" icon="user-group">Gestisci studenti</flux:button>
                            <flux:button :href="route($routePrefix.'.repetitions.schedule', [$activity, $repetition])" wire:navigate size="sm" icon="calendar-days">Gestisci orario</flux:button>
                            <flux:button type="button" size="sm" wire:click="edit({{ $repetition->id }})">Modifica</flux:button>
                            <flux:button type="button" size="sm" variant="danger" wire:click="delete({{ $repetition->id }})" wire:confirm="Eliminare questa ripetizione? Non sarà possibile eliminarla se ha studenti o slot collegati.">Elimina</flux:button>
                        </div>
                    </div>
                    <div class="mt-4 flex flex-wrap items-center gap-2 border-t border-zinc-200 pt-3 dark:border-zinc-700">
                        <span class="text-sm font-medium">Orario</span>
                        @forelse ($repetition->repetitionSlots->sortBy(fn ($assignment) => sprintf('%d-%s', $assignment->scheduleSlot->day_of_week, $assignment->scheduleSlot->start_time)) as $assignment)
                            <flux:badge size="sm" wire:key="repetition-slot-{{ $assignment->id }}">{{ $assignment->scheduleSlot->dayName() }} · {{ $assignment->scheduleSlot->timeRange() }}</flux:badge>
                        @empty
                            <span class="text-sm text-zinc-500 dark:text-zinc-400">Non assegnato</span>
                        @endforelse
                    </div>
                </article>
            @empty
                <flux:text>Nessuna ripetizione creata per questo {{ $singularLabel }}.</flux:text>
            @endforelse
        </div>
    </flux:card>
</div>