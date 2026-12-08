<div class="mx-auto flex w-full max-w-2xl flex-col gap-6">
    <div>
        <flux:heading size="xl" level="1">Richiesta di supporto</flux:heading>
        <flux:subheading>Descrivi il problema e indica un indirizzo email a cui possiamo contattarti.</flux:subheading>
    </div>

    @if (session()->has('support_request_reference'))
        <flux:callout variant="success" icon="check-circle">
            <flux:callout.text>Richiesta inviata. Il numero di riferimento è #{{ session('support_request_reference') }}.</flux:callout.text>
        </flux:callout>
    @endif

    <form method="POST" action="{{ route('support-requests.store') }}" class="flex flex-col gap-4">
        @csrf

        <flux:input name="contact_email" type="email" label="Email di contatto" :value="old('contact_email', auth()->user()?->email)" maxlength="255" required />
        <flux:select name="category" label="Categoria" required>
            <option value="">Seleziona una categoria</option>
            @foreach (\App\Models\SupportRequest::CATEGORIES as $value => $label)
                <option value="{{ $value }}" @selected(old('category', request('category')) === $value)>{{ $label }}</option>
            @endforeach
        </flux:select>
        <flux:textarea name="description" label="Descrizione del problema" rows="6" maxlength="5000" required>{{ old('description') }}</flux:textarea>
        <flux:text size="sm">Non inserire password o codici di accesso nella richiesta.</flux:text>
        <flux:button type="submit" variant="primary">Invia richiesta</flux:button>
    </form>
</div>
