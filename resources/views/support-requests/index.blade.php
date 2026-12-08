<x-layouts::app title="Richieste supporto">
    <div class="flex flex-col gap-6">
        <div>
            <flux:heading size="xl" level="1">Richieste supporto</flux:heading>
            <flux:subheading>Gestisci le richieste degli utenti.</flux:subheading>
        </div>
        <flux:card>
            @if ($supportRequests->isNotEmpty())
                <flux:table>
                    <flux:table.columns>
                        <flux:table.column>Numero</flux:table.column>
                        <flux:table.column>Data</flux:table.column>
                        <flux:table.column>Categoria</flux:table.column>
                        <flux:table.column>Email</flux:table.column>
                        <flux:table.column>Stato</flux:table.column>
                        <flux:table.column>Incaricato</flux:table.column>
                        <flux:table.column></flux:table.column>
                    </flux:table.columns>
                    <flux:table.rows>
                        @foreach ($supportRequests as $supportRequest)
                            <flux:table.row>
                                <flux:table.cell>#{{ $supportRequest->id }}</flux:table.cell>
                                <flux:table.cell>{{ $supportRequest->created_at->format('d/m/Y H:i') }}</flux:table.cell>
                                <flux:table.cell>{{ \App\Models\SupportRequest::CATEGORIES[$supportRequest->category] }}</flux:table.cell>
                                <flux:table.cell>{{ $supportRequest->contact_email }}</flux:table.cell>
                                <flux:table.cell>
                                    <flux:badge size="sm" :color="match ($supportRequest->status) {
                                        'new' => 'red',
                                        'in_progress' => 'yellow',
                                        'resolved' => 'green',
                                    }">{{ \App\Models\SupportRequest::STATUSES[$supportRequest->status] }}</flux:badge>
                                </flux:table.cell>
                                <flux:table.cell>{{ $supportRequest->assignee ? $supportRequest->assignee->name.' '.$supportRequest->assignee->surname : 'Non assegnato' }}</flux:table.cell>
                                <flux:table.cell><flux:link :href="route('admin.support-requests.show', $supportRequest)" wire:navigate>Apri</flux:link></flux:table.cell>
                            </flux:table.row>
                        @endforeach
                    </flux:table.rows>
                </flux:table>
                @if ($supportRequests->hasPages())
                    <div class="mt-4 flex items-center justify-between gap-4">
                        @if ($supportRequests->onFirstPage())
                            <flux:button disabled>Precedente</flux:button>
                        @else
                            <flux:button :href="$supportRequests->previousPageUrl()" wire:navigate>Precedente</flux:button>
                        @endif
                        <flux:text>Pagina {{ $supportRequests->currentPage() }} di {{ $supportRequests->lastPage() }}</flux:text>
                        @if ($supportRequests->hasMorePages())
                            <flux:button :href="$supportRequests->nextPageUrl()" wire:navigate>Successiva</flux:button>
                        @else
                            <flux:button disabled>Successiva</flux:button>
                        @endif
                    </div>
                @endif
            @else
                <flux:text>Nessuna richiesta di supporto.</flux:text>
            @endif
        </flux:card>
    </div>
</x-layouts::app>
