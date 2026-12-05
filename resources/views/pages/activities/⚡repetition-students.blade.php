<?php

use App\Enums\ActivityType;
use App\Models\Activity;
use App\Models\ActivityRepetition;
use App\Models\User;
use Flux\Flux;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\WithPagination;

new class extends Component
{
    use WithPagination;

    #[Locked]
    public int $activityId;

    #[Locked]
    public int $repetitionId;

    #[Locked]
    public ActivityType $activityType;

    public string $search = '';

    public function boot(): void
    {
        abort_unless(auth()->user()?->hasRole('admin'), 403);
    }

    public function mount(ActivityType $activityType, Activity $activity, ActivityRepetition $repetition): void
    {
        abort_unless($activity->activity_type === $activityType && $repetition->activity_id === $activity->id, 404);
        $this->authorize('update', $activity);
        $this->activityType = $activityType;
        $this->activityId = $activity->id;
        $this->repetitionId = $repetition->id;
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

    private function studentCandidates(): Builder
    {
        return User::query()->where(fn (Builder $query) => $query->role('student')->orWhereHas('studentProfile'));
    }

    public function updatedSearch(): void
    {
        $this->resetPage('candidatesPage');
    }

    public function addStudent(int $studentId): void
    {
        $this->resetValidation('student');

        DB::transaction(function () use ($studentId): void {
            $repetition = $this->repetition(true);
            $student = $this->studentCandidates()->whereKey($studentId)->lockForUpdate()->first();

            if (! $student) {
                throw ValidationException::withMessages(['student' => 'Seleziona uno studente valido.']);
            }

            if ($repetition->students()->whereKey($student->id)->exists()) {
                throw ValidationException::withMessages(['student' => 'Lo studente è già assegnato a questa ripetizione.']);
            }

            $repetition->students()->attach($student->id);
        });

        $this->resetPage('studentsPage');
        $this->resetPage('candidatesPage');
        Flux::toast(text: 'Studente aggiunto alla ripetizione.', variant: 'success');
    }

    public function removeStudent(int $studentId): void
    {
        $this->resetValidation('student');

        DB::transaction(function () use ($studentId): void {
            $repetition = $this->repetition(true);

            if (! $repetition->students()->whereKey($studentId)->exists()) {
                throw ValidationException::withMessages(['student' => 'Lo studente non è assegnato a questa ripetizione.']);
            }

            $repetition->students()->detach($studentId);
        });

        $this->resetPage('studentsPage');
        $this->resetPage('candidatesPage');
        Flux::toast(text: 'Studente rimosso dalla ripetizione.', variant: 'success');
    }

    public function with(): array
    {
        $activity = $this->activity()->load('remedialActivity');
        $repetition = $this->repetition()->load(['user', 'secondaryUser', 'activity.user', 'activity.secondaryUser']);
        $subjectId = $this->activityType === ActivityType::REMEDIAL ? $activity->remedialActivity?->subject_id : null;
        $recommendation = fn (Builder $query) => $query->whereHas('recommendingAssignments', fn (Builder $query) => $query->where('subject_id', $subjectId));

        $students = $repetition->students()
            ->with('studentProfile.schoolClass')
            ->when($subjectId !== null, fn ($query) => $query->withExists(['studentProfile as recommended_for_subject' => $recommendation]))
            ->orderBy('users.surname')->orderBy('users.name')->orderBy('users.id')
            ->paginate(15, ['users.*'], 'studentsPage');

        $search = trim($this->search);
        $candidates = $this->studentCandidates()
            ->whereDoesntHave('assignedRepetitions', fn (Builder $query) => $query->whereKey($this->repetitionId))
            ->with('studentProfile.schoolClass')
            ->when($subjectId !== null, fn ($query) => $query->withExists(['studentProfile as recommended_for_subject' => $recommendation]));
        if ($search !== '') {
            foreach (preg_split('/\s+/u', $search) as $term) {
                $candidates->where(fn (Builder $query) => $query
                    ->whereLike('name', "%{$term}%")
                    ->orWhereLike('surname', "%{$term}%")
                    ->orWhereLike('email', "%{$term}%")
                    ->orWhereHas('studentProfile.schoolClass', fn (Builder $query) => $query->whereLike('description', "%{$term}%")));
            }
        }
        $candidates = $candidates->orderBy('surname')->orderBy('name')->orderBy('id')
            ->paginate(15, ['users.*'], 'candidatesPage');

        return [
            'activity' => $activity,
            'repetition' => $repetition,
            'routePrefix' => $this->activityType === ActivityType::REMEDIAL ? 'remedial-activities' : 'enrichment-activities',
            'students' => $students,
            'candidates' => $candidates,
            'subjectId' => $subjectId,
        ];
    }
};
?>

<div class="flex flex-col gap-6">
    <div>
        <flux:link :href="route($routePrefix.'.repetitions', $activity)" wire:navigate>Torna alle ripetizioni</flux:link>
    </div>

    <div class="space-y-2">
        @php($repetitionTeacher = $repetition->effectiveTeacher())
        @php($repetitionSecondaryTeacher = $repetition->effectiveSecondaryTeacher())
        <flux:heading size="xl" level="1">Gestisci studenti</flux:heading>
        <flux:subheading size="lg">
            {{ $activity->title }} · {{ filled($repetition->name) ? $repetition->name : ($repetition->repetition !== null ? 'Ripetizione '.$repetition->repetition : 'Ripetizione senza nome') }}
        </flux:subheading>
        <flux:text>
            Docente: {{ $repetitionTeacher ? $repetitionTeacher->name.' '.$repetitionTeacher->surname : 'Non assegnato' }} ·
            Secondo docente: {{ $repetitionSecondaryTeacher ? $repetitionSecondaryTeacher->name.' '.$repetitionSecondaryTeacher->surname : 'Non assegnato' }} ·
            Studenti: {{ $students->total() }} / {{ $repetition->max_students }} ·
            Posti disponibili: {{ max(0, $repetition->max_students - $students->total()) }}
        </flux:text>
        @if ($students->total() > $repetition->max_students)
            <flux:text>Studenti oltre la capienza: {{ $students->total() - $repetition->max_students }}</flux:text>
        @elseif ($students->total() === $repetition->max_students)
            <flux:text>La ripetizione è al completo; è comunque possibile aggiungere studenti.</flux:text>
        @endif
    </div>

    <flux:error name="student" />

    <flux:card class="space-y-4">
        <flux:heading level="2">Aggiungi studenti</flux:heading>
        <flux:input wire:model.live.debounce.300ms="search" label="Cerca studente" placeholder="Nome, cognome, email o classe" icon="magnifying-glass" />
        @if ($subjectId !== null)
            <flux:text>Le segnalazioni per la materia sono evidenziate; non assegnano automaticamente lo studente.</flux:text>
        @elseif ($activityType === \App\Enums\ActivityType::REMEDIAL)
            <flux:text>Per evidenziare le segnalazioni, specifica la materia del rinforzo.</flux:text>
        @endif
        @if ($candidates->isEmpty())
            <flux:text>Nessuno studente disponibile trovato.</flux:text>
        @else
            <ul class="divide-y divide-zinc-200 dark:divide-zinc-700">
                @foreach ($candidates as $candidate)
                    <li wire:key="candidate-{{ $candidate->id }}" class="flex flex-wrap items-center justify-between gap-3 py-3">
                        <div>
                            <flux:text>{{ $candidate->surname }} {{ $candidate->name }} · {{ $candidate->studentProfile?->schoolClass?->description ?? 'Senza classe' }} · {{ $candidate->email }}</flux:text>
                            @if ($subjectId !== null && $candidate->recommended_for_subject)
                                <flux:badge size="sm" color="amber">Segnalato per questa materia</flux:badge>
                            @endif
                        </div>
                        <flux:button type="button" size="sm" wire:click="addStudent({{ $candidate->id }})" wire:loading.attr="disabled" wire:target="addStudent({{ $candidate->id }})">Aggiungi</flux:button>
                    </li>
                @endforeach
            </ul>
        @endif
        {{ $candidates->links() }}
    </flux:card>

    <flux:card class="space-y-4">
        <flux:heading level="2">Studenti assegnati ({{ $students->total() }})</flux:heading>
        @if ($students->isEmpty())
            <flux:text>Nessuno studente assegnato a questa ripetizione.</flux:text>
        @else
            <ul class="divide-y divide-zinc-200 dark:divide-zinc-700">
                @foreach ($students as $student)
                    <li wire:key="student-{{ $student->id }}" class="flex flex-wrap items-center justify-between gap-3 py-3">
                        <div>
                            <flux:text>{{ $student->surname }} {{ $student->name }} · {{ $student->studentProfile?->schoolClass?->description ?? 'Senza classe' }} · {{ $student->email }}</flux:text>
                            @if ($subjectId !== null && $student->recommended_for_subject)
                                <flux:badge size="sm" color="amber">Segnalato per questa materia</flux:badge>
                            @endif
                        </div>
                        <flux:button type="button" size="sm" variant="danger" wire:click="removeStudent({{ $student->id }})" wire:confirm="Rimuovere lo studente da questa ripetizione?" wire:loading.attr="disabled" wire:target="removeStudent({{ $student->id }})">Rimuovi</flux:button>
                    </li>
                @endforeach
            </ul>
        @endif
        {{ $students->links() }}
    </flux:card>
</div>
