<?php

use App\Models\SchoolClass;
use App\Models\StudentProfile;
use App\Models\TeacherProfile;
use App\Models\User;
use App\Enums\Track;
use App\Services\UserProfileManager;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

new class extends Component
{
    #[Title('Modifica Classe')]
    public SchoolClass $schoolClass;
    public string $description = '';
    public ?string $internal_id = '';
    public int $year = 1;
    public string $section = '';
    public ?string $track = '';
    public ?string $coordinatorId = null;
    public ?int $studentProfileToAdd = null;

    #[Locked]
    public ?string $initialCoordinatorId = null;

    public function mount(SchoolClass $schoolClass): void
    {
        $this->authorize('update', $schoolClass);
        $this->schoolClass = $schoolClass;
        $this->description = $schoolClass->description;
        $this->internal_id = $schoolClass->internal_id;
        $this->year = $schoolClass->year;
        $this->section = $schoolClass->section;
        $this->track = $schoolClass->track?->value;
        $coordinatorIds = $schoolClass->coordinators()->pluck('id');
        $this->coordinatorId = $coordinatorIds->count() > 1 ? 'multiple' : ($coordinatorIds->isEmpty() ? null : (string) $coordinatorIds->first());
        $this->initialCoordinatorId = $this->coordinatorId;
    }

    protected function rules(): array
    {
        return [
            'description' => ['required', 'string', 'max:255'],
            'internal_id' => ['nullable', 'string', 'max:10', 'unique:school_classes,internal_id,' . $this->schoolClass->id],
            'year' => ['required', 'integer', 'min:1', 'max:5', Rule::unique('school_classes')->where('year', $this->year)->where('section', $this->section)->ignore($this->schoolClass->id)],
            'section' => ['required', 'string', 'max:2'],
            'track' => ['nullable', 'string', 'in:' . Track::values()],
            'coordinatorId' => $this->coordinatorId === 'multiple' && $this->initialCoordinatorId === 'multiple'
                ? ['in:multiple']
                : ['nullable', 'integer', 'exists:teacher_profiles,id'],
        ];
    }

    public function save(): void
    {
        $this->authorize('update', $this->schoolClass);
        
        $validated = $this->validate();

        DB::transaction(function () use ($validated): void {
            $schoolClass = SchoolClass::whereKey($this->schoolClass->getKey())->lockForUpdate()->firstOrFail();
            $coordinatorId = filled($validated['coordinatorId']) ? (string) $validated['coordinatorId'] : null;

            if ($coordinatorId !== $this->initialCoordinatorId) {
                $coordinator = $coordinatorId === null ? null : TeacherProfile::whereKey($coordinatorId)->lockForUpdate()->firstOrFail();

                if ($coordinator?->coordinatorClass && ! $coordinator->coordinatorClass->is($schoolClass)) {
                    $this->authorize('update', $coordinator->coordinatorClass);
                }

                $schoolClass->coordinators()
                    ->when($coordinator, fn ($query) => $query->where('id', '!=', $coordinator->id))
                    ->update(['coordinator_class_id' => null]);

                $coordinator?->update(['coordinator_class_id' => $schoolClass->id]);
            }

            $schoolClass->update([
                'description' => $validated['description'],
                'internal_id' => filled($validated['internal_id']) ? $validated['internal_id'] : null,
                'year' => $validated['year'],
                'section' => $validated['section'],
                'track' => filled($validated['track']) ? $validated['track'] : null,
            ]);
        });

        session()->flash('status', 'Classe aggiornata con successo!');
        $this->redirect(route('school-classes.index'));
    }

    protected function messages(): array
    {
        return [
            'year.unique' => 'Questa combinazione di anno e sezione esiste già.',
            'coordinatorId.integer' => 'Seleziona un docente valido.',
            'coordinatorId.exists' => 'Il docente selezionato non esiste.',
        ];
    }

    public function addStudent(): void
    {
        $this->authorize('update', $this->schoolClass);
        $this->resetValidation();
        $this->validate([
            'studentProfileToAdd' => ['required', 'integer', 'exists:student_profiles,id'],
        ], [], ['studentProfileToAdd' => 'alunno']);

        $this->changeStudentClass($this->studentProfileToAdd, true);
        $this->reset('studentProfileToAdd');
    }

    public function removeStudent(int $studentProfileId): void
    {
        $this->authorize('update', $this->schoolClass);
        $this->resetValidation();
        $this->changeStudentClass($studentProfileId, false);
    }

    private function changeStudentClass(int $studentProfileId, bool $add): void
    {
        DB::transaction(function () use ($studentProfileId, $add): void {
            $profile = StudentProfile::findOrFail($studentProfileId);
            $user = User::whereKey($profile->user_id)->lockForUpdate()->firstOrFail();
            $profile = StudentProfile::whereKey($studentProfileId)->where('user_id', $user->id)->lockForUpdate()->firstOrFail();
            $this->authorize('update', $user);

            if ($user->teacherProfile()->exists()) {
                throw ValidationException::withMessages(['profile.school_class_id' => 'Questo utente ha già due profili. Correggi i dati prima di modificarlo.']);
            }

            if ($add && (int) $profile->school_class_id === (int) $this->schoolClass->id) {
                throw ValidationException::withMessages(['studentProfileToAdd' => 'L’alunno appartiene già a questa classe.']);
            }

            if (! $add && (int) $profile->school_class_id !== (int) $this->schoolClass->id) {
                throw ValidationException::withMessages(['profile.school_class_id' => 'L’alunno non appartiene più a questa classe.']);
            }

            if ($add && $profile->schoolClass) {
                $this->authorize('update', $profile->schoolClass);
            }

            app(UserProfileManager::class)->save($user, 'student', [
                'school_class_id' => $add ? $this->schoolClass->id : null,
            ]);
        });
    }

    public function with(): array
    {
        $this->authorize('update', $this->schoolClass);

        return [
            'teachers' => TeacherProfile::with(['user', 'coordinatorClass'])->get()
                ->sortBy(fn (TeacherProfile $teacher) => mb_strtolower($teacher->user->surname.' '.$teacher->user->name)),
            'students' => $this->schoolClass->studentProfiles()->with('user')->get()
                ->sortBy(fn (StudentProfile $student) => mb_strtolower($student->user->surname.' '.$student->user->name)),
            'availableStudents' => StudentProfile::query()
                ->where(fn ($query) => $query->whereNull('school_class_id')->orWhere('school_class_id', '!=', $this->schoolClass->id))
                ->with(['user', 'schoolClass'])->get()
                ->sortBy(fn (StudentProfile $student) => mb_strtolower($student->user->surname.' '.$student->user->name)),
        ];
    }
};

