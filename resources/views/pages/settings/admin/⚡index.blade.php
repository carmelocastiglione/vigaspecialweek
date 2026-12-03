<?php

use Livewire\Component;

new class extends Component
{
    public function boot(): void
    {
        abort_unless(auth()->user()?->hasRole('admin'), 403);
    }
};
?>

<section class="w-full">
    @include('partials.settings-admin-heading')

    <flux:heading level="2" class="sr-only">Impostazioni amministrative</flux:heading>

    <x-pages::settings.admin.layout heading="Impostazioni Generali" subheading="Modifica le impostazioni generali del sito">
        <flux:text>Nessuna impostazione generale disponibile.</flux:text>
    </x-pages::settings.admin.layout>
</section>