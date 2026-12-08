<x-layouts::app title="Richiesta supporto">
    <div class="flex max-w-3xl flex-col gap-6">
        <flux:link :href="route('admin.support-requests.index')" wire:navigate>Torna alle richieste</flux:link>
        <flux:heading size="xl" level="1">Richiesta #{{ $supportRequest->id }}</flux:heading>

        @if (session('status'))
            <flux:callout variant="success" icon="check-circle"><flux:callout.text>{{ session('status') }}</flux:callout.text></flux:callout>
        @endif

        <flux:card class="flex flex-col gap-3">
            <flux:text>Data: {{ $supportRequest->created_at->format('d/m/Y H:i') }}</flux:text>
            <flux:text>Categoria: {{ \App\Models\SupportRequest::CATEGORIES[$supportRequest->category] }}</flux:text>
            <flux:text>Email di contatto: {{ $supportRequest->contact_email }}</flux:text>
            <flux:text>Utente: {{ $supportRequest->user ? $supportRequest->user->name.' '.$supportRequest->user->surname : 'Non autenticato o utente eliminato' }}</flux:text>
            <flux:heading>Descrizione</flux:heading>
            <flux:text class="whitespace-pre-wrap">{{ $supportRequest->description }}</flux:text>
        </flux:card>

        <flux:card>
            <form method="POST" action="{{ route('admin.support-requests.update', $supportRequest) }}" class="flex flex-col gap-4">
                @csrf
                @method('PATCH')
                <flux:select name="status" label="Stato" required>
                    @foreach (\App\Models\SupportRequest::STATUSES as $value => $label)
                        <option value="{{ $value }}" @selected(old('status', $supportRequest->status) === $value)>{{ $label }}</option>
                    @endforeach
                </flux:select>
                <flux:select name="assigned_to" label="Admin incaricato">
                    <option value="">Non assegnato</option>
                    @foreach ($admins as $admin)
                        <option value="{{ $admin->id }}" @selected((string) old('assigned_to', $supportRequest->assigned_to) === (string) $admin->id)>{{ $admin->name }} {{ $admin->surname }}</option>
                    @endforeach
                </flux:select>
                <flux:textarea name="internal_notes" label="Note interne" rows="5" maxlength="5000">{{ old('internal_notes', $supportRequest->internal_notes) }}</flux:textarea>
                <flux:button type="submit" variant="primary">Salva</flux:button>
            </form>
        </flux:card>
    </div>
</x-layouts::app>
