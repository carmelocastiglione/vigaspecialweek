<x-layouts::auth.simple :title="'Manutenzione'">
    <div class="flex flex-col gap-4 text-center">
        <flux:heading level="1">Manutenzione in corso</flux:heading>
        <flux:text>
            L'applicazione è temporaneamente riservata agli amministratori. Riprova più tardi.
        </flux:text>

        @auth
            <form method="POST" action="{{ route('logout') }}">
                @csrf
                <flux:button type="submit">Esci</flux:button>
            </form>
        @else
            <flux:button variant="primary" :href="route('login')">
                Accesso amministratori
            </flux:button>
        @endauth
    </div>
</x-layouts::auth.simple>