?>

<div>
    <!-- Header -->
    <div class="mb-6">
        <flux:heading size="lg">Modifica Classe</flux:heading>
        <p class="text-gray-600 mt-2">{{ $schoolClass->description }}</p>
    </div>

    <!-- Form -->
    <flux:card>
        <form wire:submit="save" class="space-y-6">

            <!-- Descrizione -->
            <flux:field>
                <flux:label>Descrizione <span class="text-red-500 ml-1">*</span></flux:label>
                <flux:input 
                    wire:model="description"
                    type="text"
                    maxlength="255"
                    placeholder="es. 1A"
                />
                <flux:error name="description" />
            </flux:field>

            <!-- ID Interno -->
            <flux:field>
                <flux:label>ID Interno</flux:label>
                <flux:input 
                    wire:model="internal_id"
                    type="text"
                    placeholder="es. 1A"
                />
                <flux:error name="internal_id" />
            </flux:field>

            <!-- Anno -->
            <flux:field>
                <flux:label>Anno <span class="text-red-500 ml-1">*</span></flux:label>
                <flux:input 
                    wire:model="year"
                    type="number"
                    min="1"
                    max="5"
                    value="1"
                />
                <flux:error name="year" />
            </flux:field>

            <!-- Sezione -->
            <flux:field>
                <flux:label>Sezione <span class="text-red-500 ml-1">*</span></flux:label>
                <flux:input 
                    wire:model="section"
                    type="text"
                    maxlength="2"
                    placeholder="es. A"
                />
                <flux:error name="section" />
            </flux:field>

            <!-- Indirizzo -->
            <flux:field>
                <flux:label>Indirizzo <span class="text-red-500 ml-1">*</span></flux:label>
                <flux:select wire:model="track">
                    <option value="">Seleziona un indirizzo</option>
                    @foreach (Track::cases() as $track)
                        <option value="{{ $track->value }}">{{ $track->label() }}</option>
                    @endforeach
                </flux:select>
                <flux:error name="track" />
            </flux:field>

            <flux:field>
                <flux:label>Coordinatore</flux:label>
                <flux:select wire:model="coordinatorId">
                    @if ($initialCoordinatorId === 'multiple')
                        <option value="multiple" disabled>Più coordinatori (seleziona per modificare)</option>
                    @endif
                    <option value="">Nessuno</option>
                    @foreach ($teachers as $teacher)
                        <option value="{{ $teacher->id }}" wire:key="coordinator-{{ $teacher->id }}">
                            {{ $teacher->user->name }} {{ $teacher->user->surname }}@if ($teacher->coordinatorClass && ! $teacher->coordinatorClass->is($schoolClass)) (coordina {{ $teacher->coordinatorClass->description }})@endif
                        </option>
                    @endforeach
                </flux:select>
                <flux:error name="coordinatorId" />
                <p class="text-sm text-gray-600 mt-2">Se il docente coordina un'altra classe, verrà trasferito a questa classe.</p>
                @if ($initialCoordinatorId === 'multiple')
                    <p class="text-sm text-red-600 mt-2">Questa classe ha più coordinatori. Scegliendo un docente o Nessuno, le altre assegnazioni saranno rimosse.</p>
                @endif
            </flux:field>

            <!-- Pulsanti -->
            <div class="flex gap-3 justify-end pt-4 border-t">
                <flux:button 
                    href="{{ route('school-classes.index') }}"
                    variant="ghost"
                >
                    Annulla
                </flux:button>
                <flux:button 
                    type="submit"
                    variant="primary"
                >
                    Salva Modifiche
                </flux:button>
            </div>
        </form>
    </flux:card>

    <flux:card class="mt-6">
        <div class="space-y-4">
            <flux:heading size="md">Alunni della classe</flux:heading>
            <p class="text-sm text-gray-600">Le modifiche agli alunni vengono salvate immediatamente. Gli alunni selezionati da un'altra classe vengono trasferiti.</p>

            <form wire:submit="addStudent" class="flex flex-col gap-3 sm:flex-row sm:items-end">
                <div class="flex-1">
                    <flux:select wire:model="studentProfileToAdd" label="Aggiungi alunno">
                        <option value="">Seleziona un alunno</option>
                        @foreach ($availableStudents as $student)
                            <option value="{{ $student->id }}" wire:key="available-student-{{ $student->id }}">{{ $student->user->surname }} {{ $student->user->name }} — {{ $student->schoolClass?->description ?? 'Senza classe' }}</option>
                        @endforeach
                    </flux:select>
                    <flux:error name="studentProfileToAdd" />
                </div>
                <flux:button type="submit" variant="primary">Aggiungi</flux:button>
            </form>

            <flux:error name="profile.school_class_id" />

            @if ($students->isNotEmpty())
                <flux:table>
                    <flux:table.columns>
                        <flux:table.column>Alunno</flux:table.column>
                        <flux:table.column>Email</flux:table.column>
                        <flux:table.column>Azioni</flux:table.column>
                    </flux:table.columns>
                    <flux:table.rows>
                        @foreach ($students as $student)
                            <flux:table.row wire:key="class-student-{{ $student->id }}">
                                <flux:table.cell>{{ $student->user->surname }} {{ $student->user->name }}</flux:table.cell>
                                <flux:table.cell>{{ $student->user->email }}</flux:table.cell>
                                <flux:table.cell>
                                    <flux:button size="sm" variant="danger" wire:click="removeStudent({{ $student->id }})" wire:confirm="Rimuovere l'alunno dalla classe? L'account e il profilo saranno mantenuti.">Rimuovi</flux:button>
                                </flux:table.cell>
                            </flux:table.row>
                        @endforeach
                    </flux:table.rows>
                </flux:table>
            @else
                <flux:text>Nessun alunno in questa classe.</flux:text>
            @endif
        </div>
    </flux:card>
</div>