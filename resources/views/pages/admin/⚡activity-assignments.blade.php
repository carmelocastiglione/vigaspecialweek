<?php

use App\Enums\ActivityType;
use App\Enums\EnrollmentOrigin;
use App\Models\ActivityRepetition;
use App\Models\ScheduleSlot;
use App\Models\User;
use App\Services\ActivityAssignmentService;
use Flux\Flux;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\WithPagination;

new class extends Component
{
    use WithPagination;

    public string $search = '';

    public bool $showAssignment = false;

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
        $this->resetPage('studentsPage');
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
        app(ActivityAssignmentService::class)->assign($this->studentId, $repetitionId, EnrollmentOrigin::STAFF, false, $this->slotId);
        $this->showAssignment = false;
        $this->resetValidation();
        Flux::toast(text: 'Studente assegnato al corso.', variant: 'success');
    }

    public function with(): array
    {
        $service = app(ActivityAssignmentService::class);
        $scheduleSlots = ScheduleSlot::query()->where('slot_number', '!=', 3)->orderBy('day_of_week')->orderBy('slot_number')->get();
        $students = User::query()->role('student')
            ->whereExists(fn (QueryBuilder $query) => $query->selectRaw('1')->from('schedule_slots as free_slots')
                ->where('free_slots.slot_number', '!=', 3)
                ->whereNotExists(fn (QueryBuilder $query) => $query->selectRaw('1')->from('activity_repetition_student as enrollment')
                    ->join('activity_repetition_slots as occupied', 'occupied.activity_repetition_id', '=', 'enrollment.activity_repetition_id')
                    ->join('schedule_slots as occupied_slots', 'occupied_slots.id', '=', 'occupied.schedule_slot_id')
                    ->whereColumn('enrollment.user_id', 'users.id')
                    ->whereColumn('occupied_slots.day_of_week', 'free_slots.day_of_week')
                    ->whereColumn('occupied_slots.start_time', '<', 'free_slots.end_time')
                    ->whereColumn('free_slots.start_time', '<', 'occupied_slots.end_time')))
            ->when($this->search !== '', fn (Builder $query) => $query->where(fn (Builder $query) => $query
                ->whereLike('name', '%'.$this->search.'%')->orWhereLike('surname', '%'.$this->search.'%')))
            ->with(['studentProfile.schoolClass', 'assignedRepetitions.repetitionSlots.scheduleSlot'])
            ->orderBy('surname')->orderBy('name')->orderBy('id')->paginate(20, ['*'], 'studentsPage');
        $requested = $service->pendingRequests()
            ->join('users', 'users.id', '=', 'activity_assignment_requests.user_id')
            ->select('activity_assignment_requests.user_id', 'schedule_slot_id', 'users.name', 'users.surname', 'schedule_slots.day_of_week', 'schedule_slots.slot_number', 'schedule_slots.start_time', 'schedule_slots.end_time')
            ->orderBy('activity_assignment_requests.created_at')->orderBy('activity_assignment_requests.id')
            ->paginate(20, ['*'], 'requestsPage');
        $available = collect();
        $selectedStudent = null;
        $selectedSlot = null;
        if ($this->showAssignment && $this->studentId !== null && $this->slotId !== null) {
            $selectedStudent = User::query()->role('student')->findOrFail($this->studentId);
            $selectedSlot = ScheduleSlot::query()->where('slot_number', '!=', 3)->findOrFail($this->slotId);
            $assigned = $service->assignedRepetitions($selectedStudent);
            $available = ActivityRepetition::query()
                ->whereHas('activity', fn (Builder $query) => $query->where('activity_type', ActivityType::ENRICHMENT->value))
                ->whereHas('repetitionSlots', fn (Builder $query) => $query->where('schedule_slot_id', $selectedSlot->id))
                ->with(['activity', 'repetitionSlots.scheduleSlot'])->withCount('students')->orderBy('id')->get()
                ->filter(fn (ActivityRepetition $repetition) => $service->isCompatible($repetition->activity, $selectedStudent)
                    && $service->conflictingSlots($repetition, $assigned) === []
                    && ! $assigned->contains('id', $repetition->id));
        }

        return compact('service', 'scheduleSlots', 'students', 'requested', 'available', 'selectedStudent', 'selectedSlot');
    }
};
?>

