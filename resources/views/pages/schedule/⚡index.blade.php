<?php

use App\Enums\ActivityType;
use App\Models\ActivityRepetition;
use App\Models\ActivityRepetitionSlot;
use App\Models\Classroom;
use App\Models\ScheduleSlot;
use App\Models\User;
use App\Services\SettingsService;
use Illuminate\Database\Eloquent\Builder;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Component;

new class extends Component
{
    public string $view = 'teachers';

    public ?int $selectedId = null;

    public ?int $editorRepetitionId = null;

    public bool $showEditor = false;

    #[Locked]
    public ?int $editorSlotId = null;

    #[Locked]
    public ?int $editorAssignmentId = null;

    #[Locked]
    public int $editorVersion = 0;

    public function boot(): void
    {
        abort_unless(auth()->user()?->hasRole('admin'), 403);
    }

    public function updatedView(): void
    {
        $this->reset('selectedId');
        $this->closeEditor();
    }

    public function updatedSelectedId(): void
    {
        $this->closeEditor();
    }

    private function selectedResource(): User|Classroom|ActivityRepetition|null
    {
        if ($this->selectedId === null) {
            return null;
        }

        return match ($this->view) {
            'teachers' => User::query()->teachers()->find($this->selectedId),
            'classrooms' => Classroom::query()->find($this->selectedId),
            'repetitions' => ActivityRepetition::query()->whereHas('activity', fn (Builder $query) => $query->whereIn('activity_type', [ActivityType::REMEDIAL->value, ActivityType::ENRICHMENT->value]))->find($this->selectedId),
            default => null,
        };
    }

    private function assignments(): Builder
    {
        return ActivityRepetitionSlot::query()
            ->whereHas('activityRepetition.activity', fn (Builder $query) => $query->whereIn('activity_type', [ActivityType::REMEDIAL->value, ActivityType::ENRICHMENT->value]))
            ->when($this->view === 'teachers', function (Builder $query): void {
                $teacherId = $this->selectedId;
                $query->where(function (Builder $query) use ($teacherId): void {
                    $query->where('user_id', $teacherId)
                        ->orWhere('secondary_user_id', $teacherId)
                        ->orWhere(function (Builder $query) use ($teacherId): void {
                            $query->whereNull('user_id')->whereHas('activityRepetition', function (Builder $query) use ($teacherId): void {
                                $query->where('user_id', $teacherId)
                                    ->orWhere(function (Builder $query) use ($teacherId): void {
                                        $query->whereNull('user_id')->whereHas('activity', fn (Builder $query) => $query->where('user_id', $teacherId));
                                    });
                            });
                        })
                        ->orWhere(function (Builder $query) use ($teacherId): void {
                            $query->whereNull('secondary_user_id')->whereHas('activityRepetition', function (Builder $query) use ($teacherId): void {
                                $query->where('secondary_user_id', $teacherId)
                                    ->orWhere(function (Builder $query) use ($teacherId): void {
                                        $query->whereNull('secondary_user_id')->whereHas('activity', fn (Builder $query) => $query->where('secondary_user_id', $teacherId));
                                    });
                            });
                        });
                });
            })
            ->when($this->view === 'classrooms', fn (Builder $query) => $query->where('classroom_id', $this->selectedId))
            ->when($this->view === 'repetitions', fn (Builder $query) => $query->where('activity_repetition_id', $this->selectedId));
    }

    public function openSlot(int $slotId): void
    {
        $resource = $this->selectedResource();
        abort_unless($resource, 404);
        ScheduleSlot::query()->findOrFail($slotId);

        $this->editorSlotId = $slotId;
        $this->editorAssignmentId = null;
        $this->editorRepetitionId = $resource instanceof ActivityRepetition ? $resource->id : null;
        $this->editorVersion++;
        $this->showEditor = true;
    }

    public function openAssignment(int $assignmentId): void
    {
        abort_unless($this->selectedResource(), 404);
        $assignment = $this->assignments()->findOrFail($assignmentId);
        $this->editorSlotId = $assignment->schedule_slot_id;
        $this->editorAssignmentId = $assignment->id;
        $this->editorRepetitionId = $assignment->activity_repetition_id;
        $this->editorVersion++;
        $this->showEditor = true;
    }

    public function updatedShowEditor(): void
    {
        if (! $this->showEditor) {
            $this->closeEditor();
        }
    }

    #[On('schedule-updated')]
    public function closeEditor(): void
    {
        $this->reset('editorSlotId', 'editorAssignmentId', 'editorRepetitionId', 'showEditor');
        $this->editorVersion++;
    }

    public function with(): array
    {
        $resource = $this->selectedResource();
        $scheduleSlots = ScheduleSlot::query()->orderBy('slot_number')->orderBy('day_of_week')->get();
        $repetitions = ActivityRepetition::query()
            ->whereHas('activity', fn (Builder $query) => $query->whereIn('activity_type', [ActivityType::REMEDIAL->value, ActivityType::ENRICHMENT->value]))
            ->with(['activity.user', 'activity.secondaryUser', 'user', 'secondaryUser'])->get()
            ->sortBy(fn (ActivityRepetition $repetition) => mb_strtolower($repetition->activity->title))
            ->values();
        $editorRepetition = $this->editorSlotId !== null && $this->editorRepetitionId !== null
            ? $repetitions->firstWhere('id', $this->editorRepetitionId)
            : null;

        return [
            'teacherSchedulePublished' => app(SettingsService::class)->isPublished(SettingsService::TEACHER_SCHEDULE_PUBLISHED),
            'studentSchedulePublished' => app(SettingsService::class)->isPublished(SettingsService::STUDENT_SCHEDULE_PUBLISHED),
            'resource' => $resource,
            'teachers' => $this->view === 'teachers' ? User::query()->teachers()->orderBy('surname')->orderBy('name')->get() : collect(),
            'classrooms' => $this->view === 'classrooms' ? Classroom::query()->orderBy('description')->get()->sortBy(fn (Classroom $classroom) => mb_strtolower(filled($classroom->internal_id) ? $classroom->internal_id : $classroom->description)) : collect(),
            'repetitions' => $repetitions,
            'slotsByNumber' => $scheduleSlots->groupBy('slot_number'),
            'days' => ScheduleSlot::DAYS,
            'assignmentsBySlot' => $resource ? $this->assignments()->with(['activityRepetition.activity.user', 'activityRepetition.activity.secondaryUser', 'activityRepetition.user', 'activityRepetition.secondaryUser', 'user', 'secondaryUser', 'classroom'])->orderBy('id')->get()->groupBy('schedule_slot_id') : collect(),
            'editorRepetition' => $editorRepetition,
        ];
    }
};
?>

