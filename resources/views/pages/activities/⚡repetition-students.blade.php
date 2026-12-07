<?php

use App\Enums\ActivityType;
use App\Enums\EnrollmentOrigin;
use App\Enums\Track;
use App\Enums\TrackGroup;
use App\Models\Activity;
use App\Models\ActivityRepetition;
use App\Models\SchoolClass;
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

    public string $selectedShow = self::SHOW_ALL;

    public string $selectedTrackGroup = '';

    public string $selectedYear = '';

    public string $selectedTrack = '';

    public string $selectedClassId = '';

    public array $selectedCandidateIds = [];

    private const NO_TRACK = '__no_track__';

    private const SHOW_RECOMMENDED = 'recommended';

    private const SHOW_ALL = 'all';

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
        $this->selectedTrackGroup = $activity->track_group?->value ?? TrackGroup::TUTTI->value;
        $this->selectedTrack = $activity->track?->value ?? '';

        if ($activityType === ActivityType::REMEDIAL) {
            $activity->loadMissing('remedialActivity');
            $this->selectedYear = (string) ($activity->remedialActivity?->year ?? '');
            $this->selectedShow = $activity->remedialActivity?->subject_id === null
                ? self::SHOW_ALL
                : self::SHOW_RECOMMENDED;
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

    private function remedialSubjectId(): ?int
    {
        if ($this->activityType !== ActivityType::REMEDIAL) {
            return null;
        }

        $subjectId = $this->activity()->remedialActivity()->value('subject_id');

        return $subjectId === null ? null : (int) $subjectId;
    }

    private function studentCandidates(): Builder
    {
        return User::query()->where(fn (Builder $query) => $query->role('student')->orWhereHas('studentProfile'));
    }

    private function constrainRemedialSubject(Builder $query, int $subjectId): Builder
    {
        return $query->whereHas('activity', fn (Builder $query) => $query
            ->where('activity_type', ActivityType::REMEDIAL->value)
            ->whereHas('remedialActivity', fn (Builder $query) => $query->where('subject_id', $subjectId)));
    }

    private function excludeStudentsAssignedToSubject(Builder $query, int $subjectId): Builder
    {
        return $query->whereDoesntHave(
            'assignedRepetitions',
            fn (Builder $query) => $this->constrainRemedialSubject($query, $subjectId),
        );
    }

    private function defaultShowMode(?int $subjectId): string
    {
        return $subjectId === null ? self::SHOW_ALL : self::SHOW_RECOMMENDED;
    }

    private function constrainRecommendedSubject(Builder $query, int $subjectId): Builder
    {
        return $query->whereHas('recommendingAssignments', fn (Builder $query) => $query->where('subject_id', $subjectId));
    }

    private function trackGroupYears(): array
    {
        return match ($this->selectedTrackGroup) {
            TrackGroup::BIENNIO->value => [1, 2],
            TrackGroup::TRIENNIO->value => [3, 4, 5],
            default => [],
        };
    }

    private function allowedYearOptions(): array
    {
        return in_array($this->selectedTrackGroup, [TrackGroup::BIENNIO->value, TrackGroup::TRIENNIO->value], true)
            ? $this->trackGroupYears()
            : range(1, 5);
    }

    private function hasSchoolClassFilters(): bool
    {
        return in_array($this->selectedTrackGroup, [TrackGroup::BIENNIO->value, TrackGroup::TRIENNIO->value], true)
            || $this->selectedYear !== ''
            || $this->selectedTrack !== ''
            || $this->selectedClassId !== '';
    }

    private function applySchoolClassFilters(Builder $query, bool $includeSelectedClasses = true): Builder
    {
        if (in_array($this->selectedTrackGroup, [TrackGroup::BIENNIO->value, TrackGroup::TRIENNIO->value], true)) {
            $query->whereIn('year', $this->trackGroupYears());
        }

        if ($this->selectedYear !== '') {
            $query->where('year', (int) $this->selectedYear);
        }

        if ($this->selectedTrack === self::NO_TRACK) {
            $query->whereNull('track');
        } elseif ($this->selectedTrack !== '') {
            $query->forTrack(Track::from($this->selectedTrack));
        }

        if ($includeSelectedClasses && $this->selectedClassId !== '') {
            $query->whereKey((int) $this->selectedClassId);
        }

        return $query;
    }

    private function availableSchoolClasses(): \Illuminate\Database\Eloquent\Collection
    {
        return $this->applySchoolClassFilters(SchoolClass::query(), false)
            ->orderBy('year')
            ->orderBy('description')
            ->get(['id', 'description']);
    }

    private function pruneSelectedClassId(): void
    {
        if ($this->selectedClassId === '') {
            return;
        }

        $availableIds = $this->availableSchoolClasses()->modelKeys();

        if (! in_array((int) $this->selectedClassId, array_map('intval', $availableIds), true)) {
            $this->selectedClassId = '';
        }
    }

    private function filteredStudentCandidates(?int $subjectId): Builder
    {
        $query = $this->studentCandidates()
            ->whereDoesntHave('assignedRepetitions', fn (Builder $query) => $query->whereKey($this->repetitionId));

        if ($this->selectedShow === self::SHOW_RECOMMENDED && $subjectId !== null) {
            $query->whereHas('studentProfile', fn (Builder $query) => $this->constrainRecommendedSubject($query, $subjectId));
        }

        $search = trim($this->search);

        if ($search !== '') {
            foreach (preg_split('/\s+/u', $search) as $term) {
                $query->where(fn (Builder $query) => $query
                    ->whereLike('name', "%{$term}%")
                    ->orWhereLike('surname', "%{$term}%")
                    ->orWhereLike('email', "%{$term}%")
                    ->orWhereHas('studentProfile.schoolClass', fn (Builder $query) => $query->whereLike('description', "%{$term}%")));
            }
        }

        if ($this->hasSchoolClassFilters()) {
            $query->whereHas('studentProfile.schoolClass', fn (Builder $query) => $this->applySchoolClassFilters($query));
        }

        return $query;
    }

    public function updatedSearch(): void
    {
        $this->resetPage('candidatesPage');
    }

    public function updatedSelectedShow(): void
    {
        $subjectId = $this->remedialSubjectId();

        if (! in_array($this->selectedShow, [self::SHOW_RECOMMENDED, self::SHOW_ALL], true)
            || ($this->selectedShow === self::SHOW_RECOMMENDED && $subjectId === null)) {
            $this->selectedShow = $this->defaultShowMode($subjectId);
        }

        $this->resetPage('candidatesPage');
    }

    public function updatedSelectedTrackGroup(): void
    {
        $trackGroupValues = array_map(fn (TrackGroup $trackGroup) => $trackGroup->value, TrackGroup::cases());

        if (! in_array($this->selectedTrackGroup, $trackGroupValues, true)) {
            $this->selectedTrackGroup = TrackGroup::TUTTI->value;
        }

        if ($this->selectedYear !== '' && ! in_array($this->selectedYear, array_map('strval', $this->allowedYearOptions()), true)) {
            $this->selectedYear = '';
        }

        $this->pruneSelectedClassId();
        $this->resetPage('candidatesPage');
    }

    public function updatedSelectedYear(): void
    {
        if ($this->selectedYear !== '' && ! in_array($this->selectedYear, array_map('strval', $this->allowedYearOptions()), true)) {
            $this->selectedYear = '';
        }

        $this->pruneSelectedClassId();
        $this->resetPage('candidatesPage');
    }

    public function updatedSelectedTrack(): void
    {
        $trackValues = array_map(fn (Track $track) => $track->value, Track::cases());

        if (! in_array($this->selectedTrack, ['', self::NO_TRACK, ...$trackValues], true)) {
            $this->selectedTrack = '';
        }

        $this->pruneSelectedClassId();
        $this->resetPage('candidatesPage');
    }

    public function updatedSelectedClassId(): void
    {
        if ($this->selectedClassId !== '' && ! in_array($this->selectedClassId, array_map('strval', $this->availableSchoolClasses()->modelKeys()), true)) {
            $this->selectedClassId = '';
        }

        $this->resetPage('candidatesPage');
    }

    public function resetCandidateFilters(): void
    {
        $subjectId = $this->remedialSubjectId();
        $this->search = '';
        $this->selectedShow = $this->defaultShowMode($subjectId);
        $this->selectedTrackGroup = TrackGroup::TUTTI->value;
        $this->selectedYear = '';
        $this->selectedTrack = '';
        $this->selectedClassId = '';
        $this->resetPage('candidatesPage');
    }

    public function selectAllFilteredCandidates(): void
    {
        $subjectId = $this->remedialSubjectId();
        $query = $this->filteredStudentCandidates($subjectId);

        if ($subjectId !== null) {
            $query = $this->excludeStudentsAssignedToSubject($query, $subjectId);
        }

        $matchingIds = $query
            ->orderBy('users.id')
            ->pluck('users.id')
            ->map(fn ($id) => (int) $id)
            ->all();

        $this->selectedCandidateIds = collect([...$this->selectedCandidateIds, ...$matchingIds])
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values()
            ->all();
    }

    public function clearCandidateSelection(): void
    {
        $this->selectedCandidateIds = [];
        $this->resetValidation('selectedCandidateIds');
    }

    public function addSelectedStudents(): void
    {
        $this->resetValidation('selectedCandidateIds');
        $this->validate([
            'selectedCandidateIds' => ['required', 'array', 'min:1'],
            'selectedCandidateIds.*' => ['required', 'integer', 'min:1', 'distinct'],
        ]);

        $studentIds = collect($this->selectedCandidateIds)
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values();

        DB::transaction(function () use ($studentIds): void {
            $repetition = $this->repetition(true);
            $subjectId = $this->remedialSubjectId();
            $availableStudents = $this->studentCandidates()
                ->whereKey($studentIds->all())
                ->whereDoesntHave('assignedRepetitions', fn (Builder $query) => $query->whereKey($repetition->id));

            if ($subjectId !== null) {
                $availableStudents = $this->excludeStudentsAssignedToSubject($availableStudents, $subjectId);
            }

            $availableIds = $availableStudents
                ->lockForUpdate()
                ->pluck('users.id')
                ->map(fn ($id) => (int) $id)
                ->all();

            if (count($availableIds) !== $studentIds->count()) {
                throw ValidationException::withMessages([
                    'selectedCandidateIds' => 'Uno o più studenti selezionati non sono più disponibili.',
                ]);
            }

            $repetition->students()->attach($availableIds, ['origin' => EnrollmentOrigin::STAFF->value]);
        });

        $assignedCount = $studentIds->count();
        $this->selectedCandidateIds = [];
        $this->resetPage('studentsPage');
        $this->resetPage('candidatesPage');
        Flux::toast(text: "{$assignedCount} studenti aggiunti alla ripetizione.", variant: 'success');
    }

    public function addStudent(int $studentId): void
    {
        $this->resetValidation('student');

        DB::transaction(function () use ($studentId): void {
            $repetition = $this->repetition(true);
            $subjectId = $this->remedialSubjectId();
            $student = $this->studentCandidates()->whereKey($studentId)->lockForUpdate()->first();

            if (! $student) {
                throw ValidationException::withMessages(['student' => 'Seleziona uno studente valido.']);
            }

            if ($repetition->students()->whereKey($student->id)->exists()) {
                throw ValidationException::withMessages(['student' => 'Lo studente è già assegnato a questa ripetizione.']);
            }

            if ($subjectId !== null && ! $this->excludeStudentsAssignedToSubject(
                User::query()->whereKey($student->id),
                $subjectId,
            )->exists()) {
                throw ValidationException::withMessages([
                    'student' => 'Lo studente è già assegnato a una ripetizione di rinforzo per questa materia.',
                ]);
            }

            $repetition->students()->attach($student->id, ['origin' => EnrollmentOrigin::STAFF->value]);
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

        $candidates = $this->filteredStudentCandidates($subjectId)->with('studentProfile.schoolClass');

        if ($subjectId !== null) {
            $candidates->withExists([
                'studentProfile as recommended_for_subject' => $recommendation,
                'assignedRepetitions as assigned_for_subject' => fn (Builder $query) => $this->constrainRemedialSubject($query, $subjectId),
            ])->orderByDesc('recommended_for_subject');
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
            'trackGroupOptions' => TrackGroup::cases(),
            'yearOptions' => $this->allowedYearOptions(),
            'trackOptions' => Track::cases(),
            'noTrackValue' => self::NO_TRACK,
            'schoolClasses' => $this->availableSchoolClasses(),
            'hasCandidateFilters' => trim($this->search) !== ''
                || $this->hasSchoolClassFilters()
                || $this->selectedShow !== $this->defaultShowMode($subjectId),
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
        <div class="flex flex-wrap items-start justify-between gap-3">
            <div>
                <flux:heading level="2">Filtra studenti</flux:heading>
                <flux:text>Combina i criteri; le opzioni di anno e classe si adattano al beneficiario selezionato.</flux:text>
            </div>
            @if ($hasCandidateFilters)
                <flux:button type="button" size="sm" variant="ghost" wire:click="resetCandidateFilters" wire:loading.attr="disabled" wire:target="resetCandidateFilters">
                    Azzera filtri
                </flux:button>
            @endif
        </div>

        <flux:input wire:model.live.debounce.300ms="search" label="Cerca studente" placeholder="Nome, cognome o classe" icon="magnifying-glass" />

        <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-5">
            <flux:select wire:model.live="selectedShow" label="Mostra">
                <flux:select.option value="recommended" :disabled="$subjectId === null">Segnalati</flux:select.option>
                <flux:select.option value="all">Tutti</flux:select.option>
            </flux:select>

            <flux:select wire:model.live="selectedTrackGroup" label="Beneficiario">
                @foreach ($trackGroupOptions as $trackGroup)
                    <flux:select.option value="{{ $trackGroup->value }}">{{ $trackGroup->label() }}</flux:select.option>
                @endforeach
            </flux:select>

            <flux:select wire:model.live="selectedYear" label="Anno">
                <flux:select.option value="">Tutti</flux:select.option>
                @foreach ($yearOptions as $year)
                    <flux:select.option value="{{ $year }}">{{ $year }}° anno</flux:select.option>
                @endforeach
            </flux:select>

            <flux:select wire:model.live="selectedTrack" label="Indirizzo">
                <flux:select.option value="">Tutti</flux:select.option>
                @foreach ($trackOptions as $track)
                    <flux:select.option value="{{ $track->value }}">{{ $track->label() }}</flux:select.option>
                @endforeach
                <flux:select.option value="{{ $noTrackValue }}">Senza indirizzo</flux:select.option>
            </flux:select>

            <flux:select wire:model.live="selectedClassId" label="Classe">
                <flux:select.option value="">Tutte</flux:select.option>
                @foreach ($schoolClasses as $schoolClass)
                    <flux:select.option value="{{ $schoolClass->id }}">{{ $schoolClass->description }}</flux:select.option>
                @endforeach
            </flux:select>
        </div>

    </flux:card>

    <div class="grid gap-6 lg:grid-cols-2">
        <flux:card class="min-w-0 space-y-4">
            <flux:heading level="2">Studenti disponibili</flux:heading>
            @if ($subjectId !== null)
                <flux:text>Le segnalazioni per la materia sono mostrate in cima ed evidenziate; non assegnano automaticamente lo studente.</flux:text>
            @elseif ($activityType === \App\Enums\ActivityType::REMEDIAL)
                <flux:text>Per evidenziare le segnalazioni, specifica la materia del rinforzo.</flux:text>
            @endif
            <div class="flex flex-wrap items-center justify-between gap-3">
                <flux:text>{{ $candidates->total() }} risultati · {{ count($selectedCandidateIds) }} selezionati</flux:text>
                <flux:button
                    type="button"
                    size="sm"
                    variant="ghost"
                    wire:click="selectAllFilteredCandidates"
                    wire:loading.attr="disabled"
                    wire:target="selectAllFilteredCandidates"
                    :disabled="$candidates->isEmpty()"
                >
                    Seleziona tutti i risultati
                </flux:button>
            </div>
            @if ($candidates->isEmpty())
                <flux:text>Nessuno studente disponibile trovato.</flux:text>
            @else
                <ul class="divide-y divide-zinc-200 dark:divide-zinc-700">
                    @foreach ($candidates as $candidate)
                        <li wire:key="candidate-{{ $candidate->id }}" class="flex flex-wrap items-center justify-between gap-3 py-3">
                            <div class="flex items-center gap-3">
                                <flux:checkbox
                                    wire:model.live="selectedCandidateIds"
                                    value="{{ $candidate->id }}"
                                    :label="$candidate->surname.' '.$candidate->name"
                                    :disabled="$candidate->assigned_for_subject ?? false"
                                />
                                <div class="flex flex-wrap items-center gap-2">
                                    <flux:text>{{ $candidate->studentProfile?->schoolClass?->description ?? 'Senza classe' }}</flux:text>
                                </div>
                            </div>
                            @if ($subjectId !== null && ($candidate->assigned_for_subject ?? false))
                                <div class="flex items-center gap-2">
                                    <flux:badge size="sm" color="blue">Assegnato</flux:badge>
                                    @if ($candidate->recommended_for_subject)
                                        <flux:badge size="sm" color="amber">Segnalato</flux:badge>
                                    @endif
                                </div>
                            @elseif ($subjectId !== null && $candidate->recommended_for_subject)
                                <flux:badge size="sm" color="amber">Segnalato</flux:badge>
                            @endif
                        </li>
                    @endforeach
                </ul>
            @endif
            <flux:error name="selectedCandidateIds" />
            <div class="flex flex-wrap items-center justify-between gap-3 border-t border-zinc-200 pt-3 dark:border-zinc-700">
                @if ($selectedCandidateIds !== [])
                    <flux:button type="button" size="sm" variant="ghost" wire:click="clearCandidateSelection" wire:loading.attr="disabled" wire:target="clearCandidateSelection">
                        Deseleziona
                    </flux:button>
                @else
                    <span></span>
                @endif
                <flux:button
                    type="button"
                    size="sm"
                    variant="primary"
                    wire:click="addSelectedStudents"
                    wire:loading.attr="disabled"
                    wire:target="addSelectedStudents"
                    :disabled="$selectedCandidateIds === []"
                >
                    Assegna {{ count($selectedCandidateIds) }} selezionati
                </flux:button>
            </div>
            {{ $candidates->links('components.pagination.arrows') }}
        </flux:card>

        <flux:card class="min-w-0 space-y-4">
            <flux:heading level="2">Studenti assegnati ({{ $students->total() }})</flux:heading>
            @if ($students->isEmpty())
                <flux:text>Nessuno studente assegnato a questa ripetizione.</flux:text>
            @else
                <ul class="divide-y divide-zinc-200 dark:divide-zinc-700">
                    @foreach ($students as $student)
                        <li wire:key="student-{{ $student->id }}" class="flex flex-wrap items-center justify-between gap-3 py-3">
                            <div class="flex flex-wrap items-center gap-2">
                                <flux:text>{{ $student->surname }} {{ $student->name }} · {{ $student->studentProfile?->schoolClass?->description ?? 'Senza classe' }}</flux:text>
                                @if ($student->pivot->origin === EnrollmentOrigin::STUDENT->value)
                                    <flux:badge size="sm" color="green">Scelto</flux:badge>
                                @endif
                            </div>
                            <div class="flex items-center gap-2">
                                @if ($subjectId !== null && $student->recommended_for_subject)
                                    <flux:badge size="sm" color="amber">Segnalato</flux:badge>
                                @endif
                                <flux:button type="button" size="sm" variant="danger" wire:click="removeStudent({{ $student->id }})" wire:confirm="Rimuovere lo studente da questa ripetizione?" wire:loading.attr="disabled" wire:target="removeStudent({{ $student->id }})">Rimuovi</flux:button>
                            </div>
                        </li>
                    @endforeach
                </ul>
            @endif
            {{ $students->links('components.pagination.arrows') }}
        </flux:card>
    </div>
</div>
