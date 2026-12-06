<?php

use App\Services\SettingsService;
use Flux\Flux;
use Livewire\Component;

new class extends Component
{
    public bool $maintenanceMode = false;

    public function boot(): void
    {
        abort_unless(auth()->user()?->hasRole('admin'), 403);
    }

    public function mount(SettingsService $settings): void
    {
        $this->maintenanceMode = $settings->isMaintenanceModeEnabled();
    }

    public function toggleMaintenanceMode(SettingsService $settings): void
    {
        $this->maintenanceMode = ! $settings->isMaintenanceModeEnabled();
        $settings->set(SettingsService::MAINTENANCE_MODE_KEY, $this->maintenanceMode);

        Flux::toast(
            text: $this->maintenanceMode
                ? 'Modalità manutenzione attivata.'
                : 'Modalità manutenzione disattivata.',
            variant: 'success',
        );
    }
};
?>

<section class="w-full">
    @include('partials.settings-admin-heading')

    <flux:heading level="2" class="sr-only">Impostazioni amministrative</flux:heading>

    <x-pages::settings.admin.layout heading="Impostazioni Generali" subheading="Modifica le impostazioni generali del sito">
        <div class="space-y-4">
            <flux:switch
                label="Modalità manutenzione"
                :description="$maintenanceMode
                    ? 'Attiva: accesso riservato agli amministratori.'
                    : 'Disattiva: accesso consentito agli utenti autorizzati.'"
                :checked="$maintenanceMode"
                wire:click="toggleMaintenanceMode"
                wire:confirm="{{ $maintenanceMode ? 'Disattivare la modalità manutenzione?' : 'Attivare la modalità manutenzione e bloccare gli utenti non amministratori?' }}"
                wire:loading.attr="disabled"
                wire:target="toggleMaintenanceMode"
            />
        </div>
    </x-pages::settings.admin.layout>
</section>