<div class="flex flex-col gap-6">
    <div>
        <flux:heading size="xl" level="1">Orario</flux:heading>
        <flux:subheading size="lg">Consulta e modifica la pianificazione per docente, aula o ripetizione.</flux:subheading>
    </div>

    @include('partials.publication-status', ['label' => 'Orario docenti', 'published' => $teacherSchedulePublished])
    @include('partials.publication-status', ['label' => 'Orario studenti', 'published' => $studentSchedulePublished])
    <flux:text size="sm">Le pagine orario per docenti e studenti saranno disponibili in futuro.</flux:text>

    <flux:card class="grid gap-4 md:grid-cols-2">
        <flux:select wire:model.live="view" label="Vista">
            <flux:select.option value="teachers">Docenti</flux:select.option>
            <flux:select.option value="classrooms">Aule</flux:select.option>
            <flux:select.option value="repetitions">Ripetizioni</flux:select.option>
        </flux:select>
        @if ($view === 'teachers')
            <flux:select wire:model.live="selectedId" label="Docente" wire:key="select-teacher">
                <flux:select.option value="">Seleziona un docente</flux:select.option>
                @foreach ($teachers as $teacher)
                    <flux:select.option :value="$teacher->id" wire:key="teacher-{{ $teacher->id }}">{{ $teacher->surname }} {{ $teacher->name }}</flux:select.option>
                @endforeach
            </flux:select>
        @elseif ($view === 'classrooms')
            <flux:select wire:model.live="selectedId" label="Aula" wire:key="select-classroom">
                <flux:select.option value="">Seleziona un'aula</flux:select.option>
                @foreach ($classrooms as $classroom)
                    <flux:select.option :value="$classroom->id" wire:key="classroom-{{ $classroom->id }}">{{ $classroom->description }}{{ filled($classroom->internal_id) ? ' ('.$classroom->internal_id.')' : '' }}</flux:select.option>
                @endforeach
            </flux:select>
        @elseif ($view === 'repetitions')
            <flux:select wire:model.live="selectedId" label="Ripetizione" wire:key="select-repetition">
                <flux:select.option value="">Seleziona una ripetizione</flux:select.option>
                @foreach ($repetitions as $repetition)
                    <flux:select.option :value="$repetition->id" wire:key="repetition-{{ $repetition->id }}">{{ $repetition->activity->title }} · {{ $repetition->activity->activity_type->label() }} · {{ $repetition->name ?: ($repetition->repetition !== null ? 'Ripetizione '.$repetition->repetition : 'Ripetizione senza nome') }}</flux:select.option>
                @endforeach
            </flux:select>
        @endif
    </flux:card>

    @if (! $resource)
        <flux:text>Seleziona un elemento per visualizzare l'orario.</flux:text>
    @elseif ($slotsByNumber->isEmpty())
        <flux:text>Nessuno slot disponibile. <flux:link :href="route('settings.admin.slots')" wire:navigate>Configura gli slot</flux:link>.</flux:text>
    @else
        <div class="overflow-x-auto">
            <table class="w-full min-w-[960px] border-collapse text-left text-sm">
                <thead>
                    <tr>
                        <th scope="col" class="border border-zinc-200 p-3 dark:border-zinc-700">Slot</th>
                        @foreach ($days as $day => $dayName)
                            <th scope="col" class="border border-zinc-200 p-3 dark:border-zinc-700">{{ $dayName }}</th>
                        @endforeach
                    </tr>
                </thead>
                <tbody>
                    @foreach ($slotsByNumber as $number => $daySlots)
                        <tr wire:key="row-{{ $number }}">
                            <th scope="row" class="border border-zinc-200 p-3 align-top dark:border-zinc-700">Slot {{ $number }}</th>
                            @foreach ($days as $day => $dayName)
                                @php($slot = $daySlots->firstWhere('day_of_week', $day))
                                <td wire:key="cell-{{ $number }}-{{ $day }}" class="border border-zinc-200 p-3 align-top dark:border-zinc-700">
                                    @if ($slot)
                                        <div class="flex flex-col gap-2">
                                            <flux:text>{{ $slot->timeRange() }}</flux:text>
                                            @foreach ($assignmentsBySlot->get($slot->id, collect()) as $assignment)
                                                @php($primaryTeacher = $assignment->effectiveTeacher())
                                                @php($secondaryTeacher = $assignment->effectiveSecondaryTeacher())
                                                <button type="button" wire:key="assignment-{{ $assignment->id }}" wire:click="openAssignment({{ $assignment->id }})" class="rounded border border-violet-300 p-2 text-left hover:bg-violet-50 dark:border-violet-700 dark:hover:bg-violet-950">
                                                    <span class="block font-medium">{{ $assignment->activityRepetition->activity->title }}</span>
                                                    <span class="block">{{ $assignment->activityRepetition->name ?: ($assignment->activityRepetition->repetition !== null ? 'Ripetizione '.$assignment->activityRepetition->repetition : 'Ripetizione senza nome') }}</span>
                                                    <span class="block">Docenti: {{ $primaryTeacher ? $primaryTeacher->surname.' '.$primaryTeacher->name : 'Non assegnato' }} · {{ $secondaryTeacher ? $secondaryTeacher->surname.' '.$secondaryTeacher->name : 'Nessun secondo docente' }}</span>
                                                    <span class="block">Aula: {{ $assignment->classroom?->description ?? 'Non assegnata' }}{{ filled($assignment->classroom?->internal_id) ? ' ('.$assignment->classroom->internal_id.')' : '' }}</span>
                                                    @if ($assignment->registered_at)<span class="block">Registro chiuso</span>@endif
                                                </button>
                                            @endforeach
                                            <flux:button type="button" size="sm" icon="plus" wire:click="openSlot({{ $slot->id }})" :aria-label="'Assegna ripetizione: '.$dayName.' '.$slot->timeRange()">Assegna</flux:button>
                                        </div>
                                    @else
                                        <span class="text-zinc-500">—</span>
                                    @endif
                                </td>
                            @endforeach
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif

    <flux:modal wire:model.self="showEditor" class="max-w-3xl">
    @if ($resource && $editorSlotId !== null)
        <div class="space-y-4">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <flux:heading level="2">{{ $editorAssignmentId === null ? 'Nuova assegnazione' : 'Modifica assegnazione' }}</flux:heading>
                <flux:button type="button" wire:click="closeEditor">Chiudi</flux:button>
            </div>
            @if ($editorAssignmentId === null && $view !== 'repetitions')
                <flux:select wire:model.live="editorRepetitionId" label="Ripetizione">
                    <flux:select.option value="">Seleziona una ripetizione</flux:select.option>
                    @foreach ($repetitions as $repetition)
                        <flux:select.option :value="$repetition->id" wire:key="editor-repetition-{{ $repetition->id }}">{{ $repetition->activity->title }} · {{ $repetition->activity->activity_type->label() }} · {{ $repetition->name ?: ($repetition->repetition !== null ? 'Ripetizione '.$repetition->repetition : 'Ripetizione senza nome') }}</flux:select.option>
                    @endforeach
                </flux:select>
            @endif
            @if ($editorRepetition)
                <livewire:pages::activities.repetition-schedule
                    :activity-type="$editorRepetition->activity->activity_type"
                    :activity="$editorRepetition->activity"
                    :repetition="$editorRepetition"
                    :embedded="true"
                    :initial-slot-id="$editorSlotId"
                    :initial-assignment-id="$editorAssignmentId"
                    :initial-classroom-id="$view === 'classrooms' ? $selectedId : null"
                    :initial-teacher-id="$view === 'teachers' && $editorRepetition->effectiveTeacher()?->id !== $selectedId && $editorRepetition->effectiveSecondaryTeacher()?->id !== $selectedId ? $selectedId : null"
                    :key="'board-editor-'.$editorVersion.'-'.$editorRepetition->id"
                />
            @elseif ($editorRepetitionId !== null)
                <flux:text>Ripetizione non disponibile.</flux:text>
            @endif
        </div>
    @endif
    </flux:modal>
</div>