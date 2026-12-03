<?php

use App\Models\ScheduleSlot;
use Flux\Flux;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Livewire\Component;

new class extends Component
{
    public string $dayOfWeek = '1';

    public string $slotNumber = '';

    public string $startTime = '';

    public string $endTime = '';

    #[Locked]
    public ?int $editingSlotId = null;

    // Ogni richiesta Livewire, comprese le azioni, richiede il ruolo amministratore.
    public function boot(): void
    {
        abort_unless(auth()->user()?->hasRole('admin'), 403);
    }

    public function edit(int $id): void
    {
        $slot = ScheduleSlot::findOrFail($id);
        $this->editingSlotId = $slot->id;
        $this->dayOfWeek = (string) $slot->day_of_week;
        $this->slotNumber = (string) $slot->slot_number;
        $this->startTime = substr($slot->start_time, 0, 5);
        $this->endTime = substr($slot->end_time, 0, 5);
        $this->resetValidation();
    }

    public function save(): void
    {
        $this->validate([
            'dayOfWeek' => ['required', 'integer', Rule::in(array_keys(ScheduleSlot::DAYS))],
            'slotNumber' => [
                'required', 'integer', 'min:1', 'max:255',
                Rule::unique('schedule_slots', 'slot_number')
                    ->where('day_of_week', (int) $this->dayOfWeek)
                    ->ignore($this->editingSlotId),
            ],
            'startTime' => ['required', 'date_format:H:i'],
            'endTime' => ['required', 'date_format:H:i', 'after:startTime'],
        ], attributes: [
            'dayOfWeek' => 'giorno',
            'slotNumber' => 'numero slot',
            'startTime' => 'ora di inizio',
            'endTime' => 'ora di fine',
        ]);

        $overlaps = ScheduleSlot::query()
            ->where('day_of_week', (int) $this->dayOfWeek)
            ->when($this->editingSlotId, fn ($query, $id) => $query->whereKeyNot($id))
            ->where('start_time', '<', $this->endTime.':00')
            ->where('end_time', '>', $this->startTime.':00')
            ->exists();

        if ($overlaps) {
            throw ValidationException::withMessages([
                'startTime' => 'Lo slot si sovrappone a un altro slot dello stesso giorno.',
            ]);
        }

        $data = [
            'day_of_week' => (int) $this->dayOfWeek,
            'slot_number' => (int) $this->slotNumber,
            'start_time' => $this->startTime.':00',
            'end_time' => $this->endTime.':00',
        ];

        $isEditing = $this->editingSlotId !== null;
        if ($isEditing) {
            ScheduleSlot::findOrFail($this->editingSlotId)->update($data);
        } else {
            ScheduleSlot::create($data);
        }

        $this->cancelEdit();
        Flux::toast(text: $isEditing ? 'Slot aggiornato.' : 'Slot aggiunto.', variant: 'success');
    }

    public function cancelEdit(): void
    {
        $this->reset('slotNumber', 'startTime', 'endTime', 'editingSlotId');
        $this->resetValidation();
    }

    public function delete(int $id): void
    {
        $slot = ScheduleSlot::findOrFail($id);
        $plannedCount = $slot->repetitionSlots()->count();

        if ($plannedCount > 0) {
            Flux::toast(
                text: "Impossibile eliminare lo slot: è assegnato a {$plannedCount} ".($plannedCount === 1 ? 'ripetizione' : 'ripetizioni').'. Rimuovi prima le assegnazioni dalla pianificazione.',
                variant: 'danger',
            );

            return;
        }

        $slot->delete();

        if ($this->editingSlotId === $id) {
            $this->cancelEdit();
        }

        Flux::toast(text: 'Slot eliminato.', variant: 'success');
    }

    public function with(): array
    {
        return [
            'slotsByDay' => ScheduleSlot::query()
                ->withCount('repetitionSlots')
                ->orderBy('day_of_week')
                ->orderBy('slot_number')
                ->get()
                ->groupBy('day_of_week'),
        ];
    }
};
?>

<section class="w-full">
    @include('partials.settings-admin-heading')

    <flux:heading level="2" class="sr-only">Impostazioni amministrative</flux:heading>

    <x-pages::settings.admin.layout heading="Slot" subheading="Configura gli slot orari settimanali usati per pianificare i corsi.">
        <div class="space-y-6">
            <form wire:submit="save" class="space-y-4">
                <flux:select wire:model="dayOfWeek" label="Giorno">
                    @foreach (ScheduleSlot::DAYS as $number => $name)
                        <flux:select.option value="{{ $number }}">{{ $name }}</flux:select.option>
                    @endforeach
                </flux:select>
                <flux:input wire:model="slotNumber" type="number" min="1" max="255" label="Numero slot" />
                <div class="grid grid-cols-2 gap-4">
                    <flux:input wire:model="startTime" type="time" label="Inizio" />
                    <flux:input wire:model="endTime" type="time" label="Fine" />
                </div>
                <div class="flex gap-2">
                    <flux:button type="submit" variant="primary" wire:loading.attr="disabled" wire:target="save">
                        {{ $editingSlotId !== null ? 'Salva modifiche' : 'Aggiungi slot' }}
                    </flux:button>
                    @if ($editingSlotId !== null)
                        <flux:button type="button" wire:click="cancelEdit">Annulla</flux:button>
                    @endif
                </div>
            </form>

            @forelse ($slotsByDay as $day => $slots)
                <div wire:key="day-{{ $day }}" class="space-y-3 border-t border-zinc-200 pt-4 dark:border-zinc-700">
                    <flux:heading>{{ ScheduleSlot::DAYS[$day] }}</flux:heading>
                    @foreach ($slots as $slot)
                        <div wire:key="slot-{{ $slot->id }}" class="flex flex-wrap items-center justify-between gap-3">
                            <flux:text>
                                Slot {{ $slot->slot_number }} · {{ $slot->timeRange() }}
                                @if ($slot->repetition_slots_count > 0)
                                    <flux:badge size="sm" color="amber">In uso: {{ $slot->repetition_slots_count }}</flux:badge>
                                @endif
                            </flux:text>
                            <div class="flex gap-2">
                                <flux:button type="button" size="sm" wire:click="edit({{ $slot->id }})">Modifica</flux:button>
                                <flux:button type="button" size="sm" variant="danger" wire:click="delete({{ $slot->id }})" wire:confirm="{{ $slot->repetition_slots_count > 0 ? 'Questo slot è usato nella pianificazione e non potrà essere eliminato finché è assegnato. Continuare?' : 'Eliminare questo slot?' }}">Elimina</flux:button>
                            </div>
                        </div>
                    @endforeach
                </div>
            @empty
                <flux:text>Nessuno slot presente. Aggiungine uno per iniziare la pianificazione.</flux:text>
            @endforelse
        </div>
    </x-pages::settings.admin.layout>
</section>
