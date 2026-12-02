<?php

use App\Models\SchoolClass;
use App\Models\TeacherProfile;
use App\Enums\Track;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Title;
use Livewire\Component;
use Illuminate\Validation\Rule;

new class extends Component
{
    #[Title('Crea Nuova Classe')]
    public string $description = '';
    public ?string $internal_id = '';
    public int $year = 1;
    public string $section = '';
    public ?string $track = '';
    public ?string $coordinatorId = null;

    protected function rules(): array
    {
        return [
            'description' => ['required', 'string', 'max:255'],
            'internal_id' => ['nullable', 'string', 'max:10', 'unique:school_classes,internal_id'],
            'year' => ['required', 'integer', 'min:1', 'max:5', Rule::unique('school_classes')->where('year', $this->year)->where('section', $this->section)],
            'section' => ['required', 'string', 'max:2'],
            'track' => ['nullable', 'string', 'in:' . Track::values()],
            'coordinatorId' => ['nullable', 'integer', 'exists:teacher_profiles,id'],
        ];
    }

    public function save(): void
    {
        $this->authorize('create', SchoolClass::class);
        
        $validated = $this->validate();

        DB::transaction(function () use ($validated): void {
            $coordinator = filled($validated['coordinatorId'])
                ? TeacherProfile::whereKey($validated['coordinatorId'])->lockForUpdate()->firstOrFail()
                : null;

            if ($coordinator?->coordinatorClass) {
                $this->authorize('update', $coordinator->coordinatorClass);
            }

            $schoolClass = SchoolClass::create([
                'description' => $validated['description'],
                'internal_id' => filled($validated['internal_id']) ? $validated['internal_id'] : null,
                'year' => $validated['year'],
                'section' => $validated['section'],
                'track' => filled($validated['track']) ? $validated['track'] : null,
            ]);

            $coordinator?->update(['coordinator_class_id' => $schoolClass->id]);
        });

        session()->flash('status', 'Classe creata con successo!');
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

    public function with(): array
    {
        $this->authorize('create', SchoolClass::class);

        return [
            'teachers' => TeacherProfile::with(['user', 'coordinatorClass'])->get()
                ->sortBy(fn (TeacherProfile $teacher) => mb_strtolower($teacher->user->surname.' '.$teacher->user->name)),
        ];
    }
};

?>

<div>
    <!-- Header -->
    <div class="mb-6">
        <flux:heading size="lg">Crea Nuova Classe</flux:heading>
        <p class="text-gray-600 mt-2">Compila il modulo per aggiungere una nuova classe</p>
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
                    placeholder="es. 3I"
                />
                <flux:error name="description" />
            </flux:field>

            <!-- ID Interno -->
            <flux:field>
                <flux:label>ID Interno</flux:label>
                <flux:input 
                    wire:model="internal_id"
                    type="text"
                    placeholder="es. 3I"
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
                    placeholder="es. I"
                />
                <flux:error name="section" />
            </flux:field>

            <!-- Indirizzo -->
            <flux:field>
                <flux:label>Indirizzo</flux:label>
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
                    <option value="">Nessuno</option>
                    @foreach ($teachers as $teacher)
                        <option value="{{ $teacher->id }}" wire:key="coordinator-{{ $teacher->id }}">
                            {{ $teacher->user->name }} {{ $teacher->user->surname }}@if ($teacher->coordinatorClass) (coordina {{ $teacher->coordinatorClass->description }})@endif
                        </option>
                    @endforeach
                </flux:select>
                <flux:error name="coordinatorId" />
                @if ($teachers->isEmpty())
                    <p class="text-sm text-gray-600 mt-2">Nessun docente disponibile.</p>
                @else
                    <p class="text-sm text-gray-600 mt-2">Se il docente coordina un'altra classe, verrà trasferito a questa classe.</p>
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
                    Crea Classe
                </flux:button>
            </div>
        </form>
    </flux:card>
</div>