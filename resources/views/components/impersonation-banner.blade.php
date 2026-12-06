<div class="border-b-4 border-yellow-600 bg-yellow-50 dark:bg-yellow-950">
    <div class="mx-auto flex max-w-7xl flex-wrap items-center justify-between gap-3 px-4 py-3 sm:px-6 lg:px-8">
        <p class="text-sm font-medium text-yellow-900 dark:text-yellow-100">
            Stai impersonificando <strong>{{ auth()->user()->name }} {{ auth()->user()->surname }}</strong>.
        </p>
        <form method="POST" action="{{ route('admin.impersonate.stop') }}">
            @csrf
            <flux:button type="submit" size="sm">Torna al mio account</flux:button>
        </form>
    </div>
</div>
