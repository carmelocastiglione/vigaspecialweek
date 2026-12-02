@props(['title', 'description', 'createRoute' => null, 'createLabel' => null])
<div class="flex items-start justify-between mb-6">
    <div>
        <flux:heading size="xl" level="1">{{ $title }}</flux:heading>
        <flux:subheading size="lg" class="mb-6">{{ $description }}</flux:subheading>
    </div>
    <div class="flex flex-wrap justify-end gap-2">
        @if ($createRoute)
            <flux:button href="{{ route($createRoute) }}" icon="plus">
                {{ $createLabel }}
            </flux:button>
        @endif
        {{ $actions ?? '' }}
    </div>
</div>