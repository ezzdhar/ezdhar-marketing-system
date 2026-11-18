{{-- Previous / next for a simplePaginate() result inside a Livewire component using WithPagination. --}}
@if ($paginator->hasPages())
    <nav class="mt-6 flex items-center justify-between gap-3" aria-label="الصفحات">
        @if ($paginator->onFirstPage())
            <span></span>
        @else
            <x-button variant="neutral" size="sm" wire:click="previousPage" loading="previousPage" icon="chevron-right">الأحدث</x-button>
        @endif
        <span class="text-xs text-ink-soft">صفحة {{ $paginator->currentPage() }}</span>
        @if ($paginator->hasMorePages())
            <x-button variant="neutral" size="sm" wire:click="nextPage" loading="nextPage">الأقدم <x-lucide-chevron-left class="size-5" /></x-button>
        @else
            <span></span>
        @endif
    </nav>
@endif
