<?php

use App\Enums\ActivityType;
use App\Enums\EnrollmentOrigin;
use App\Models\ActivityRepetition;
use App\Models\SchoolClass;
use App\Models\ScheduleSlot;
use App\Models\User;
use App\Services\ActivityAssignmentService;
use Flux\Flux;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\WithPagination;

new class extends Component
{
    use WithPagination;

    public string $search = '';

    public string $status = 'all';

    public string $day = '';

    public string $slotNumber = '';

    public string $classId = '';

    public array $selectedAssignments = [];

    public bool $selectAllFilteredAssignments = false;

    public bool $showAssignment = false;

    public bool $showBulkAssignment = false;

    public array $bulkRepetitions = [];

    #[Locked]
    public array $bulkErrors = [];

    #[Locked]
    public bool $bulkPreviewReady = false;

    #[Locked]
    public ?int $studentId = null;

    #[Locked]
    public ?int $slotId = null;

    public function boot(): void
    {
        abort_unless(auth()->user()?->hasRole('admin'), 403);
    }

    public function updatedSearch(): void
    {
        $this->resetAssignmentSelection();
        $this->resetPage();
    }

    public function updatedStatus(): void
    {
        if (! in_array($this->status, ['all', 'requested', 'unrequested'], true)) {
            $this->status = 'all';
            $this->resetAssignmentSelection();

            throw ValidationException::withMessages(['status' => 'Seleziona uno stato valido.']);
        }

        $this->resetAssignmentSelection();
        $this->resetPage();
    }

    public function updatedDay(): void
    {
        $this->resetAssignmentSelection();
        $this->resetPage();
    }

    public function updatedSlotNumber(): void
    {
        $this->resetAssignmentSelection();
        $this->resetPage();
    }

    public function updatedClassId(): void
    {
        $this->resetAssignmentSelection();
        $this->resetPage();
    }

    public function setStatus(string $status): void
    {
        if (! in_array($status, ['all', 'requested', 'unrequested'], true)) {
            throw ValidationException::withMessages(['status' => 'Seleziona uno stato valido.']);
        }

        $this->status = $status;
        $this->resetAssignmentSelection();
        $this->resetPage();
    }

    public function updatedSelectAllFilteredAssignments(): void
    {
        $this->bulkErrors = [];
        $this->bulkPreviewReady = false;
        $this->resetErrorBag('bulk');

        if ($this->selectAllFilteredAssignments) {
            $this->selectedAssignments = $this->filteredAssignmentRows()
                ->get(['user_id', 'slot_id'])
                ->map(fn (object $assignment) => $assignment->user_id.':'.$assignment->slot_id)
                ->all();

            return;
        }

        $this->selectedAssignments = [];
    }

    public function updatedSelectedAssignments(): void
    {
        $this->bulkErrors = [];
        $this->bulkPreviewReady = false;
        $this->resetErrorBag('bulk');

        $this->selectedAssignments = collect($this->selectedAssignments)
            ->filter(fn ($selection) => is_string($selection) && preg_match('/^\d+:\d+$/', $selection) === 1)
            ->unique()
            ->values()
            ->all();

        $filteredAssignmentCount = (clone $this->filteredAssignmentRows())->count();
        $this->selectAllFilteredAssignments = $filteredAssignmentCount > 0
            && $this->selectedAssignmentCount() === $filteredAssignmentCount;
    }

    public function updatedBulkRepetitions(): void
    {
        $this->bulkErrors = [];
        $this->bulkPreviewReady = false;
        $this->resetErrorBag('bulk');
    }

    public function openBulkAssignment(): void
    {
        $rows = $this->selectedAssignmentRows();
        $this->bulkRepetitions = $rows->pluck('slot_id')
            ->unique()
            ->mapWithKeys(fn (int $slotId) => [$slotId => ''])
            ->all();
        $this->bulkErrors = [];
        $this->bulkPreviewReady = false;
        $this->resetValidation();
        $this->showBulkAssignment = true;
    }

    public function previewBulkAssignment(): void
    {
        $this->bulkErrors = [];
        $this->bulkPreviewReady = false;
        $assignments = $this->bulkAssignmentsForSelectedRows();
        $this->bulkErrors = app(ActivityAssignmentService::class)->previewMany($assignments);
        $this->bulkPreviewReady = $this->bulkErrors === [];
        $this->resetErrorBag('bulk');

        if (! $this->bulkPreviewReady) {
            $this->addError('bulk', 'Correggi le righe non assegnabili prima di confermare.');
        }
    }

    public function confirmBulkAssignment(): void
    {
        if (! $this->bulkPreviewReady) {
            throw ValidationException::withMessages(['bulk' => 'Verifica le assegnazioni prima di confermare.']);
        }

        try {
            $assignments = $this->bulkAssignmentsForSelectedRows();
        } catch (ValidationException $exception) {
            $this->bulkPreviewReady = false;

            throw $exception;
        }

        try {
            app(ActivityAssignmentService::class)->assignMany($assignments);
        } catch (ValidationException $exception) {
            $this->bulkErrors = app(ActivityAssignmentService::class)->previewMany($assignments);
            $this->bulkPreviewReady = false;
            $this->addError('bulk', 'La situazione è cambiata dopo la verifica. Controlla gli errori e riprova.');

            return;
        }

        $assignmentCount = count($assignments);
        $this->showBulkAssignment = false;
        $this->bulkRepetitions = [];
        $this->bulkErrors = [];
        $this->bulkPreviewReady = false;
        $this->resetAssignmentSelection();
        $this->resetErrorBag('bulk');
        Flux::toast(text: $assignmentCount.' assegnazioni completate.', variant: 'success');
    }

    public function openAssignment(int $studentId, int $slotId): void
    {
        $student = User::query()->role('student')->findOrFail($studentId);
        $slot = ScheduleSlot::query()->where('slot_number', '!=', 3)->findOrFail($slotId);
        $service = app(ActivityAssignmentService::class);

        if ($service->slotIsOccupied($slot, $service->assignedRepetitions($student))) {
            throw ValidationException::withMessages(['selection' => 'Questo slot è già occupato.']);
        }

        $this->studentId = $student->id;
        $this->slotId = $slot->id;
        $this->resetValidation();
        $this->showAssignment = true;
    }

    public function assign(int $repetitionId): void
    {
        abort_unless($this->studentId !== null && $this->slotId !== null, 404);
        ScheduleSlot::query()->where('slot_number', '!=', 3)->findOrFail($this->slotId);

        app(ActivityAssignmentService::class)->assign(
            $this->studentId,
            $repetitionId,
            EnrollmentOrigin::STAFF,
            false,
            $this->slotId,
        );

        $this->showAssignment = false;
        $this->resetValidation();
        Flux::toast(text: 'Studente assegnato al corso.', variant: 'success');
    }

    public function with(): array
    {
        $assignmentRows = $this->assignmentRows();

        $statistics = DB::query()->fromSub(clone $assignmentRows, 'assignment_rows')
            ->selectRaw('COUNT(*) AS total')
            ->selectRaw('COALESCE(SUM(CASE WHEN is_requested = 1 THEN 1 ELSE 0 END), 0) AS request_count')
            ->selectRaw('COALESCE(SUM(CASE WHEN is_requested = 0 THEN 1 ELSE 0 END), 0) AS unrequested_count')
            ->selectRaw('COUNT(DISTINCT user_id) AS student_count')
            ->first();

        $filteredAssignments = $this->filteredAssignmentRows();
        $assignments = (clone $filteredAssignments)
            ->orderByDesc('is_requested')
            ->orderBy('requested_at')
            ->orderBy('surname')
            ->orderBy('name')
            ->orderBy('day_of_week')
            ->orderBy('slot_number')
            ->paginate(20);
        $selectedAssignmentCount = $this->selectedAssignmentCount();

        $days = ScheduleSlot::query()->where('slot_number', '!=', 3)
            ->distinct()->orderBy('day_of_week')->pluck('day_of_week')
            ->mapWithKeys(fn (int $day) => [$day => ScheduleSlot::DAYS[$day]]);
        $slotNumbers = ScheduleSlot::query()->where('slot_number', '!=', 3)
            ->distinct()->orderBy('slot_number')->pluck('slot_number');
        $classes = SchoolClass::query()
            ->whereHas('studentProfiles.user', fn (Builder $query) => $query->role('student'))
            ->orderBy('description')->get(['id', 'description']);

        $available = collect();
        $selectedStudent = null;
        $selectedSlot = null;
        $bulkGroups = $this->showBulkAssignment ? $this->bulkAssignmentGroups() : collect();
        $bulkSelectionComplete = $bulkGroups->isNotEmpty()
            && $bulkGroups->every(fn (array $group) => $group['selectedRepetition'] instanceof ActivityRepetition);

        if ($this->showAssignment && $this->studentId !== null && $this->slotId !== null) {
            $selectedStudent = User::query()->role('student')->findOrFail($this->studentId);
            $selectedSlot = ScheduleSlot::query()->where('slot_number', '!=', 3)->findOrFail($this->slotId);
            $service = app(ActivityAssignmentService::class);
            $assigned = $service->assignedRepetitions($selectedStudent);
            $available = ActivityRepetition::query()
                ->whereHas('activity', fn (Builder $query) => $query->where('activity_type', ActivityType::ENRICHMENT->value))
                ->whereHas('repetitionSlots', fn (Builder $query) => $query->where('schedule_slot_id', $selectedSlot->id))
                ->with(['activity', 'repetitionSlots.scheduleSlot'])
                ->withCount('students')
                ->orderBy('id')
                ->get()
                ->filter(fn (ActivityRepetition $repetition) => $service->isCompatible($repetition->activity, $selectedStudent)
                    && $service->conflictingSlots($repetition, $assigned) === []
                    && ! $assigned->contains('id', $repetition->id));
        }

        return compact(
            'assignments',
            'statistics',
            'days',
            'slotNumbers',
            'classes',
            'available',
            'selectedStudent',
            'selectedSlot',
            'selectedAssignmentCount',
            'bulkGroups',
            'bulkSelectionComplete',
        );
    }

    private function selectedAssignmentCount(): int
    {
        return collect($this->selectedAssignments)
            ->filter(fn ($selection) => is_string($selection) && preg_match('/^\d+:\d+$/', $selection) === 1)
            ->unique()
            ->count();
    }

    private function resetAssignmentSelection(): void
    {
        $this->selectedAssignments = [];
        $this->selectAllFilteredAssignments = false;
        $this->showBulkAssignment = false;
        $this->bulkRepetitions = [];
        $this->bulkErrors = [];
        $this->bulkPreviewReady = false;
    }

    /**
     * @return Collection<int, object>
     */
    private function selectedAssignmentRows(): Collection
    {
        $selectedKeys = collect($this->selectedAssignments)
            ->filter(fn ($selection) => is_string($selection) && preg_match('/^\d+:\d+$/', $selection) === 1)
            ->unique()
            ->values();

        if ($selectedKeys->isEmpty()) {
            throw ValidationException::withMessages(['bulk' => 'Seleziona almeno uno slot da assegnare.']);
        }

        $selectionLookup = array_fill_keys($selectedKeys->all(), true);
        $pairs = $selectedKeys->map(fn (string $selection) => array_map('intval', explode(':', $selection, 2)));
        $rows = $this->filteredAssignmentRows()
            ->whereIn('user_id', $pairs->pluck(0)->unique()->all())
            ->whereIn('slot_id', $pairs->pluck(1)->unique()->all())
            ->get()
            ->filter(fn (object $row) => isset($selectionLookup[$row->user_id.':'.$row->slot_id]))
            ->values();

        if ($rows->count() !== $selectedKeys->count()) {
            throw ValidationException::withMessages(['bulk' => 'Uno o più slot selezionati non sono più disponibili.']);
        }

        return $rows;
    }

    /**
     * @return list<array{user_id: int, repetition_id: int, slot_id: int}>
     */
    private function bulkAssignmentsForSelectedRows(): array
    {
        $rows = $this->selectedAssignmentRows();
        $assignments = [];

        foreach ($rows->groupBy('slot_id') as $slotId => $slotRows) {
            $repetitionId = $this->bulkRepetitions[$slotId] ?? '';

            if (! is_string($repetitionId) && ! is_int($repetitionId)) {
                throw ValidationException::withMessages(["bulkRepetitions.$slotId" => 'Scegli un corso valido per questo slot.']);
            }

            $repetitionId = (string) $repetitionId;
            if (! ctype_digit($repetitionId) || (int) $repetitionId < 1
                || ! ActivityRepetition::query()->whereKey((int) $repetitionId)
                    ->whereHas('activity', fn (Builder $query) => $query->where('activity_type', ActivityType::ENRICHMENT->value))
                    ->whereHas('repetitionSlots', fn (Builder $query) => $query->where('schedule_slot_id', (int) $slotId))
                    ->exists()) {
                throw ValidationException::withMessages(["bulkRepetitions.$slotId" => 'Scegli un corso valido per questo slot.']);
            }

            foreach ($slotRows as $row) {
                $assignments[] = [
                    'user_id' => (int) $row->user_id,
                    'repetition_id' => (int) $repetitionId,
                    'slot_id' => (int) $slotId,
                ];
            }
        }

        return $assignments;
    }

    /**
     * @return Collection<int, array{
     *     slot: ScheduleSlot,
     *     rows: Collection<int, object>,
     *     repetitions: Collection<int, ActivityRepetition>,
     *     selectedRepetition: ActivityRepetition|null,
     *     projectedCount: int|null
     * }>
     */
    private function bulkAssignmentGroups(): Collection
    {
        $rows = $this->selectedAssignmentRows();
        $slotIds = $rows->pluck('slot_id')->unique()->all();
        $slots = ScheduleSlot::query()->whereKey($slotIds)->get()->keyBy('id');
        $repetitions = ActivityRepetition::query()
            ->whereHas('activity', fn (Builder $query) => $query->where('activity_type', ActivityType::ENRICHMENT->value))
            ->whereHas('repetitionSlots', fn (Builder $query) => $query->whereIn('schedule_slot_id', $slotIds))
            ->with(['activity', 'repetitionSlots.scheduleSlot'])
            ->withCount('students')
            ->orderBy('id')
            ->get();

        $groups = $rows->groupBy('slot_id')->map(function (Collection $slotRows, int|string $slotId) use ($slots, $repetitions): array {
            $slotRepetitions = $repetitions->filter(fn (ActivityRepetition $repetition) => $repetition->repetitionSlots
                ->contains('schedule_slot_id', (int) $slotId))->values();
            $selectedRepetitionId = (int) ($this->bulkRepetitions[$slotId] ?? 0);
            $selectedRepetition = $slotRepetitions->firstWhere('id', $selectedRepetitionId);

            return [
                'slot' => $slots->get($slotId),
                'rows' => $slotRows,
                'repetitions' => $slotRepetitions,
                'selectedRepetition' => $selectedRepetition,
                'projectedCount' => null,
            ];
        });

        $projectedAdds = $groups
            ->filter(fn (array $group) => $group['selectedRepetition'] instanceof ActivityRepetition)
            ->groupBy(fn (array $group) => $group['selectedRepetition']->id)
            ->map(fn (Collection $selectedGroups) => $selectedGroups->sum(fn (array $group) => $group['rows']->count()));

        return $groups->map(function (array $group) use ($projectedAdds): array {
            if ($group['selectedRepetition'] instanceof ActivityRepetition) {
                $group['projectedCount'] = $group['selectedRepetition']->students_count
                    + $projectedAdds->get($group['selectedRepetition']->id, 0);
            }

            return $group;
        });
    }

    private function filteredAssignmentRows(): QueryBuilder
    {
        $filteredAssignments = DB::query()->fromSub($this->assignmentRows(), 'assignment_rows');

        if ($this->status === 'requested') {
            $filteredAssignments->where('is_requested', 1);
        } elseif ($this->status === 'unrequested') {
            $filteredAssignments->where('is_requested', 0);
        }

        $search = trim($this->search);
        if ($search !== '') {
            $filteredAssignments->where(fn (QueryBuilder $query) => $query
                ->whereLike('name', '%'.$search.'%')
                ->orWhereLike('surname', '%'.$search.'%'));
        }

        if ($this->day !== '') {
            $filteredAssignments->where('day_of_week', $this->day);
        }

        if ($this->slotNumber !== '') {
            $filteredAssignments->where('slot_number', $this->slotNumber);
        }

        if ($this->classId !== '') {
            $filteredAssignments->where('class_id', $this->classId);
        }

        return $filteredAssignments;
    }

    private function assignmentRows(): QueryBuilder
    {
        $requests = app(ActivityAssignmentService::class)->pendingRequests()
            ->join('users', 'users.id', '=', 'activity_assignment_requests.user_id')
            ->whereIn('activity_assignment_requests.user_id', User::query()->role('student')->select('users.id'))
            ->leftJoin('student_profiles', 'student_profiles.user_id', '=', 'users.id')
            ->leftJoin('school_classes', 'school_classes.id', '=', 'student_profiles.school_class_id')
            ->select([
                'users.id as user_id',
                'users.name',
                'users.surname',
                'student_profiles.school_class_id as class_id',
                'school_classes.description as class_description',
                'schedule_slots.id as slot_id',
                'schedule_slots.day_of_week',
                'schedule_slots.slot_number',
                'schedule_slots.start_time',
                'schedule_slots.end_time',
                'activity_assignment_requests.created_at as requested_at',
            ])
            ->selectRaw('1 AS is_requested');

        $unrequestedSlots = User::query()->role('student')
            ->crossJoin('schedule_slots')
            ->leftJoin('student_profiles', 'student_profiles.user_id', '=', 'users.id')
            ->leftJoin('school_classes', 'school_classes.id', '=', 'student_profiles.school_class_id')
            ->where('schedule_slots.slot_number', '!=', 3)
            ->whereNotExists(fn (QueryBuilder $query) => $query->selectRaw('1')->from('activity_repetition_student as enrollment')
                ->join('activity_repetition_slots as occupied', 'occupied.activity_repetition_id', '=', 'enrollment.activity_repetition_id')
                ->join('schedule_slots as occupied_slots', 'occupied_slots.id', '=', 'occupied.schedule_slot_id')
                ->whereColumn('enrollment.user_id', 'users.id')
                ->whereColumn('occupied_slots.day_of_week', 'schedule_slots.day_of_week')
                ->whereColumn('occupied_slots.start_time', '<', 'schedule_slots.end_time')
                ->whereColumn('schedule_slots.start_time', '<', 'occupied_slots.end_time'))
            ->whereNotExists(fn (QueryBuilder $query) => $query->selectRaw('1')->from('activity_assignment_requests')
                ->whereColumn('activity_assignment_requests.user_id', 'users.id')
                ->whereColumn('activity_assignment_requests.schedule_slot_id', 'schedule_slots.id'))
            ->select([
                'users.id as user_id',
                'users.name',
                'users.surname',
                'student_profiles.school_class_id as class_id',
                'school_classes.description as class_description',
                'schedule_slots.id as slot_id',
                'schedule_slots.day_of_week',
                'schedule_slots.slot_number',
                'schedule_slots.start_time',
                'schedule_slots.end_time',
            ])
            ->selectRaw('NULL AS requested_at')
            ->selectRaw('0 AS is_requested')
            ->toBase();

        return $requests->unionAll($unrequestedSlots);
    }
};
?>

