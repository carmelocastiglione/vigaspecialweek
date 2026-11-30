<?php

use App\Models\Department;
use App\Models\TeacherProfile;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Title;
use Livewire\Component;

new class extends Component
{
    #[Title('Crea Nuovo Dipartimento')]
    public string $description = '';
    public ?string $internal_id = '';
    public ?string $responsibleId = null;

    protected function rules(): array
    {
        return [
            'description' => ['required', 'string', 'max:255'],
            'internal_id' => ['nullable', 'string', 'max:10', 'unique:departments,internal_id'],
            'responsibleId' => ['nullable', 'integer', 'exists:teacher_profiles,id'],
        ];
    }

    public function save(): void
    {
        $this->authorize('create', Department::class);
        
        $validated = $this->validate();

        DB::transaction(function () use ($validated): void {
            $responsible = filled($validated['responsibleId'])
                ? TeacherProfile::whereKey($validated['responsibleId'])->lockForUpdate()->firstOrFail()
                : null;

            if ($responsible?->responsibleDepartment) {
                $this->authorize('update', $responsible->responsibleDepartment);
            }

            $department = Department::create([
                'description' => $validated['description'],
                'internal_id' => filled($validated['internal_id']) ? $validated['internal_id'] : null,
            ]);

            $responsible?->update(['responsible_department_id' => $department->id]);
        });

        session()->flash('status', 'Dipartimento creato con successo!');
        $this->redirect(route('departments.index'));
    }

    protected function messages(): array
    {
        return [
            'responsibleId.integer' => 'Seleziona un docente valido.',
            'responsibleId.exists' => 'Il docente selezionato non esiste.',
        ];
    }

    public function with(): array
    {
        $this->authorize('create', Department::class);

        return [
            'teachers' => TeacherProfile::with(['user', 'responsibleDepartment'])->get()
                ->sortBy(fn (TeacherProfile $teacher) => mb_strtolower($teacher->user->surname.' '.$teacher->user->name)),
        ];
    }
};

?>

<div>
    <!-- Header -->
    <div class="mb-6">
        <flux:heading size="lg">Crea Nuovo Dipartimento</flux:heading>
        <p class="text-gray-600 mt-2">Compila il modulo per aggiungere un nuovo dipartimento</p>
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
                    placeholder="es. Italiano"
                />
                <flux:error name="description" />
            </flux:field>

            <!-- ID Interno -->
            <flux:field>
                <flux:label>ID Interno</flux:label>
                <flux:input 
                    wire:model="internal_id"
                    type="text"
                    placeholder="es. Dip1"
                />
                <flux:error name="internal_id" />
            </flux:field>

            @include('pages.departments.responsible-field', ['currentDepartment' => null, 'initialResponsibleId' => null])

            <!-- Pulsanti -->
            <div class="flex gap-3 justify-end pt-4 border-t">
                <flux:button 
                    href="{{ route('departments.index') }}"
                    variant="ghost"
                >
                    Annulla
                </flux:button>
                <flux:button 
                    type="submit"
                    variant="primary"
                >
                    Crea Dipartimento
                </flux:button>
            </div>
        </form>
    </flux:card>
</div>