<?php

use App\Models\SchoolClass;
use App\Models\StudentProfile;
use App\Models\User;
use App\Services\UserProfileManager;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Title;
use Livewire\Component;

new class extends Component
{
    #[Title('Gestione classe')]
    public SchoolClass $schoolClass;

    public ?int $studentProfileToAdd = null;

    public function mount(SchoolClass $schoolClass): void
    {
        $this->authorize('update', $schoolClass);
        $this->schoolClass = $schoolClass;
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
    <div class="mb-6 flex items-start justify-between gap-4">
        <div>
            <flux:heading size="lg">Gestione classe</flux:heading>
            <p class="text-gray-600 mt-2">{{ $schoolClass->description }}</p>
        </div>
        <flux:button href="{{ route('school-classes.edit', $schoolClass) }}" variant="ghost">Modifica dati classe</flux:button>
    </div>

    <flux:card>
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