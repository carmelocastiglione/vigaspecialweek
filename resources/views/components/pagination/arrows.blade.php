@if ($paginator->hasPages())
    <nav role="navigation" aria-label="Pagination Navigation" class="flex justify-end border-t border-zinc-100 pt-2 dark:border-zinc-700">
        <div class="flex items-center gap-1">
            @if ($paginator->onFirstPage())
                <button type="button" disabled aria-label="{{ __('pagination.previous') }}" class="flex size-6 cursor-not-allowed items-center justify-center rounded-md text-zinc-300 dark:text-zinc-600">
                    <flux:icon.chevron-left variant="micro" />
                </button>
            @else
                <button type="button" wire:click="previousPage('{{ $paginator->getPageName() }}')" wire:loading.attr="disabled" rel="prev" aria-label="{{ __('pagination.previous') }}" class="flex size-6 items-center justify-center rounded-md text-zinc-500 hover:bg-zinc-100 hover:text-zinc-800 dark:text-zinc-300 dark:hover:bg-white/10 dark:hover:text-white">
                    <flux:icon.chevron-left variant="micro" />
                </button>
            @endif

            @if ($paginator->hasMorePages())
                <button type="button" wire:click="nextPage('{{ $paginator->getPageName() }}')" wire:loading.attr="disabled" rel="next" aria-label="{{ __('pagination.next') }}" class="flex size-6 items-center justify-center rounded-md text-zinc-500 hover:bg-zinc-100 hover:text-zinc-800 dark:text-zinc-300 dark:hover:bg-white/10 dark:hover:text-white">
                    <flux:icon.chevron-right variant="micro" />
                </button>
            @else
                <button type="button" disabled rel="next" aria-label="{{ __('pagination.next') }}" class="flex size-6 cursor-not-allowed items-center justify-center rounded-md text-zinc-300 dark:text-zinc-600">
                    <flux:icon.chevron-right variant="micro" />
                </button>
            @endif
        </div>
    </nav>
@endif
