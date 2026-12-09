<?php

use App\Enums\ActivityType;
use App\Models\ActivityRepetition;
use App\Models\ActivityRepetitionSlot;
use App\Models\Classroom;
use App\Models\ScheduleSlot;
use App\Models\User;
use App\Services\ActivityAssignmentService;
use App\Services\SettingsService;
use Flux\Flux;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Component;

new class extends Component
{
    public string $view = 'summary';

    public ?int $selectedId = null;

    public string $repetitionSearch = '';

    public bool $filteringRepetitions = false;

    public bool $showDetails = false;

    #[Locked]
    public ?int $detailsSlotId = null;

    public string $detailsSearch = '';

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
        $this->reset('selectedId', 'repetitionSearch', 'filteringRepetitions');
        $this->closeEditor();
        $this->closeDetails();
    }

    public function updatedSelectedId(): void
    {
        $this->closeEditor();
    }

    public function updatedRepetitionSearch(): void
    {
        $this->filteringRepetitions = true;
        $this->selectedId = null;
        $this->closeEditor();
    }

    public function selectRepetition(int $repetitionId): void
    {
        abort_unless($this->view === 'repetitions', 404);
        $repetition = ActivityRepetition::query()
            ->whereHas('activity', fn (Builder $query) => $query->whereIn('activity_type', [ActivityType::REMEDIAL->value, ActivityType::ENRICHMENT->value]))
            ->with('activity')->findOrFail($repetitionId);
        $this->selectedId = $repetition->id;
        $this->repetitionSearch = $this->repetitionLabel($repetition);
        $this->filteringRepetitions = false;
        $this->closeEditor();
    }

    public function restoreRepetitionSearch(): void
    {
        $resource = $this->selectedResource();
        $this->repetitionSearch = $resource instanceof ActivityRepetition ? $this->repetitionLabel($resource->load('activity')) : '';
        $this->filteringRepetitions = false;
    }

    private function repetitionLabel(ActivityRepetition $repetition): string
    {
        return implode(' · ', array_filter([
            $repetition->activity->title,
            $repetition->activity->activity_type->label(),
            $repetition->repetition !== null ? 'Ripetizione '.$repetition->repetition : null,
            filled($repetition->name) ? $repetition->name : null,
        ], fn ($part) => $part !== null));
    }

    private function selectedResource(): User|Classroom|ActivityRepetition|null
    {
        if ($this->selectedId === null) {
            return null;
        }

        return match ($this->view) {
            'teachers' => User::query()->teachers()->find($this->selectedId),
            'students' => User::query()->where(fn (Builder $query) => $query->role('student')->orWhereHas('studentProfile'))->find($this->selectedId),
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
                abort_if($this->selectedId === null, 404);
                $query->forTeacher($this->selectedId);
            })
            ->when($this->view === 'students', fn (Builder $query) => $query->whereHas('activityRepetition.students', fn (Builder $query) => $query->where('users.id', $this->selectedId)))
            ->when($this->view === 'classrooms', fn (Builder $query) => $query->where('classroom_id', $this->selectedId))
            ->when($this->view === 'repetitions', fn (Builder $query) => $query->where('activity_repetition_id', $this->selectedId));
    }

    public function openSlot(int $slotId): void
    {
        $resource = $this->selectedResource();
        abort_unless($this->view === 'summary' || $resource, 404);
        ScheduleSlot::query()->findOrFail($slotId);

        $this->closeDetails();
        $this->editorSlotId = $slotId;
        $this->editorAssignmentId = null;
        $this->editorRepetitionId = $resource instanceof ActivityRepetition ? $resource->id : null;
        $this->editorVersion++;
        $this->showEditor = true;
    }

    public function openAssignment(int $assignmentId): void
    {
        abort_if($this->view === 'students', 404);
        abort_unless($this->view === 'summary' ? $this->showDetails && $this->detailsSlotId !== null : $this->selectedResource(), 404);
        $assignment = $this->assignments()
            ->when($this->view === 'summary', fn (Builder $query) => $query->where('schedule_slot_id', $this->detailsSlotId))
            ->findOrFail($assignmentId);
        $this->closeDetails();
        $this->editorSlotId = $assignment->schedule_slot_id;
        $this->editorAssignmentId = $assignment->id;
        $this->editorRepetitionId = $assignment->activity_repetition_id;
        $this->editorVersion++;
        $this->showEditor = true;
    }

    public function assignStudent(int $repetitionId): void
    {
        abort_unless($this->view === 'students' && $this->showEditor && $this->selectedId !== null && $this->editorSlotId !== null && $this->selectedResource(), 404);
        $this->resetValidation('selection');
        app(ActivityAssignmentService::class)->assignFromSchedule($this->selectedId, $repetitionId, $this->editorSlotId);
        $this->closeEditor();
        Flux::toast(text: 'Studente assegnato alla ripetizione.', variant: 'success');
    }

    public function openDetails(int $slotId): void
    {
        abort_unless($this->view === 'summary', 404);
        ScheduleSlot::query()->findOrFail($slotId);

        $this->closeEditor();
        $this->detailsSlotId = $slotId;
        $this->detailsSearch = '';
        $this->showDetails = true;
    }

    public function updatedShowDetails(): void
    {
        if (! $this->showDetails) {
            $this->closeDetails();
        }
    }

    public function closeDetails(): void
    {
        $this->reset('showDetails', 'detailsSlotId', 'detailsSearch');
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
        $this->resetValidation('selection');
        $this->editorVersion++;
    }

    public function with(): array
    {
        $resource = $this->selectedResource();
        $scheduleSlots = ScheduleSlot::query()->orderBy('slot_number')->orderBy('day_of_week')->get();
        $repetitions = $this->editorSlotId !== null && $this->view !== 'students'
            ? ActivityRepetition::query()
                ->whereHas('activity', fn (Builder $query) => $query->whereIn('activity_type', [ActivityType::REMEDIAL->value, ActivityType::ENRICHMENT->value]))
                ->with(['activity.user', 'activity.secondaryUser', 'user', 'secondaryUser'])->get()
                ->sortBy(fn (ActivityRepetition $repetition) => mb_strtolower($repetition->activity->title))
                ->values()
            : collect();
        $repetitionOptions = $this->view === 'repetitions'
            ? ActivityRepetition::query()
                ->join('activities', 'activities.id', '=', 'activity_repetitions.activity_id')
                ->whereIn('activities.activity_type', [ActivityType::REMEDIAL->value, ActivityType::ENRICHMENT->value])
                ->when($this->filteringRepetitions && trim($this->repetitionSearch) !== '', fn (Builder $query) => $query->whereLike('activities.title', '%'.trim($this->repetitionSearch).'%'))
                ->with('activity')->orderBy('activities.title')->orderBy('activity_repetitions.id')
                ->limit(30)->get(['activity_repetitions.*'])
                ->map(fn (ActivityRepetition $repetition) => ['id' => $repetition->id, 'label' => $this->repetitionLabel($repetition)])
            : collect();
        $studentRepetitions = $this->view === 'students' && $resource && $this->showEditor && $this->editorSlotId !== null
            ? ActivityRepetition::query()
                ->whereHas('activity', fn (Builder $query) => $query->whereIn('activity_type', [ActivityType::REMEDIAL->value, ActivityType::ENRICHMENT->value]))
                ->whereHas('repetitionSlots', fn (Builder $query) => $query->where('schedule_slot_id', $this->editorSlotId))
                ->with(['activity', 'repetitionSlots.scheduleSlot'])->withCount('students')->get()
                ->sortBy(fn (ActivityRepetition $repetition) => mb_strtolower($repetition->activity->title))
            : collect();
        $editorRepetition = $this->editorSlotId !== null && $this->editorRepetitionId !== null
            ? $repetitions->firstWhere('id', $this->editorRepetitionId)
            : null;
        $assignmentsBySlot = $this->view === 'summary' || $resource
            ? $this->assignments()
                ->with(['activityRepetition.activity.user', 'activityRepetition.activity.secondaryUser', 'activityRepetition.user', 'activityRepetition.secondaryUser', 'user', 'secondaryUser', 'classroom'])
                ->when($this->view === 'summary', fn (Builder $query) => $query->with(['activityRepetition' => fn (BelongsTo $relation) => $relation->withCount('students')]))
                ->orderBy('id')->get()->groupBy('schedule_slot_id')
            : collect();
        $studentCount = 0;
        $assignedStudentsBySlot = collect();
        if ($this->view === 'summary' && $scheduleSlots->isNotEmpty()) {
            $studentCount = User::query()->role('student')->count();
            $assignedStudentsBySlot = User::query()->role('student')
                ->join('activity_repetition_student', 'activity_repetition_student.user_id', '=', 'users.id')
                ->join('activity_repetitions', 'activity_repetitions.id', '=', 'activity_repetition_student.activity_repetition_id')
                ->join('activities', 'activities.id', '=', 'activity_repetitions.activity_id')
                ->join('activity_repetition_slots', 'activity_repetition_slots.activity_repetition_id', '=', 'activity_repetitions.id')
                ->whereIn('activities.activity_type', [ActivityType::REMEDIAL->value, ActivityType::ENRICHMENT->value])
                ->select('activity_repetition_slots.schedule_slot_id')
                ->selectRaw('count(distinct users.id) as assigned_count')
                ->groupBy('activity_repetition_slots.schedule_slot_id')
                ->pluck('assigned_count', 'activity_repetition_slots.schedule_slot_id');
        }
        $detailsSlot = $this->showDetails ? $scheduleSlots->firstWhere('id', $this->detailsSlotId) : null;
        $detailsAssignments = $detailsSlot ? $assignmentsBySlot->get($detailsSlot->id, collect()) : collect();
        $search = mb_strtolower(trim($this->detailsSearch));
        if ($search !== '') {
            $detailsAssignments = $detailsAssignments->filter(function (ActivityRepetitionSlot $assignment) use ($search): bool {
                $primaryTeacher = $assignment->effectiveTeacher();
                $secondaryTeacher = $assignment->effectiveSecondaryTeacher();

                return str_contains(mb_strtolower(implode(' ', array_filter([
                    $assignment->activityRepetition->activity->title,
                    $assignment->activityRepetition->name,
                    $assignment->activityRepetition->repetition !== null ? 'Ripetizione '.$assignment->activityRepetition->repetition : null,
                    $primaryTeacher ? $primaryTeacher->surname.' '.$primaryTeacher->name : null,
                    $secondaryTeacher ? $secondaryTeacher->surname.' '.$secondaryTeacher->name : null,
                    $assignment->classroom?->description,
                    $assignment->classroom?->internal_id,
                ]))), $search);
            });
        }

        return [
            'teacherSchedulePublished' => app(SettingsService::class)->isPublished(SettingsService::TEACHER_SCHEDULE_PUBLISHED),
            'studentSchedulePublished' => app(SettingsService::class)->isPublished(SettingsService::STUDENT_SCHEDULE_PUBLISHED),
            'resource' => $resource,
            'classrooms' => $this->view === 'classrooms' ? Classroom::query()->orderBy('description')->get()->sortBy(fn (Classroom $classroom) => mb_strtolower(filled($classroom->internal_id) ? $classroom->internal_id : $classroom->description)) : collect(),
            'repetitions' => $repetitions,
            'repetitionOptions' => $repetitionOptions,
            'slotsByNumber' => $scheduleSlots->groupBy('slot_number'),
            'days' => $scheduleSlots->contains('day_of_week', 6) ? ScheduleSlot::DAYS : array_diff_key(ScheduleSlot::DAYS, [6 => true]),
            'assignmentsBySlot' => $assignmentsBySlot,
            'requestedSlots' => $this->view === 'students' && $resource
                ? app(ActivityAssignmentService::class)->pendingRequests()->where('activity_assignment_requests.user_id', $resource->id)->pluck('activity_assignment_requests.schedule_slot_id')->all()
                : [],
            'studentCount' => $studentCount,
            'assignedStudentsBySlot' => $assignedStudentsBySlot,
            'detailsSlot' => $detailsSlot,
            'detailsAssignments' => $detailsAssignments,
            'editorRepetition' => $editorRepetition,
            'studentRepetitions' => $studentRepetitions,
        ];
    }
};
?>

