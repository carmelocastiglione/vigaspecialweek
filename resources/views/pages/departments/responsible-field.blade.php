<flux:field>
    <flux:label>Responsabile</flux:label>
    <flux:select wire:model="responsibleId">
        @if ($initialResponsibleId === 'multiple')
            <option value="multiple" disabled>Più responsabili (seleziona per modificare)</option>
        @endif
        <option value="">Nessuno</option>
        @foreach ($teachers as $teacher)
            <option value="{{ $teacher->id }}" wire:key="responsible-{{ $teacher->id }}">
                {{ $teacher->user->name }} {{ $teacher->user->surname }}@if ($teacher->responsibleDepartment && (! $currentDepartment || ! $teacher->responsibleDepartment->is($currentDepartment))) (responsabile di {{ $teacher->responsibleDepartment->description }})@endif
            </option>
        @endforeach
    </flux:select>
    <flux:error name="responsibleId" />
    @if ($teachers->isEmpty())
        <p class="text-sm text-gray-600 mt-2">Nessun docente disponibile.</p>
    @else
        <p class="text-sm text-gray-600 mt-2">Se il docente è responsabile di un altro dipartimento, verrà trasferito a questo dipartimento.</p>
    @endif
    @if ($initialResponsibleId === 'multiple')
        <p class="text-sm text-red-600 mt-2">Questo dipartimento ha più responsabili. Scegliendo un docente o Nessuno, le altre assegnazioni saranno rimosse.</p>
    @endif
</flux:field>
