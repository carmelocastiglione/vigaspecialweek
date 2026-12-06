@props([
    'title',
    'description',
    'createRoute' => null,
    'createLabel' => null,
    'eyebrow' => null,
    'variant' => 'default',
])

@if ($variant === 'soft')
    <header {{ $attributes->merge(['class' => 'rounded-2xl border border-violet-100 bg-violet-50/70 px-6 py-5 dark:border-violet-900/50 dark:bg-violet-950/20']) }}>
        <div class="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
            <div class="flex flex-col gap-3">
                @if ($eyebrow)
                    <p class="text-xs font-semibold uppercase tracking-[0.2em] text-violet-600 dark:text-violet-300">{{ $eyebrow }}</p>
                @endif
                <h1 class="text-4xl font-bold tracking-tight text-zinc-900 dark:text-white sm:text-5xl">
                    {{ $title }}<span class="text-violet-600 dark:text-violet-400">.</span>
                </h1>
                <p class="max-w-2xl text-base leading-7 text-zinc-600 dark:text-zinc-300 sm:text-lg">{{ $description }}</p>
            </div>
            @if ($createRoute || isset($actions))
                <div class="flex shrink-0 flex-wrap justify-end gap-2">
                    @if ($createRoute)
                        <flux:button href="{{ route($createRoute) }}" icon="plus">
                            {{ $createLabel }}
                        </flux:button>
                    @endif
                    {{ $actions ?? '' }}
                </div>
            @endif
        </div>
    </header>
@else
    <div {{ $attributes->merge(['class' => 'mb-6 flex items-start justify-between']) }}>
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
@endif