<?php

use App\Models\Faq;
use Flux\Flux;
use Livewire\Attributes\Locked;
use Livewire\Component;

new class extends Component
{
    public string $question = '';

    public string $answer = '';

    #[Locked]
    public ?int $editingFaqId = null;

    public function boot(): void
    {
        abort_unless(auth()->user()?->hasRole('admin'), 403);
    }

    public function edit(int $id): void
    {
        $faq = Faq::findOrFail($id);
        $this->editingFaqId = $faq->id;
        $this->question = $faq->question;
        $this->answer = $faq->answer;
        $this->resetValidation();
    }

    public function save(): void
    {
        $this->question = trim($this->question);
        $this->answer = trim($this->answer);
        $data = $this->validate([
            'question' => ['required', 'string', 'max:255'],
            'answer' => ['required', 'string'],
        ]);

        $isEditing = $this->editingFaqId !== null;
        if ($isEditing) {
            Faq::findOrFail($this->editingFaqId)->update($data);
        } else {
            Faq::create($data);
        }

        $this->cancelEdit();
        Flux::toast(text: $isEditing ? 'FAQ aggiornata.' : 'FAQ aggiunta.', variant: 'success');
    }

    public function cancelEdit(): void
    {
        $this->reset('question', 'answer', 'editingFaqId');
        $this->resetValidation();
    }

    public function delete(int $id): void
    {
        Faq::findOrFail($id)->delete();

        if ($this->editingFaqId === $id) {
            $this->cancelEdit();
        }

        Flux::toast(text: 'FAQ eliminata.', variant: 'success');
    }

    public function with(): array
    {
        return [
            'faqs' => Faq::query()->orderBy('id')->get(),
        ];
    }
};
?>

<section class="w-full">
    @include('partials.settings-admin-heading')

    <flux:heading level="2" class="sr-only">Impostazioni amministrative</flux:heading>

    <x-pages::settings.admin.layout heading="FAQ" subheading="Gestisci le domande e le risposte visibili nella homepage.">
        <div class="space-y-6">
            <form wire:submit="save" class="space-y-4">
                <flux:input wire:model="question" label="Domanda" maxlength="255" />
                <flux:textarea wire:model="answer" label="Risposta" rows="6" />
                <div class="flex gap-2">
                    <flux:button type="submit" variant="primary" wire:loading.attr="disabled" wire:target="save">
                        {{ $editingFaqId !== null ? 'Salva modifiche' : 'Aggiungi FAQ' }}
                    </flux:button>
                    @if ($editingFaqId !== null)
                        <flux:button type="button" wire:click="cancelEdit">Annulla</flux:button>
                    @endif
                </div>
            </form>

            @forelse ($faqs as $faq)
                <div wire:key="faq-{{ $faq->id }}" class="flex flex-col items-start gap-3 border-t border-zinc-200 pt-4 dark:border-zinc-700">
                    <div class="min-w-0">
                        <flux:heading>{{ $faq->question }}</flux:heading>
                        <flux:text>{{ $faq->answer }}</flux:text>
                    </div>
                    <div class="flex gap-2">
                        <flux:button type="button" size="sm" wire:click="edit({{ $faq->id }})">Modifica</flux:button>
                        <flux:button type="button" size="sm" variant="danger" wire:click="delete({{ $faq->id }})" wire:confirm="Eliminare questa FAQ?">Elimina</flux:button>
                    </div>
                </div>
            @empty
                <flux:text>Nessuna FAQ presente. Aggiungine una per mostrarla nella homepage.</flux:text>
            @endforelse
        </div>
    </x-pages::settings.admin.layout>
</section>