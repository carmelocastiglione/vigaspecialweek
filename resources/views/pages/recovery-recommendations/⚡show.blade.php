<?php

use App\Enums\ActivityType;
use App\Enums\EnrollmentOrigin;
use App\Enums\TrackGroup;
use App\Models\ActivityRepetition;
use App\Models\StudentProfile;
use App\Models\TeachingAssignment;
use Flux\Flux;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Livewire\Component;

new class extends Component
{
    #[Locked]
    public int $assignmentId;

    #[Locked]
    public array $studentProfileIdsToAssign = [];

    public array $selectedStudentProfileIds = [];

    public ?int $studentProfileToAdd = null;

    public ?int $repetitionToAssign = null;

    public bool $showAssignmentModal = false;

    public function boot(): void
    {
        abort_unless(Auth::user()?->hasRole('admin'), 403);
    }

    public function mount(int $assignment): void
    {
        $this->assignmentId = TeachingAssignment::findOrFail($assignment)->id;
    }

    public function addStudent(): void
    {
        $assignment = TeachingAssignment::findOrFail($this->assignmentId);

        $this->validate([
            'studentProfileToAdd' => ['required', 'integer', 'exists:student_profiles,id,school_class_id,'.$assignment->school_class_id],
        ], [], ['studentProfileToAdd' => 'studente']);

        $assignment->recommendedStudents()->syncWithoutDetaching([$this->studentProfileToAdd]);
        $this->reset('studentProfileToAdd');
    }

    public function removeStudent(int $studentProfileId): void
    {
        TeachingAssignment::findOrFail($this->assignmentId)->recommendedStudents()->detach($studentProfileId);
        $this->selectedStudentProfileIds = array_values(array_filter(
            $this->selectedStudentProfileIds,
            fn ($selectedStudentProfileId) => (int) $selectedStudentProfileId !== $studentProfileId
        ));
    }

    private function compatibleRepetitions(TeachingAssignment $assignment, StudentProfile $studentProfile): Builder
    {
        $schoolClass = $studentProfile->schoolClass;
        abort_unless($schoolClass !== null && $studentProfile->school_class_id === $assignment->school_class_id, 404);

        $trackGroup = $studentProfile->trackGroup();
        abort_unless($trackGroup !== null, 404);

        return ActivityRepetition::query()->whereHas('activity', function (Builder $query) use ($assignment, $schoolClass, $trackGroup) {
            $query->where('activity_type', ActivityType::REMEDIAL->value)
                ->where(function (Builder $query) use ($trackGroup) {
                    $query->whereNull('track_group')
                        ->orWhereIn('track_group', [TrackGroup::TUTTI->value, $trackGroup->value]);
                })
                ->whereHas('remedialActivity', function (Builder $query) use ($assignment, $schoolClass) {
                    $query->where('subject_id', $assignment->subject_id)
                        ->where(function (Builder $query) use ($schoolClass) {
                            $query->whereNull('year')->orWhere('year', $schoolClass->year);
                        });
                });
        });
    }

    private function availableRepetitions(TeachingAssignment $assignment, StudentProfile $studentProfile): Builder
    {
        return $this->compatibleRepetitions($assignment, $studentProfile)
            ->whereDoesntHave('students', fn (Builder $query) => $query->whereKey($studentProfile->user_id));
    }

    private function assignedCompatibleRepetitions(TeachingAssignment $assignment, StudentProfile $studentProfile): Builder
    {
        return $this->compatibleRepetitions($assignment, $studentProfile)
            ->whereHas('students', fn (Builder $query) => $query->whereKey($studentProfile->user_id));
    }

    private function assignedCompatibleRepetitionsForStudents(TeachingAssignment $assignment, Collection $studentProfiles): Collection
    {
        $firstStudent = $studentProfiles->first();

        if (! $firstStudent instanceof StudentProfile) {
            return collect();
        }

        $studentUserIds = $studentProfiles->pluck('user_id');

        return $this->compatibleRepetitions($assignment, $firstStudent)
            ->whereHas('students', fn (Builder $query) => $query->whereIn('users.id', $studentUserIds))
            ->with([
                'activity',
                'students' => fn (BelongsToMany $query) => $query->whereIn('users.id', $studentUserIds),
            ])
            ->orderBy('activity_id')
            ->orderBy('repetition')
            ->orderBy('id')
            ->get();
    }

    public function selectAllUnassignedStudents(): void
    {
        $assignment = TeachingAssignment::findOrFail($this->assignmentId);
        $studentProfiles = $assignment->recommendedStudents()
            ->with(['schoolClass', 'user'])
            ->where('student_profiles.school_class_id', $assignment->school_class_id)
            ->get()
            ->filter(fn (StudentProfile $student) => $student->user !== null);
        $assignedUserIds = $this->assignedCompatibleRepetitionsForStudents($assignment, $studentProfiles)
            ->flatMap(fn (ActivityRepetition $repetition) => $repetition->students->pluck('id'))
            ->unique();

        $this->selectedStudentProfileIds = $studentProfiles
            ->reject(fn (StudentProfile $student) => $assignedUserIds->contains($student->user_id))
            ->pluck('id')
            ->map(fn ($studentProfileId) => (int) $studentProfileId)
            ->all();

        $this->resetValidation('selectedStudentProfileIds');
    }

    public function clearStudentSelection(): void
    {
        $this->selectedStudentProfileIds = [];
        $this->resetValidation('selectedStudentProfileIds');
    }

    public function removeAllAssignedStudents(): void
    {
        $removedCount = DB::transaction(function (): int {
            $assignment = TeachingAssignment::findOrFail($this->assignmentId);
            $studentProfiles = $assignment->recommendedStudents()
                ->with('schoolClass')
                ->where('student_profiles.school_class_id', $assignment->school_class_id)
                ->orderBy('student_profiles.id')
                ->lockForUpdate()
                ->get();
            $assignedRepetitions = $this->assignedCompatibleRepetitionsForStudents($assignment, $studentProfiles);
            $assignedStudentUserIds = $assignedRepetitions
                ->flatMap(fn (ActivityRepetition $repetition) => $repetition->students->pluck('id'))
                ->unique();

            foreach ($assignedRepetitions as $repetition) {
                $repetition->students()->detach($repetition->students->pluck('id')->all());
            }

            return $assignedStudentUserIds->count();
        });

        if ($removedCount === 0) {
            Flux::toast(text: 'Non ci sono studenti assegnati da rimuovere.', variant: 'warning');

            return;
        }

        Flux::toast(
            text: $removedCount === 1
                ? 'Assegnazione rimossa.'
                : $removedCount.' assegnazioni rimosse.',
            variant: 'success'
        );
    }

    public function openAssignmentModal(int $studentProfileId): void
    {
        $assignment = TeachingAssignment::findOrFail($this->assignmentId);
        $studentProfile = $assignment->recommendedStudents()->with('schoolClass')->findOrFail($studentProfileId);
        $availableRepetitions = $this->availableRepetitions($assignment, $studentProfile)
            ->get(['activity_repetitions.id']);

        $this->resetValidation();
        $this->studentProfileIdsToAssign = [$studentProfile->id];
        $this->repetitionToAssign = $availableRepetitions->count() === 1
            ? $availableRepetitions->first()->id
            : null;
        $this->showAssignmentModal = true;
    }

    public function openBulkAssignmentModal(): void
    {
        $assignment = TeachingAssignment::findOrFail($this->assignmentId);
        $validated = $this->validate([
            'selectedStudentProfileIds' => ['required', 'array', 'min:1'],
            'selectedStudentProfileIds.*' => ['required', 'integer', 'distinct', 'exists:student_profiles,id'],
        ]);
        $selectedStudentProfileIds = collect($validated['selectedStudentProfileIds'])
            ->map(fn ($studentProfileId) => (int) $studentProfileId)
            ->values();

        $studentProfiles = $assignment->recommendedStudents()
            ->with('schoolClass')
            ->whereKey($selectedStudentProfileIds)
            ->get();

        if (
            $studentProfiles->count() !== $selectedStudentProfileIds->count()
            || $studentProfiles->contains(fn (StudentProfile $student) => $student->school_class_id !== $assignment->school_class_id)
        ) {
            throw ValidationException::withMessages([
                'selectedStudentProfileIds' => 'La selezione contiene studenti non segnalati per questa classe.',
            ]);
        }

        $assignedUserIds = $this->assignedCompatibleRepetitionsForStudents($assignment, $studentProfiles)
            ->flatMap(fn (ActivityRepetition $repetition) => $repetition->students->pluck('id'))
            ->unique();

        if ($studentProfiles->contains(fn (StudentProfile $student) => $assignedUserIds->contains($student->user_id))) {
            throw ValidationException::withMessages([
                'selectedStudentProfileIds' => 'La selezione include studenti già assegnati a un corso compatibile.',
            ]);
        }

        $firstStudent = $studentProfiles->first();
        abort_unless($firstStudent instanceof StudentProfile, 404);

        $availableRepetitions = $this->compatibleRepetitions($assignment, $firstStudent)
            ->get(['activity_repetitions.id']);

        $this->resetValidation();
        $this->studentProfileIdsToAssign = $studentProfiles->pluck('id')->map(fn ($id) => (int) $id)->all();
        $this->repetitionToAssign = $availableRepetitions->count() === 1
            ? $availableRepetitions->first()->id
            : null;
        $this->showAssignmentModal = true;
    }

    public function assignStudentToRepetition(): void
    {
        $validated = $this->validate([
            'repetitionToAssign' => ['required', 'integer', 'exists:activity_repetitions,id'],
        ], [], ['repetitionToAssign' => 'ripetizione']);

        abort_if($this->studentProfileIdsToAssign === [], 404);

        $studentProfileIds = array_values(array_unique(array_map('intval', $this->studentProfileIdsToAssign)));

        DB::transaction(function () use ($validated, $studentProfileIds): void {
            $assignment = TeachingAssignment::findOrFail($this->assignmentId);
            $studentProfiles = $assignment->recommendedStudents()
                ->with('schoolClass')
                ->whereKey($studentProfileIds)
                ->orderBy('student_profiles.id')
                ->lockForUpdate()
                ->get();

            if ($studentProfiles->count() !== count($studentProfileIds)) {
                throw ValidationException::withMessages([
                    'repetitionToAssign' => 'Uno o più studenti non risultano più segnalati per questa classe.',
                ]);
            }

            $repetition = ActivityRepetition::query()
                ->lockForUpdate()
                ->find($validated['repetitionToAssign']);

            if (! $repetition) {
                throw ValidationException::withMessages([
                    'repetitionToAssign' => 'Il corso selezionato non è più disponibile.',
                ]);
            }

            $firstStudent = $studentProfiles->first();

            if (
                ! $firstStudent instanceof StudentProfile
                || $studentProfiles->contains(fn (StudentProfile $student) => $student->school_class_id !== $assignment->school_class_id)
                || ! $this->compatibleRepetitions($assignment, $firstStudent)->whereKey($repetition->id)->exists()
            ) {
                throw ValidationException::withMessages([
                    'repetitionToAssign' => 'Il corso selezionato non è compatibile con tutti gli studenti.',
                ]);
            }

            $assignedUserIds = $this->assignedCompatibleRepetitionsForStudents($assignment, $studentProfiles)
                ->flatMap(fn (ActivityRepetition $assignedRepetition) => $assignedRepetition->students->pluck('id'))
                ->unique();

            if ($studentProfiles->contains(fn (StudentProfile $student) => $assignedUserIds->contains($student->user_id))) {
                throw ValidationException::withMessages([
                    'repetitionToAssign' => 'Uno o più studenti sono già assegnati a un corso compatibile per questa materia e classe.',
                ]);
            }

            foreach ($studentProfiles as $studentProfile) {
                $repetition->students()->attach($studentProfile->user_id, ['origin' => EnrollmentOrigin::STAFF->value]);
            }
        });

        $assignedCount = count($studentProfileIds);
        $this->showAssignmentModal = false;
        $this->selectedStudentProfileIds = array_values(array_filter(
            array_map('intval', $this->selectedStudentProfileIds),
            fn (int $selectedStudentProfileId) => ! in_array($selectedStudentProfileId, $studentProfileIds, true)
        ));
        $this->reset('studentProfileIdsToAssign', 'repetitionToAssign');
        $this->resetValidation();
        Flux::toast(
            text: $assignedCount === 1 ? 'Studente assegnato al corso.' : $assignedCount.' studenti assegnati al corso.',
            variant: 'success'
        );
    }

    public function removeStudentFromRepetition(int $studentProfileId): void
    {
        DB::transaction(function () use ($studentProfileId): void {
            $assignment = TeachingAssignment::findOrFail($this->assignmentId);
            $studentProfile = $assignment->recommendedStudents()
                ->with('schoolClass')
                ->lockForUpdate()
                ->findOrFail($studentProfileId);
            $repetition = $this->assignedCompatibleRepetitions($assignment, $studentProfile)
                ->orderBy('activity_repetitions.id')
                ->lockForUpdate()
                ->first();

            abort_unless($repetition !== null, 404);

            $repetition->students()->detach($studentProfile->user_id);
        });

        Flux::toast(text: 'Assegnazione rimossa.', variant: 'success');
    }

    public function with(): array
    {
        $assignment = TeachingAssignment::with(['teacherProfile.user', 'schoolClass', 'subject'])->findOrFail($this->assignmentId);

        $classStudents = StudentProfile::query()
            ->where('school_class_id', $assignment->school_class_id)
            ->with(['user', 'schoolClass'])
            ->get()
            ->filter(fn (StudentProfile $student) => $student->user !== null)
            ->sortBy([
                fn ($a, $b) => strcasecmp($a->user->surname, $b->user->surname),
                fn ($a, $b) => strcasecmp($a->user->name, $b->user->name),
            ]);

        $recommendedIds = $assignment->recommendedStudents()->pluck('student_profiles.id');
        $recommendedStudents = $classStudents->whereIn('id', $recommendedIds);
        $assignedRepetitionsByStudent = $recommendedStudents->mapWithKeys(
            fn (StudentProfile $student) => [$student->id => collect()]
        );

        $studentProfilesByUserId = $recommendedStudents->keyBy('user_id');
        $assignedRepetitions = $this->assignedCompatibleRepetitionsForStudents($assignment, $recommendedStudents);

        foreach ($assignedRepetitions as $repetition) {
            foreach ($repetition->students as $user) {
                $studentProfile = $studentProfilesByUserId->get($user->id);

                if ($studentProfile !== null) {
                    $assignedRepetitionsByStudent->get($studentProfile->id)->push($repetition);
                }
            }
        }

        $studentProfilesToAssign = collect();
        $availableRepetitions = collect();

        if ($this->showAssignmentModal && $this->studentProfileIdsToAssign !== []) {
            $studentProfilesToAssign = $assignment->recommendedStudents()
                ->with(['user', 'schoolClass'])
                ->whereKey($this->studentProfileIdsToAssign)
                ->get()
                ->sortBy([
                    fn ($studentA, $studentB) => strcasecmp($studentA->user->surname, $studentB->user->surname),
                    fn ($studentA, $studentB) => strcasecmp($studentA->user->name, $studentB->user->name),
                ])
                ->values();

            $firstStudentToAssign = $studentProfilesToAssign->first();

            if ($firstStudentToAssign instanceof StudentProfile) {
                $studentUserIdsToAssign = $studentProfilesToAssign->pluck('user_id');
                $availableRepetitions = $this->compatibleRepetitions($assignment, $firstStudentToAssign)
                    ->whereDoesntHave('students', fn (Builder $query) => $query->whereIn('users.id', $studentUserIdsToAssign))
                    ->with(['activity.remedialActivity.subject', 'activity.user', 'activity.secondaryUser', 'user', 'secondaryUser', 'repetitionSlots.scheduleSlot'])
                    ->withCount('students')
                    ->orderBy('activity_id')
                    ->orderBy('repetition')
                    ->orderBy('id')
                    ->get();
            }
        }

        return [
            'assignment' => $assignment,
            'recommendedStudents' => $recommendedStudents,
            'assignedRepetitionsByStudent' => $assignedRepetitionsByStudent,
            'assignedStudentsCount' => $assignedRepetitionsByStudent->filter(fn (Collection $repetitions) => $repetitions->isNotEmpty())->count(),
            'availableStudents' => $classStudents->whereNotIn('id', $recommendedIds),
            'studentProfilesToAssign' => $studentProfilesToAssign,
            'availableRepetitions' => $availableRepetitions,
        ];
    }
};
?>

