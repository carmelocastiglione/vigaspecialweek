<?php

use App\Models\Deadline;
use Flux\Flux;
use Livewire\Attributes\Locked;
use Livewire\Component;

new class extends Component
{
    public string $title = '';

    public string $date = '';

    #[Locked]
    public ?int $editingDeadlineId = null;

    // Ogni richiesta Livewire, comprese le azioni, richiede il ruolo amministratore.
    public function boot(): void
    {
        abort_unless(auth()->user()?->hasRole('admin'), 403);
    }

    public function edit(int $id): void
    {
        $deadline = Deadline::findOrFail($id);
        $this->editingDeadlineId = $deadline->id;
        $this->title = $deadline->title;
        $this->date = $deadline->date->format('Y-m-d');
        $this->resetValidation();
    }

    public function save(): void
    {
        $this->title = trim($this->title);
        $data = $this->validate([
            'title' => ['required', 'string', 'max:255'],
            'date' => ['required', 'date_format:Y-m-d'],
        ]);

        $isEditing = $this->editingDeadlineId !== null;
        if ($isEditing) {
            Deadline::findOrFail($this->editingDeadlineId)->update($data);
        } else {
            Deadline::create($data);
        }

        $this->cancelEdit();
        Flux::toast(text: $isEditing ? 'Scadenza aggiornata.' : 'Scadenza aggiunta.', variant: 'success');
    }

    public function cancelEdit(): void
    {
        $this->reset('title', 'date', 'editingDeadlineId');
        $this->resetValidation();
    }

    public function delete(int $id): void
    {
        Deadline::findOrFail($id)->delete();

        if ($this->editingDeadlineId === $id) {
            $this->cancelEdit();
        }

        Flux::toast(text: 'Scadenza eliminata.', variant: 'success');
    }

    public function with(): array
    {
        return [
            'deadlines' => Deadline::query()->orderBy('date')->orderBy('id')->get(),
        ];
    }
};
?>

<section class="w-full">
    @include('partials.settings-admin-heading')

    <flux:heading level="2" class="sr-only">Impostazioni amministrative</flux:heading>

    <x-pages::settings.admin.layout heading="Impostazioni Generali" subheading="Modifica le impostazioni generali del sito">
        <!-- Scadenze informative condivise con tutti i ruoli -->
        <div class="space-y-6">
            <div>
                <flux:heading level="2">Scadenze informative</flux:heading>
                <flux:subheading>Queste date sono visibili a tutti i ruoli e non attivano o bloccano alcuna funzione.</flux:subheading>
            </div>

            <!-- Creazione e modifica della scadenza -->
            <form wire:submit="save" class="space-y-4">
                <flux:input wire:model="title" label="Titolo" maxlength="255" />
                <flux:input wire:model="date" type="date" label="Data" />
                <div class="flex gap-2">
                    <flux:button type="submit" variant="primary" wire:loading.attr="disabled" wire:target="save">
                        {{ $editingDeadlineId !== null ? 'Salva modifiche' : 'Aggiungi scadenza' }}
                    </flux:button>
                    @if ($editingDeadlineId !== null)
                        <flux:button type="button" wire:click="cancelEdit">Annulla</flux:button>
                    @endif
                </div>
            </form>

            <!-- Elenco ed eliminazione con conferma -->
            @forelse ($deadlines as $deadline)
                <div wire:key="deadline-{{ $deadline->id }}" class="flex flex-wrap items-center justify-between gap-3 border-t border-zinc-200 pt-4 dark:border-zinc-700">
                    <div>
                        <flux:heading>{{ $deadline->title }}</flux:heading>
                        <flux:text>{{ $deadline->date->format('d/m/Y') }}</flux:text>
                    </div>
                    <div class="flex gap-2">
                        <flux:button type="button" size="sm" wire:click="edit({{ $deadline->id }})">Modifica</flux:button>
                        <flux:button type="button" size="sm" variant="danger" wire:click="delete({{ $deadline->id }})" wire:confirm="Eliminare questa scadenza?">Elimina</flux:button>
                    </div>
                </div>
            @empty
                <flux:text>Nessuna scadenza presente. Aggiungine una per mostrarla nella dashboard.</flux:text>
            @endforelse
        </div>
    </x-pages::settings.admin.layout>
</section>