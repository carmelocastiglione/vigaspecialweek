<?php

use App\Models\SchoolClass;
use App\Models\TeacherProfile;
use App\Enums\Track;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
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

    public function with(): array
    {
        $this->authorize('update', $this->schoolClass);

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
</div>