<div class="flex flex-col gap-6">
    <div class="flex flex-wrap items-start justify-between gap-4">
        <div>
            <flux:heading size="xl" level="1">Gestione assegnazioni</flux:heading>
            <flux:subheading size="lg">Assegna gli studenti con slot disponibili alle attività</flux:subheading>
        </div>
    </div>
    @if (! $showAssignment)
        <flux:error name="selection" />
    @endif

    <div class="grid gap-4 md:grid-cols-3">
        <flux:card>
            <flux:text>Richieste allo staff</flux:text>
            <flux:heading size="xl" class="mt-2">{{ number_format((int) $statistics->request_count, 0, ',', '.') }}</flux:heading>
            <flux:text class="mt-1">da gestire</flux:text>
        </flux:card>
        <flux:card>
            <flux:text>Slot senza scelta</flux:text>
            <flux:heading size="xl" class="mt-2">{{ number_format((int) $statistics->unrequested_count, 0, ',', '.') }}</flux:heading>
            <flux:text class="mt-1">da completare</flux:text>
        </flux:card>
        <flux:card>
            <flux:text>Studenti coinvolti</flux:text>
            <flux:heading size="xl" class="mt-2">{{ number_format((int) $statistics->student_count, 0, ',', '.') }}</flux:heading>
            <flux:text class="mt-1">con almeno uno slot aperto</flux:text>
        </flux:card>
    </div>

    <div class="flex flex-col gap-2 sm:flex-row sm:items-center">
        <flux:button variant="primary" disabled>Genera piano automatico</flux:button>
        <flux:button
            variant="primary"
            :disabled="$selectedAssignmentCount === 0"
            data-role="multiple-assignment"
            wire:click="openBulkAssignment"
            wire:loading.attr="disabled"
        >
            Assegnazione multipla
            @if ($selectedAssignmentCount > 0)
                ({{ $selectedAssignmentCount }})
            @endif
        </flux:button>
    </div>

    <flux:card class="flex flex-col gap-4">
        <div class="grid gap-3 md:grid-cols-2 xl:grid-cols-5">
            <flux:input wire:model.live.debounce.300ms="search" label="Cerca studente" placeholder="Nome o cognome" icon="magnifying-glass" />
            <flux:select wire:model.live="status" label="Stato">
                <flux:select.option value="all">Tutti</flux:select.option>
                <flux:select.option value="requested">Richiesta allo staff</flux:select.option>
                <flux:select.option value="unrequested">Senza scelta</flux:select.option>
            </flux:select>
            <flux:select wire:model.live="day" label="Giorno">
                <flux:select.option value="">Tutti</flux:select.option>
                @foreach ($days as $dayValue => $dayLabel)
                    <flux:select.option :value="$dayValue" wire:key="day-option-{{ $dayValue }}">{{ $dayLabel }}</flux:select.option>
                @endforeach
            </flux:select>
            <flux:select wire:model.live="slotNumber" label="Slot">
                <flux:select.option value="">Tutti</flux:select.option>
                @foreach ($slotNumbers as $slotValue)
                    <flux:select.option :value="$slotValue" wire:key="slot-option-{{ $slotValue }}">Slot {{ $slotValue }}</flux:select.option>
                @endforeach
            </flux:select>
            <flux:select wire:model.live="classId" label="Classe">
                <flux:select.option value="">Tutte</flux:select.option>
                @foreach ($classes as $schoolClass)
                    <flux:select.option :value="$schoolClass->id" wire:key="class-option-{{ $schoolClass->id }}">{{ $schoolClass->description }}</flux:select.option>
                @endforeach
            </flux:select>
        </div>
        <flux:error name="status" />

        <div class="flex flex-wrap gap-2" aria-label="Filtri stato">
            <flux:button variant="{{ $status === 'all' ? 'primary' : 'ghost' }}" size="sm" wire:click="setStatus('all')">
                Tutti gli slot ({{ number_format((int) $statistics->total, 0, ',', '.') }})
            </flux:button>
            <flux:button variant="{{ $status === 'requested' ? 'primary' : 'ghost' }}" size="sm" wire:click="setStatus('requested')">
                Richieste ({{ number_format((int) $statistics->request_count, 0, ',', '.') }})
            </flux:button>
            <flux:button variant="{{ $status === 'unrequested' ? 'primary' : 'ghost' }}" size="sm" wire:click="setStatus('unrequested')">
                Senza scelta ({{ number_format((int) $statistics->unrequested_count, 0, ',', '.') }})
            </flux:button>
        </div>
        <flux:text size="sm">La casella nell’intestazione seleziona tutti i risultati filtrati, anche nelle altre pagine. Cambiando filtro, la selezione si azzera; usa “Assegnazione multipla” per scegliere un corso per ogni slot.</flux:text>
    </flux:card>

    @if ($assignments->isNotEmpty())
        <flux:table :paginate="$assignments">
            <flux:table.columns>
                <flux:table.column>
                    <flux:checkbox
                        wire:model.live="selectAllFilteredAssignments"
                        aria-label="Seleziona tutti i risultati filtrati"
                    />
                </flux:table.column>
                <flux:table.column>Studente</flux:table.column>
                <flux:table.column>Slot</flux:table.column>
                <flux:table.column>Stato</flux:table.column>
                <flux:table.column></flux:table.column>
            </flux:table.columns>

            <flux:table.rows>
                @foreach ($assignments as $assignment)
                    <flux:table.row :key="$assignment->user_id.'-'.$assignment->day_of_week.'-'.$assignment->slot_number">
                        <flux:table.cell class="py-0">
                            <flux:checkbox
                                wire:model.live="selectedAssignments"
                                value="{{ $assignment->user_id }}:{{ $assignment->slot_id }}"
                                aria-label="Seleziona {{ $assignment->surname }} {{ $assignment->name }}"
                            />
                        </flux:table.cell>
                        <flux:table.cell variant="strong">
                            <div>{{ $assignment->surname }} {{ $assignment->name }}</div>
                            @if ($assignment->class_description)
                                <flux:text size="sm">{{ $assignment->class_description }}</flux:text>
                            @endif
                        </flux:table.cell>
                        <flux:table.cell class="whitespace-nowrap">
                            <div>{{ \App\Models\ScheduleSlot::DAYS[$assignment->day_of_week] }} · Slot {{ $assignment->slot_number }}</div>
                            <flux:text size="sm">{{ substr($assignment->start_time, 0, 5) }}–{{ substr($assignment->end_time, 0, 5) }}</flux:text>
                        </flux:table.cell>
                        <flux:table.cell class="py-0">
                            @if ($assignment->is_requested)
                                <flux:badge size="sm" color="blue">Richiesta allo staff</flux:badge>
                            @else
                                <flux:badge size="sm" color="amber">Senza scelta</flux:badge>
                            @endif
                        </flux:table.cell>
                        <flux:table.cell class="py-0 text-right">
                            <flux:button
                                size="sm"
                                wire:click="openAssignment({{ $assignment->user_id }}, {{ $assignment->slot_id }})"
                                wire:loading.attr="disabled"
                            >
                                Assegna
                            </flux:button>
                        </flux:table.cell>
                    </flux:table.row>
                @endforeach
            </flux:table.rows>
        </flux:table>
    @else
        <flux:card class="py-12 text-center">
            <flux:heading size="lg">Nessuno slot da completare</flux:heading>
            <flux:text class="mt-2">Le richieste allo staff e gli slot senza scelta appariranno qui.</flux:text>
        </flux:card>
    @endif

    <flux:modal wire:model.self="showBulkAssignment" class="md:w-5xl">
        <div class="flex flex-col gap-4">
            <flux:heading size="lg">Assegnazione multipla</flux:heading>
            <flux:text>
                {{ number_format($selectedAssignmentCount, 0, ',', '.') }} slot selezionati.
                Scegli un corso per ogni slot, verifica le righe e conferma.
            </flux:text>
            <flux:error name="bulk" />

            <div class="flex max-h-[60vh] flex-col gap-4 overflow-y-auto">
                @foreach ($bulkGroups as $slotId => $group)
                    <flux:card wire:key="bulk-slot-{{ $slotId }}" class="flex flex-col gap-3">
                        <div>
                            <flux:heading size="base">
                                {{ $group['slot']->dayName() }} · Slot {{ $group['slot']->slot_number }} ·
                                {{ $group['slot']->timeRange() }}
                            </flux:heading>
                            <flux:text size="sm">{{ $group['rows']->count() }} assegnazioni selezionate</flux:text>
                        </div>

                        <flux:select wire:model.live="bulkRepetitions.{{ $slotId }}" label="Corso da assegnare">
                            <flux:select.option value="">Scegli un corso</flux:select.option>
                            @foreach ($group['repetitions'] as $repetition)
                                <flux:select.option :value="$repetition->id" wire:key="bulk-repetition-{{ $slotId }}-{{ $repetition->id }}">
                                    {{ $repetition->activity->title }}{{ filled($repetition->name) ? ' · '.$repetition->name : '' }}
                                    · {{ $repetition->students_count }}/{{ $repetition->max_students }} posti
                                </flux:select.option>
                            @endforeach
                        </flux:select>
                        <flux:error name="bulkRepetitions.{{ $slotId }}" />

                        @if ($group['repetitions']->isEmpty())
                            <flux:text>Nessun corso di potenziamento è programmato in questo slot.</flux:text>
                        @elseif ($group['selectedRepetition'])
                            <flux:text size="sm">
                                Dopo l’assegnazione: {{ $group['projectedCount'] }}/{{ $group['selectedRepetition']->max_students }} posti.
                                Le assegnazioni dello staff possono superare la capienza.
                            </flux:text>
                            @if ($group['projectedCount'] > $group['selectedRepetition']->max_students)
                                <flux:badge size="sm" color="amber">La capienza verrà superata</flux:badge>
                            @endif
                        @endif

                        <div class="flex flex-col gap-2">
                            @foreach ($group['rows'] as $row)
                                <div wire:key="bulk-assignment-{{ $row->user_id }}-{{ $row->slot_id }}" class="flex flex-wrap items-center justify-between gap-2 rounded-lg border p-2">
                                    <span>{{ $row->surname }} {{ $row->name }}</span>
                                    @if (isset($bulkErrors[$row->user_id.':'.$row->slot_id]))
                                        <flux:badge size="sm" color="red">Non assegnabile</flux:badge>
                                        <flux:text size="sm" class="w-full">
                                            {{ implode(' ', $bulkErrors[$row->user_id.':'.$row->slot_id]) }}
                                        </flux:text>
                                    @elseif ($bulkPreviewReady)
                                        <flux:badge size="sm" color="green">Verificato</flux:badge>
                                    @else
                                        <flux:badge size="sm">Da verificare</flux:badge>
                                    @endif
                                </div>
                            @endforeach
                        </div>
                    </flux:card>
                @endforeach
            </div>

            <div class="flex flex-wrap justify-end gap-2">
                <flux:modal.close>
                    <flux:button variant="ghost">Annulla</flux:button>
                </flux:modal.close>
                <flux:button
                    wire:click="previewBulkAssignment"
                    :disabled="! $bulkSelectionComplete"
                    wire:loading.attr="disabled"
                >
                    Verifica assegnazioni
                </flux:button>
                <flux:button
                    variant="primary"
                    wire:click="confirmBulkAssignment"
                    :disabled="! $bulkPreviewReady"
                    wire:loading.attr="disabled"
                >
                    Conferma ({{ $selectedAssignmentCount }})
                </flux:button>
            </div>
        </div>
    </flux:modal>

    <flux:modal wire:model.self="showAssignment" class="md:w-3xl">
        <div class="flex flex-col gap-4">
            <flux:heading size="lg">Assegna un corso di potenziamento</flux:heading>
            @if ($selectedStudent && $selectedSlot)
                <flux:text>
                    {{ $selectedStudent->surname }} {{ $selectedStudent->name }}
                    · {{ $selectedSlot->dayName() }}
                    · Slot {{ $selectedSlot->slot_number }}
                    · {{ $selectedSlot->timeRange() }}
                </flux:text>
                <flux:error name="selection" />
                <flux:text>I corsi pieni sono assegnabili manualmente dallo staff.</flux:text>

                <div class="flex max-h-[60vh] flex-col gap-3 overflow-y-auto">
                    @forelse ($available as $repetition)
                        <div wire:key="repetition-{{ $repetition->id }}" class="flex flex-col gap-2 rounded-lg border p-3">
                            <strong>{{ $repetition->activity->title }}{{ filled($repetition->name) ? ' · '.$repetition->name : '' }}</strong>
                            <div class="flex flex-wrap items-center gap-2">
                                <span>{{ $repetition->students_count }} / {{ $repetition->max_students }} posti</span>
                                @if ($repetition->students_count >= $repetition->max_students)
                                    <flux:badge size="sm" color="amber">Completo · assegnazione staff</flux:badge>
                                @endif
                            </div>
                            <span>
                                Comprende:
                                @foreach ($repetition->repetitionSlots as $repetitionSlot)
                                    {{ $repetitionSlot->scheduleSlot->dayName() }} {{ $repetitionSlot->scheduleSlot->timeRange() }}{{ $loop->last ? '' : ', ' }}
                                @endforeach
                            </span>
                            <flux:button
                                size="sm"
                                variant="primary"
                                wire:click="assign({{ $repetition->id }})"
                                wire:loading.attr="disabled"
                            >
                                Assegna studente
                            </flux:button>
                        </div>
                    @empty
                        <flux:text>Nessun corso di potenziamento compatibile per questo slot.</flux:text>
                    @endforelse
                </div>
            @endif
        </div>
    </flux:modal>
</div>
