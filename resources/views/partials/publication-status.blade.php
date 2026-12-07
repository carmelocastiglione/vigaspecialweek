<flux:callout :icon="$published ? 'check-circle' : 'exclamation-triangle'" :color="$published ? 'green' : 'yellow'">
    <flux:callout.text>
        {{ $label }}: {{ $published ? 'pubblicazione attiva' : 'non pubblicato' }}.
        <flux:link :href="route('settings.admin.publication')" wire:navigate>Impostazioni di pubblicazione</flux:link>
    </flux:callout.text>
</flux:callout>
