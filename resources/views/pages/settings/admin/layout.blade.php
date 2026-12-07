<div class="flex items-start max-md:flex-col">
    <div class="me-10 w-full pb-4 md:w-[220px]">
        <flux:navlist aria-label="{{ __('Settings') }}">
            <flux:navlist.item :href="route('settings.admin.index')" :current="request()->routeIs('settings.admin.index')" wire:navigate>Generali</flux:navlist.item>
            <flux:navlist.item :href="route('settings.admin.publication')" :current="request()->routeIs('settings.admin.publication')" wire:navigate>Pubblicazione</flux:navlist.item>
            <flux:navlist.item :href="route('settings.admin.deadlines')" :current="request()->routeIs('settings.admin.deadlines')" wire:navigate>Scadenze</flux:navlist.item>
            <flux:navlist.item :href="route('settings.admin.faqs')" :current="request()->routeIs('settings.admin.faqs')" wire:navigate>FAQ</flux:navlist.item>
            <flux:navlist.item :href="route('settings.admin.slots')" :current="request()->routeIs('settings.admin.slots')" wire:navigate>Slot</flux:navlist.item>
        </flux:navlist>
    </div>

    <flux:separator class="md:hidden" />

    <div class="flex-1 self-stretch max-md:pt-6">
        <flux:heading>{{ $heading ?? '' }}</flux:heading>
        <flux:subheading>{{ $subheading ?? '' }}</flux:subheading>

        <div class="mt-5 w-full max-w-lg">
            {{ $slot }}
        </div>
    </div>
</div>