<div class="flex flex-col gap-6">
    <div>
        <flux:heading size="xl" level="1">Assegnazione studenti</flux:heading>
        <flux:subheading size="lg">Gestisci le richieste e gli slot senza attività.</flux:subheading>
    </div>
    <flux:error name="selection" />

    <flux:heading size="lg">Richieste di assegnazione</flux:heading>
    @forelse ($requested as $request)
        <div wire:key="request-{{ $request->user_id }}-{{ $request->schedule_slot_id }}" class="flex flex-wrap items-center justify-between gap-3 rounded-lg border p-3">
            <span>{{ $request->surname }} {{ $request->name }} · {{ ScheduleSlot::DAYS[$request->day_of_week] }} · Slot {{ $request->slot_number }} · {{ substr($request->start_time, 0, 5) }}–{{ substr($request->end_time, 0, 5) }}</span>
            <flux:button size="sm" wire:click="openAssignment({{ $request->user_id }}, {{ $request->schedule_slot_id }})">Assegna</flux:button>
        </div>
    @empty
        <flux:text>Nessuna richiesta di assegnazione.</flux:text>
    @endforelse
    {{ $requested->links() }}

    <flux:heading size="lg">Slot senza attività</flux:heading>
    <flux:input wire:model.live.debounce.300ms="search" label="Cerca studente" placeholder="Nome o cognome" />
    @forelse ($students as $student)
        @php($freeSlots = $scheduleSlots->filter(fn ($slot) => ! $service->slotIsOccupied($slot, $student->assignedRepetitions)))
        @if ($freeSlots->isNotEmpty())
            <div wire:key="student-{{ $student->id }}" class="flex flex-col gap-2 rounded-lg border p-3">
                <strong>{{ $student->surname }} {{ $student->name }}{{ $student->studentProfile?->schoolClass ? ' · '.$student->studentProfile->schoolClass->description : '' }}</strong>
                <div class="flex flex-wrap gap-2">
                    @foreach ($freeSlots as $slot)
                        <flux:button size="sm" wire:key="student-{{ $student->id }}-slot-{{ $slot->id }}" wire:click="openAssignment({{ $student->id }}, {{ $slot->id }})">{{ $slot->dayName() }} · Slot {{ $slot->slot_number }}</flux:button>
                    @endforeach
                </div>
            </div>
        @endif
    @empty
        <flux:text>Nessuno studente con slot libero trovato.</flux:text>
    @endforelse
    {{ $students->links() }}

    <flux:modal wire:model.self="showAssignment" class="md:w-3xl">
        <div class="flex flex-col gap-4">
            <flux:heading size="lg">Assegna un corso</flux:heading>
            @if ($selectedStudent && $selectedSlot)
                <flux:text>{{ $selectedStudent->surname }} {{ $selectedStudent->name }} · {{ $selectedSlot->dayName() }} · Slot {{ $selectedSlot->slot_number }}</flux:text>
                <flux:error name="selection" />
                <flux:text>Puoi assegnare anche corsi al completo. Le sovrapposizioni e la compatibilità vengono controllate.</flux:text>
                <div class="flex max-h-[60vh] flex-col gap-3 overflow-y-auto">
                    @forelse ($available as $repetition)
                        <div wire:key="repetition-{{ $repetition->id }}" class="flex flex-col gap-2 rounded-lg border p-3">
                            <strong>{{ $repetition->activity->title }}{{ filled($repetition->name) ? ' · '.$repetition->name : '' }}</strong>
                            <span>{{ $repetition->students_count }} / {{ $repetition->max_students }} posti</span>
                            <span>Comprende: @foreach ($repetition->repetitionSlots as $assignment){{ $assignment->scheduleSlot->dayName() }} {{ $assignment->scheduleSlot->timeRange() }}{{ $loop->last ? '' : ', ' }}@endforeach</span>
                            <flux:button size="sm" wire:click="assign({{ $repetition->id }})" wire:loading.attr="disabled">Assegna</flux:button>
                        </div>
                    @empty
                        <flux:text>Nessun corso compatibile per questo slot.</flux:text>
                    @endforelse
                </div>
            @endif
        </div>
    </flux:modal>
</div>
