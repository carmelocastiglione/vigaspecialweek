@php
    $roleLabels = ['admin' => 'Admin', 'teacher' => 'Docente', 'student' => 'Studente'];
@endphp

<flux:field>
    <flux:label>Ruoli</flux:label>

    <flux:callout icon="information-circle" class="mt-2">
        <flux:callout.text>I ruoli Docente e Studente non sono assegnabili manualmente: vengono assegnati solo creando il relativo utente (Nuovo Docente o Nuovo Studente) e non possono essere modificati in seguito.</flux:callout.text>
    </flux:callout>

    <div class="flex flex-wrap gap-x-6 gap-y-3 mt-4">
        @foreach ($roles as $role)
            @if (in_array($role->name, ['student', 'teacher'], true))
                <flux:checkbox
                    :checked="in_array($role->name, $fixedRoles, true)"
                    disabled
                    label="{{ $roleLabels[$role->name] }}"
                    wire:key="role-{{ $role->id }}"
                />
            @else
                <flux:checkbox
                    wire:model="roles"
                    value="{{ $role->id }}"
                    label="{{ $roleLabels[$role->name] ?? ucfirst($role->name) }}"
                    wire:key="role-{{ $role->id }}"
                />
            @endif
        @endforeach
    </div>
    <flux:error name="roles" />
</flux:field>