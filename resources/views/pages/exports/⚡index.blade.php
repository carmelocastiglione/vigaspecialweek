<?php

use App\Services\CsvExportService;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Esportazioni')] class extends Component
{
    public function with(CsvExportService $exporter): array
    {
        $exports = [];
        foreach ($exporter->types() as $type) {
            $exports[$type] = $exporter->info($type) + $exporter->counts($type);
        }

        return ['exports' => $exports];
    }
};
?>

<div>
    <div class="mb-6">
        <flux:heading size="xl">Esportazioni</flux:heading>
        <flux:subheading>Scarica i dati in formato CSV (separatore «;»), utilizzando gli identificativi importati.</flux:subheading>
    </div>

    <div class="grid gap-4 md:grid-cols-2">
        @foreach ($exports as $type => $item)
            <flux:card wire:key="export-type-{{ $type }}">
                <div class="flex flex-wrap items-start justify-between gap-4">
                    <div class="space-y-2">
                        <flux:heading size="lg">{{ $item['label'] }}</flux:heading>
                        <flux:text>{{ $item['description'] }}</flux:text>
                        <flux:text>{{ $item['exportable'] }} {{ $item['exportable'] === 1 ? 'riga esportabile' : 'righe esportabili' }}</flux:text>
                        <flux:text class="font-mono text-xs">{{ implode(';', $item['headers']) }}</flux:text>
                        @if ($item['skipped'] > 0)
                            <flux:badge color="amber">{{ $item['skipped'] }} {{ $item['skipped'] === 1 ? 'riga esclusa' : 'righe escluse' }} per identificativi mancanti</flux:badge>
                        @endif
                    </div>
                    <flux:button :href="route('exports.download', $type)" icon="arrow-down-tray" :disabled="$item['exportable'] === 0">Scarica CSV</flux:button>
                </div>
            </flux:card>
        @endforeach
    </div>
</div>
