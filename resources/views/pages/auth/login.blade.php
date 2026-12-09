<x-layouts::auth :title="'Entra'">
    <div class="flex flex-col gap-6">
        <x-auth-header :title="'Entra nel tuo account'" :description="'Usa le credenziali Google per accedere'" />

        <!-- Session Status -->
        <x-auth-session-status class="text-center" :status="session('status')" :error="session('error')" />

        <flux:button variant="primary" class="w-full" href="{{ route('auth.google.redirect') }}">Entra con Google</flux:button>
        <flux:text class="text-center">
            Accesso per tutti gli account <span class="font-bold">issvigano.org</span>
        </flux:text>

        <flux:separator text="OPPURE" />

        <div class="text-center">
            <flux:link :href="route('auth.email')">Entra con email e password</flux:link>
            <p class="text-sm text-zinc-600 dark:text-zinc-400">(solo per amministratori)</p>
        </div>

        <div class="rounded-lg bg-violet-100 p-4 text-center dark:bg-violet-900/30">
            <flux:link :href="route('support-requests.create', ['category' => 'login'])">Problemi di accesso?</flux:link>
        </div>
    </div>
</x-layouts::auth>