<div class="flex flex-col gap-6">
    <div>
        <flux:heading size="xl" level="1">Orario</flux:heading>
        <flux:subheading size="lg">Consulta e modifica la pianificazione generale o per docente, studente, aula o ripetizione.</flux:subheading>
    </div>

    @include('partials.publication-status', ['label' => 'Orario docenti', 'published' => $teacherSchedulePublished])
    @include('partials.publication-status', ['label' => 'Orario studenti', 'published' => $studentSchedulePublished])

    <flux:card class="grid gap-4 md:grid-cols-2">
        <flux:select wire:model.live="view" label="Vista">
            <flux:select.option value="summary">Riepilogo</flux:select.option>
            <flux:select.option value="teachers">Docenti</flux:select.option>
            <flux:select.option value="students">Studenti</flux:select.option>
            <flux:select.option value="classrooms">Aule</flux:select.option>
            <flux:select.option value="repetitions">Ripetizioni</flux:select.option>
        </flux:select>
        @if ($view === 'teachers')
            <livewire:user-search-select wire:model.live="selectedId" label="Docente" placeholder="Cerca per nome o cognome" :teachers-only="true" :key="'schedule-select-teacher'" />
        @elseif ($view === 'students')
            <livewire:user-search-select wire:model.live="selectedId" label="Studente" placeholder="Cerca per nome o cognome" :students-only="true" :key="'schedule-select-student'" />
        @elseif ($view === 'classrooms')
            <flux:select wire:model.live="selectedId" label="Aula" wire:key="select-classroom">
                <flux:select.option value="">Seleziona un'aula</flux:select.option>
                @foreach ($classrooms as $classroom)
                    <flux:select.option :value="$classroom->id" wire:key="classroom-{{ $classroom->id }}">{{ $classroom->description }}{{ filled($classroom->internal_id) ? ' ('.$classroom->internal_id.')' : '' }}</flux:select.option>
                @endforeach
            </flux:select>
        @elseif ($view === 'repetitions')
            <flux:field
                class="relative"
                x-data="{ open: false }"
                x-on:click.outside="if (open) { open = false; $wire.restoreRepetitionSearch(); }"
                x-on:keydown.escape="if (open) { open = false; $wire.restoreRepetitionSearch(); }"
                wire:key="select-repetition"
            >
                <flux:label>Ripetizione</flux:label>
                <flux:input type="text" autocomplete="off" placeholder="Cerca per titolo dell'attività" wire:model.live.debounce.250ms="repetitionSearch" x-on:focus="open = true" x-on:click="open = true" />
                <ul x-show="open" x-cloak class="absolute z-10 top-full mt-1 w-full max-h-60 overflow-y-auto rounded-lg border border-zinc-200 bg-white shadow-lg dark:border-zinc-700 dark:bg-zinc-800">
                    @forelse ($repetitionOptions as $option)
                        <li wire:key="repetition-option-{{ $option['id'] }}">
                            <button type="button" wire:click="selectRepetition({{ $option['id'] }})" x-on:click="open = false" class="w-full px-3 py-2 text-left text-sm hover:bg-zinc-100 dark:hover:bg-zinc-700">{{ $option['label'] }}</button>
                        </li>
                    @empty
                        <li class="px-3 py-2 text-sm text-zinc-500">Nessuna ripetizione trovata</li>
                    @endforelse
                </ul>
            </flux:field>
        @endif
    </flux:card>

    @if ($view !== 'summary' && ! $resource)
        <flux:text>Seleziona un elemento per visualizzare l'orario.</flux:text>
    @elseif ($slotsByNumber->isEmpty())
        <flux:text>Nessuno slot disponibile. <flux:link :href="route('settings.admin.slots')" wire:navigate>Configura gli slot</flux:link>.</flux:text>
    @else
        <div class="overflow-x-auto rounded-xl border border-zinc-200 bg-white shadow-sm dark:border-zinc-700 dark:bg-zinc-900">
            <table class="w-full min-w-[960px] table-fixed border-collapse text-left text-sm">
                <thead class="bg-zinc-50 dark:bg-zinc-800">
                    <tr>
                        <th scope="col" class="w-24 border-b border-zinc-200 px-4 py-4 dark:border-zinc-700"><span class="sr-only">Slot</span></th>
                        @foreach ($days as $day => $dayName)
                            <th scope="col" class="border-b border-l border-zinc-200 px-4 py-4 text-center font-semibold text-zinc-900 dark:border-zinc-700 dark:text-zinc-100">{{ $dayName }}</th>
                        @endforeach
                    </tr>
                </thead>
                <tbody class="divide-y divide-zinc-200 dark:divide-zinc-700">
                    @foreach ($slotsByNumber as $number => $daySlots)
                        <tr wire:key="row-{{ $number }}">
                            <th scope="row" class="bg-zinc-50/70 px-4 py-4 text-center align-top dark:bg-zinc-800/50">
                                <span class="inline-flex rounded-lg bg-white px-2.5 py-1 text-xs font-semibold text-zinc-700 ring-1 ring-zinc-200 dark:bg-zinc-800 dark:text-zinc-200 dark:ring-zinc-700">Slot {{ $number }}</span>
                            </th>
                            @foreach ($days as $day => $dayName)
                                @php($slot = $daySlots->firstWhere('day_of_week', $day))
                                <td wire:key="cell-{{ $number }}-{{ $day }}" class="border-l border-zinc-200 p-3 align-top dark:border-zinc-700">
                                    @if ($slot)
                                        <div class="flex flex-col items-center gap-3">
                                            <span class="inline-flex rounded-md bg-zinc-100 px-2 py-1 text-xs font-medium text-zinc-600 tabular-nums dark:bg-zinc-800 dark:text-zinc-300">{{ $slot->timeRange() }}</span>
                                            @if ($view === 'summary')
                                                @php($slotAssignments = $assignmentsBySlot->get($slot->id, collect()))
                                                @php($incompleteCount = $slotAssignments->filter(fn ($assignment) => ! $assignment->classroom_id || (! $assignment->effectiveTeacher() && ! $assignment->effectiveSecondaryTeacher()))->count())
                                                @php($enrichmentAssignments = $slotAssignments->filter(fn ($assignment) => $assignment->activityRepetition->activity->activity_type === ActivityType::ENRICHMENT))
                                                @php($remedialAssignments = $slotAssignments->filter(fn ($assignment) => $assignment->activityRepetition->activity->activity_type === ActivityType::REMEDIAL))
                                                @php($unassignedStudentCount = $studentCount - $assignedStudentsBySlot->get($slot->id, 0))
                                                <div class="text-center text-xs text-zinc-600 dark:text-zinc-300">
                                                    <div class="font-semibold text-zinc-900 dark:text-zinc-100">{{ $enrichmentAssignments->count() }} potenziamento ({{ $enrichmentAssignments->sum(fn ($assignment) => $assignment->activityRepetition->students_count) }}/{{ $enrichmentAssignments->sum(fn ($assignment) => $assignment->activityRepetition->max_students) }})</div>
                                                    <div class="font-semibold text-zinc-900 dark:text-zinc-100">{{ $remedialAssignments->count() }} rinforzo ({{ $remedialAssignments->sum(fn ($assignment) => $assignment->activityRepetition->students_count) }}/{{ $remedialAssignments->sum(fn ($assignment) => $assignment->activityRepetition->max_students) }})</div>
                                                    <div>{{ $enrichmentAssignments->sum(fn ($assignment) => max(0, $assignment->activityRepetition->max_students - $assignment->activityRepetition->students_count)) }} posti selezionabili</div>
                                                    @if ($incompleteCount)
                                                        <div class="mt-1 font-semibold text-amber-700 dark:text-amber-400">{{ $incompleteCount }} {{ $incompleteCount === 1 ? 'assegnazione incompleta' : 'assegnazioni incomplete' }}</div>
                                                    @endif
                                                    <div class="mt-1">{{ $unassignedStudentCount }} {{ $unassignedStudentCount === 1 ? 'studente' : 'studenti' }} da allocare</div>
                                                </div>
                                                <flux:button type="button" size="sm" wire:click="openDetails({{ $slot->id }})" :aria-label="'Dettagli: '.$dayName.' '.$slot->timeRange()">Dettagli</flux:button>
                                            @else
                                                @foreach ($assignmentsBySlot->get($slot->id, collect()) as $assignment)
                                                    @php($primaryTeacher = $assignment->effectiveTeacher())
                                                    @php($secondaryTeacher = $assignment->effectiveSecondaryTeacher())
                                                    @if ($view === 'students')
                                                        <div wire:key="assignment-{{ $assignment->id }}" class="flex w-full flex-col gap-1 rounded-lg border border-violet-200 bg-violet-50/70 p-3 text-left text-xs leading-relaxed text-zinc-600 shadow-sm dark:border-violet-800 dark:bg-violet-950/30 dark:text-zinc-300">
                                                    @else
                                                        <button type="button" wire:key="assignment-{{ $assignment->id }}" wire:click="openAssignment({{ $assignment->id }})" class="flex w-full flex-col gap-1 rounded-lg border border-violet-200 bg-violet-50/70 p-3 text-left text-xs leading-relaxed text-zinc-600 shadow-sm transition hover:border-violet-400 hover:bg-violet-100 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-violet-600 dark:border-violet-800 dark:bg-violet-950/30 dark:text-zinc-300 dark:hover:border-violet-600 dark:hover:bg-violet-950/60">
                                                    @endif
                                                        <span class="text-sm font-semibold text-violet-950 dark:text-violet-100">{{ $assignment->activityRepetition->activity->title }}</span>
                                                        <span class="font-medium text-violet-700 dark:text-violet-300">{{ $assignment->activityRepetition->name ?: ($assignment->activityRepetition->repetition !== null ? 'Ripetizione '.$assignment->activityRepetition->repetition : 'Ripetizione senza nome') }}</span>
                                                        @if ($primaryTeacher || $secondaryTeacher)
                                                            <span>{{ $primaryTeacher ? $primaryTeacher->surname.' '.$primaryTeacher->name : '' }}{{ $primaryTeacher && $secondaryTeacher ? ' · ' : '' }}{{ $secondaryTeacher ? $secondaryTeacher->surname.' '.$secondaryTeacher->name : '' }}</span>
                                                        @endif
                                                        <span>{{ $assignment->classroom?->description ?? 'Aula non assegnata' }}{{ filled($assignment->classroom?->internal_id) ? ' ('.$assignment->classroom->internal_id.')' : '' }}</span>
                                                        @if ($assignment->registered_at)<span class="font-semibold text-violet-700 dark:text-violet-300">Registro chiuso</span>@endif
                                                    @if ($view === 'students')</div>@else</button>@endif
                                                @endforeach
                                                @if ($view === 'students' && in_array($slot->id, $requestedSlots))
                                                    <div class="flex w-full flex-col gap-1 rounded-lg border border-sky-200 bg-sky-50 p-3 text-center text-xs leading-relaxed shadow-sm dark:border-sky-800 dark:bg-sky-950/30">
                                                        <span class="text-sm font-semibold">In attesa di assegnazione</span>
                                                    </div>
                                                @endif
                                            @endif
                                            <flux:button type="button" size="sm" icon="plus" wire:click="openSlot({{ $slot->id }})" :aria-label="'Assegna ripetizione: '.$dayName.' '.$slot->timeRange()">Assegna</flux:button>
                                        </div>
                                    @else
                                        <span class="text-zinc-400 dark:text-zinc-600">—</span>
                                    @endif
                                </td>
                            @endforeach
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif

    <flux:modal wire:model.self="showDetails" flyout class="md:w-lg">
        @if ($detailsSlot)
            <div class="space-y-5">
                <div>
                    <flux:heading size="lg">Dettagli dello slot</flux:heading>
                    <flux:subheading>{{ $detailsSlot->dayName() }} · {{ $detailsSlot->timeRange() }}</flux:subheading>
                </div>
                <flux:input wire:model.live.debounce.300ms="detailsSearch" label="Cerca attività" placeholder="Attività, ripetizione, docente o aula" />
                <div class="space-y-3">
                    @forelse ($detailsAssignments as $assignment)
                        @php($primaryTeacher = $assignment->effectiveTeacher())
                        @php($secondaryTeacher = $assignment->effectiveSecondaryTeacher())
                        <button type="button" wire:key="detail-assignment-{{ $assignment->id }}" wire:click="openAssignment({{ $assignment->id }})" class="flex w-full flex-col gap-1 rounded-lg border border-violet-200 bg-violet-50/70 p-3 text-left text-sm text-zinc-600 shadow-sm transition hover:border-violet-400 hover:bg-violet-100 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-violet-600 dark:border-violet-800 dark:bg-violet-950/30 dark:text-zinc-300 dark:hover:border-violet-600 dark:hover:bg-violet-950/60">
                            <span class="font-semibold text-violet-950 dark:text-violet-100">{{ $assignment->activityRepetition->activity->title }}</span>
                            <span class="font-medium text-violet-700 dark:text-violet-300">{{ $assignment->activityRepetition->name ?: ($assignment->activityRepetition->repetition !== null ? 'Ripetizione '.$assignment->activityRepetition->repetition : 'Ripetizione senza nome') }}</span>
                            <span>{{ $primaryTeacher ? $primaryTeacher->surname.' '.$primaryTeacher->name : '' }}{{ $primaryTeacher && $secondaryTeacher ? ' · ' : '' }}{{ $secondaryTeacher ? $secondaryTeacher->surname.' '.$secondaryTeacher->name : '' }}{{ ! $primaryTeacher && ! $secondaryTeacher ? 'Docente non assegnato' : '' }}</span>
                            <span>{{ $assignment->classroom?->description ?? 'Aula non assegnata' }}{{ filled($assignment->classroom?->internal_id) ? ' ('.$assignment->classroom->internal_id.')' : '' }}</span>
                            <span>{{ $assignment->activityRepetition->max_students }} posti complessivi</span>
                            @if ($assignment->registered_at)<span class="font-semibold text-violet-700 dark:text-violet-300">Registro chiuso</span>@endif
                            <span class="font-semibold text-violet-700 dark:text-violet-300">Modifica assegnazione</span>
                        </button>
                    @empty
                        <flux:text>{{ $detailsSearch !== '' ? 'Nessuna attività trovata.' : 'Nessuna attività assegnata a questo slot.' }}</flux:text>
                    @endforelse
                </div>
            </div>
        @endif
    </flux:modal>

    <flux:modal wire:model.self="showEditor" class="max-w-3xl">
    @if (($resource || $view === 'summary') && $editorSlotId !== null)
        <div class="space-y-4">
            @if ($view === 'students')
                <flux:heading level="2">Assegna lo studente a una ripetizione</flux:heading>
                <flux:text>{{ $resource->surname }} {{ $resource->name }} · {{ $slotsByNumber->flatten()->firstWhere('id', $editorSlotId)?->dayName() }} · {{ $slotsByNumber->flatten()->firstWhere('id', $editorSlotId)?->timeRange() }}</flux:text>
                <flux:text>Puoi assegnare anche ripetizioni al completo. Le sovrapposizioni e le regole di assegnazione vengono controllate.</flux:text>
                <flux:error name="selection" />
                <div class="flex max-h-[60vh] flex-col gap-3 overflow-y-auto">
                    @forelse ($studentRepetitions as $repetition)
                        <div wire:key="student-repetition-{{ $repetition->id }}" class="flex flex-col gap-2 rounded-lg border p-3">
                            <strong>{{ $repetition->activity->title }} · {{ $repetition->activity->activity_type->label() }} · {{ $repetition->name ?: ($repetition->repetition !== null ? 'Ripetizione '.$repetition->repetition : 'Ripetizione senza nome') }}</strong>
                            <span>{{ $repetition->students_count }} / {{ $repetition->max_students }} posti</span>
                            <span>Comprende: @foreach ($repetition->repetitionSlots as $assignment){{ $assignment->scheduleSlot->dayName() }} {{ $assignment->scheduleSlot->timeRange() }}{{ $loop->last ? '' : ', ' }}@endforeach</span>
                            <flux:button size="sm" wire:click="assignStudent({{ $repetition->id }})" wire:loading.attr="disabled">Assegna</flux:button>
                        </div>
                    @empty
                        <flux:text>Nessuna ripetizione programmata per questo slot.</flux:text>
                    @endforelse
                </div>
            @else
            <div class="flex flex-wrap items-center gap-3 pr-10">
                <flux:heading level="2">{{ $editorAssignmentId === null ? 'Nuova assegnazione' : 'Modifica assegnazione' }}</flux:heading>
                @if ($editorAssignmentId !== null && $editorRepetition)
                    <flux:button
                        :href="route(($editorRepetition->activity->activity_type === ActivityType::REMEDIAL ? 'remedial-activities' : 'enrichment-activities').'.repetitions.students', [$editorRepetition->activity, $editorRepetition])"
                        wire:navigate
                        size="sm"
                        icon="user-group"
                    >Gestisci studenti</flux:button>
                @endif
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
            @endif
        </div>
    @endif
    </flux:modal>
</div>