<div class="flex flex-col gap-6">
    <div>
        <flux:link :href="route('admin.recovery-recommendations')" wire:navigate>Torna alle segnalazioni rinforzo</flux:link>
    </div>

    <div>
        <flux:heading size="xl" level="1">Studenti segnalati</flux:heading>
        <flux:subheading size="lg">
            {{ $assignment->teacherProfile?->user?->surname }} {{ $assignment->teacherProfile?->user?->name }}
            — {{ $assignment->subject?->description }} — {{ $assignment->schoolClass?->description }}
        </flux:subheading>
    </div>

    <flux:card>
        <form wire:submit="addStudent" class="flex items-end gap-3">
            <div class="flex-1">
                <flux:select wire:model="studentProfileToAdd" wire:key="add-student-select-{{ $recommendedStudents->count() }}" label="Aggiungi studente della classe">
                    <flux:select.option value="">Seleziona uno studente</flux:select.option>
                    @foreach ($availableStudents as $student)
                        <flux:select.option value="{{ $student->id }}" wire:key="available-{{ $student->id }}">{{ $student->user->surname }} {{ $student->user->name }}</flux:select.option>
                    @endforeach
                </flux:select>
            </div>
            <flux:button type="submit" variant="primary">Aggiungi</flux:button>
        </form>
    </flux:card>

    <flux:card>
        @if ($recommendedStudents->isNotEmpty())
            <div class="mb-4 flex flex-wrap items-center justify-between gap-3">
                <div class="flex flex-wrap items-center gap-2">
                    <flux:button type="button" size="sm" variant="ghost" wire:click="selectAllUnassignedStudents">
                        Seleziona tutti i non assegnati
                    </flux:button>
                    @if (count($selectedStudentProfileIds) > 0)
                        <flux:button type="button" size="sm" variant="ghost" wire:click="clearStudentSelection">
                            Deseleziona
                        </flux:button>
                    @endif
                    <flux:text>{{ count($selectedStudentProfileIds) }} selezionati</flux:text>
                </div>
                <div class="flex flex-wrap items-center gap-2">
                    <flux:button
                        type="button"
                        variant="primary"
                        icon="plus"
                        wire:click="openBulkAssignmentModal"
                        :disabled="count($selectedStudentProfileIds) === 0"
                    >
                        Assegna selezionati a un corso
                    </flux:button>
                    <flux:button
                        type="button"
                        variant="ghost"
                        icon="minus"
                        wire:click="removeAllAssignedStudents"
                        wire:confirm="Rimuovere tutti gli studenti già assegnati dai corsi compatibili per questa classe e materia?"
                        :disabled="$assignedStudentsCount === 0"
                    >
                        Rimuovi tutti gli studenti già assegnati
                    </flux:button>
                </div>
            </div>
            <flux:error name="selectedStudentProfileIds" />

            <flux:table>
                <flux:table.columns>
                    <flux:table.column>Seleziona</flux:table.column>
                    <flux:table.column>Studente</flux:table.column>
                    <flux:table.column>Stato assegnazione</flux:table.column>
                    <flux:table.column>Azioni</flux:table.column>
                </flux:table.columns>

                <flux:table.rows>
                    @foreach ($recommendedStudents as $student)
                        @php($assignedRepetitions = $assignedRepetitionsByStudent->get($student->id))
                        <flux:table.row wire:key="recommended-{{ $student->id }}">
                            <flux:table.cell>
                                <flux:checkbox
                                    wire:model.live="selectedStudentProfileIds"
                                    value="{{ $student->id }}"
                                    :disabled="$assignedRepetitions->isNotEmpty()"
                                    :aria-label="'Seleziona '.$student->user->surname.' '.$student->user->name"
                                />
                            </flux:table.cell>
                            <flux:table.cell>{{ $student->user->surname }} {{ $student->user->name }}</flux:table.cell>
                            <flux:table.cell>
                                @if ($assignedRepetitions->isNotEmpty())
                                    <div class="flex flex-wrap gap-1">
                                        @foreach ($assignedRepetitions as $repetition)
                                            <flux:badge size="sm" color="green">
                                                Assegnato: {{ $repetition->activity?->title ?? 'Attività' }} ·
                                                {{ filled($repetition->name) ? $repetition->name : ($repetition->repetition !== null ? 'Ripetizione '.$repetition->repetition : 'Ripetizione senza nome') }}
                                            </flux:badge>
                                        @endforeach
                                    </div>
                                @else
                                    <flux:text>Non assegnato</flux:text>
                                @endif
                            </flux:table.cell>
                            <flux:table.cell>
                                <div class="flex flex-wrap gap-2">
                                    @if ($assignedRepetitions->isNotEmpty())
                                        <flux:button size="sm" icon="minus" wire:key="assignment-action-{{ $student->id }}-remove" wire:click="removeStudentFromRepetition({{ $student->id }})" wire:confirm="Rimuovere lo studente dal corso?">
                                            Rimuovi assegnazione
                                        </flux:button>
                                    @else
                                        <flux:button size="sm" icon="plus" wire:key="assignment-action-{{ $student->id }}-add" wire:click="openAssignmentModal({{ $student->id }})">
                                            Assegna a un corso
                                        </flux:button>
                                    @endif
                                    <flux:button size="sm" variant="danger" wire:click="removeStudent({{ $student->id }})" wire:confirm="Rimuovere la segnalazione?">Rimuovi</flux:button>
                                </div>
                            </flux:table.cell>
                        </flux:table.row>
                    @endforeach
                </flux:table.rows>
            </flux:table>
        @else
            <flux:text>Nessuno studente segnalato.</flux:text>
        @endif
    </flux:card>

    <flux:modal wire:model.self="showAssignmentModal" class="md:w-3xl">
        <div class="space-y-5">
            <div>
                <flux:heading size="lg">Assegna a un corso</flux:heading>
                @if ($studentProfilesToAssign->count() === 1)
                    @php($studentToAssign = $studentProfilesToAssign->first())
                    <flux:text class="mt-1">
                        {{ $studentToAssign->user->surname }} {{ $studentToAssign->user->name }}
                        · {{ $studentToAssign->schoolClass?->description }}
                        · {{ $assignment->subject?->description }}
                    </flux:text>
                @elseif ($studentProfilesToAssign->isNotEmpty())
                    <flux:text class="mt-1">
                        {{ $studentProfilesToAssign->count() }} studenti selezionati
                        · {{ $assignment->schoolClass?->description }}
                        · {{ $assignment->subject?->description }}
                    </flux:text>
                    <ul class="mt-2 max-h-32 space-y-1 overflow-y-auto text-sm text-zinc-600 dark:text-zinc-300">
                        @foreach ($studentProfilesToAssign as $student)
                            <li wire:key="bulk-assignment-student-{{ $student->id }}">
                                {{ $student->user->surname }} {{ $student->user->name }}
                            </li>
                        @endforeach
                    </ul>
                @endif
            </div>

            @if ($availableRepetitions->isEmpty())
                <flux:text>Nessuna ripetizione di rinforzo compatibile trovata per materia, anno e indirizzo.</flux:text>
            @else
                <div class="space-y-3" role="radiogroup" aria-label="Ripetizioni compatibili">
                    @foreach ($availableRepetitions as $repetition)
                        @php($repetitionTeacher = $repetition->effectiveTeacher())
                        @php($repetitionSecondaryTeacher = $repetition->effectiveSecondaryTeacher())
                        <label wire:key="quick-repetition-{{ $repetition->id }}" class="flex cursor-pointer gap-3 rounded-xl border border-zinc-200 p-4 hover:bg-zinc-50 dark:border-zinc-700 dark:hover:bg-zinc-800">
                            <input type="radio" wire:model="repetitionToAssign" value="{{ $repetition->id }}" class="mt-1 size-4 shrink-0 accent-violet-600">
                            <span class="min-w-0 flex-1 space-y-1">
                                <span class="flex flex-wrap items-center justify-between gap-2">
                                    <span class="font-medium text-zinc-900 dark:text-white">
                                        {{ $repetition->activity->title }}
                                        · {{ filled($repetition->name) ? $repetition->name : ($repetition->repetition !== null ? 'Ripetizione '.$repetition->repetition : 'Ripetizione senza nome') }}
                                    </span>
                                    <span class="text-sm text-zinc-500 dark:text-zinc-400">
                                        {{ $repetition->students_count }} / {{ $repetition->max_students }} studenti
                                        @if ($studentProfilesToAssign->count() > 1)
                                            · dopo l'assegnazione: {{ $repetition->students_count + $studentProfilesToAssign->count() }}
                                        @endif
                                    </span>
                                </span>
                                <span class="block text-sm text-zinc-600 dark:text-zinc-300">
                                    Docente: {{ $repetitionTeacher ? $repetitionTeacher->surname.' '.$repetitionTeacher->name : 'Non assegnato' }}
                                    · Secondo docente: {{ $repetitionSecondaryTeacher ? $repetitionSecondaryTeacher->surname.' '.$repetitionSecondaryTeacher->name : 'Non assegnato' }}
                                    · Anno: {{ $repetition->activity->remedialActivity?->year ?? 'Tutti' }}
                                </span>
                                <span class="block text-sm text-zinc-500 dark:text-zinc-400">
                                    Orario:
                                    @forelse ($repetition->repetitionSlots as $slotAssignment)
                                        {{ $slotAssignment->scheduleSlot->dayName() }} {{ $slotAssignment->scheduleSlot->timeRange() }}{{ $loop->last ? '' : ' ·' }}
                                    @empty
                                        Non assegnato
                                    @endforelse
                                </span>
                                @if ($repetition->students_count >= $repetition->max_students)
                                    <flux:badge size="sm" color="amber">Capienza raggiunta</flux:badge>
                                @elseif ($repetition->students_count + $studentProfilesToAssign->count() > $repetition->max_students)
                                    <flux:badge size="sm" color="amber">La selezione supera la capienza</flux:badge>
                                @endif
                            </span>
                        </label>
                    @endforeach
                </div>
                <flux:text class="text-sm">È possibile assegnare anche oltre la capienza; il numero di studenti viene mostrato per verifica.</flux:text>
            @endif

            <flux:error name="repetitionToAssign" />

            <div class="flex justify-end gap-2">
                <flux:modal.close>
                    <flux:button variant="ghost">Annulla</flux:button>
                </flux:modal.close>
                <flux:button
                    type="button"
                    variant="primary"
                    wire:click="assignStudentToRepetition"
                    wire:loading.attr="disabled"
                    wire:target="assignStudentToRepetition"
                    :disabled="$availableRepetitions->isEmpty()"
                >
                    {{ $studentProfilesToAssign->count() > 1 ? 'Assegna '.$studentProfilesToAssign->count().' studenti' : 'Assegna' }}
                </flux:button>
            </div>
        </div>
    </flux:modal>
</div>
