<?php

use App\Models\Department;
use App\Models\TeacherProfile;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

new class extends Component
{
    #[Title('Modifica Dipartimento')]
    public Department $department;
    public string $description = '';
    public ?string $internal_id = '';
    public ?string $responsibleId = null;

    #[Locked]
    public ?string $initialResponsibleId = null;

    public function mount(Department $department): void
    {
        $this->authorize('update', $department);
        $this->department = $department;
        $this->description = $department->description;
        $this->internal_id = $department->internal_id;
        $responsibleIds = $department->coordinators()->pluck('id');
        $this->responsibleId = $responsibleIds->count() > 1 ? 'multiple' : ($responsibleIds->isEmpty() ? null : (string) $responsibleIds->first());
        $this->initialResponsibleId = $this->responsibleId;
    }

    protected function rules(): array
    {
        return [
            'description' => ['required', 'string', 'max:255'],
            'internal_id' => ['nullable', 'string', 'max:10', 'unique:departments,internal_id,' . $this->department->id],
            'responsibleId' => $this->responsibleId === 'multiple' && $this->initialResponsibleId === 'multiple'
                ? ['in:multiple']
                : ['nullable', 'integer', 'exists:teacher_profiles,id'],
        ];
    }

    public function save(): void
    {
        $this->authorize('update', $this->department);
        
        $validated = $this->validate();

        DB::transaction(function () use ($validated): void {
            $department = Department::whereKey($this->department->getKey())->lockForUpdate()->firstOrFail();
            $responsibleId = filled($validated['responsibleId']) ? (string) $validated['responsibleId'] : null;

            if ($responsibleId !== $this->initialResponsibleId) {
                $responsible = $responsibleId === null ? null : TeacherProfile::whereKey($responsibleId)->lockForUpdate()->firstOrFail();

                if ($responsible?->responsibleDepartment && ! $responsible->responsibleDepartment->is($department)) {
                    $this->authorize('update', $responsible->responsibleDepartment);
                }

                $department->coordinators()
                    ->when($responsible, fn ($query) => $query->where('id', '!=', $responsible->id))
                    ->update(['responsible_department_id' => null]);

                $responsible?->update(['responsible_department_id' => $department->id]);
            }

            $department->update([
                'description' => $validated['description'],
                'internal_id' => filled($validated['internal_id']) ? $validated['internal_id'] : null,
            ]);
        });

        session()->flash('status', 'Dipartimento aggiornato con successo!');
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
        $this->authorize('update', $this->department);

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
        <flux:heading size="lg">Modifica Dipartimento</flux:heading>
        <p class="text-gray-600 mt-2">{{ $department->description }}</p>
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

            @include('pages.departments.responsible-field', ['currentDepartment' => $department, 'initialResponsibleId' => $initialResponsibleId])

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
                    Salva Modifiche
                </flux:button>
            </div>
        </form>
    </flux:card>
</div>