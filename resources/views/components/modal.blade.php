{{-- Usage: <x-modal wire:model="showForm" title="..."> ... </x-modal> --}}
@props(['title' => null, 'maxWidth' => 'max-w-2xl'])
<div x-data="{ open: @entangle($attributes->wire('model')) }" x-show="open" x-cloak
     x-on:keydown.escape.window="open = false"
     class="fixed inset-0 z-50 overflow-y-auto bg-black/45"
     role="dialog" aria-modal="true" @if($title) aria-label="{{ $title }}" @endif>
    <div class="flex min-h-full items-end justify-center sm:items-center sm:p-6">
    <div x-show="open" x-transition.opacity.duration.150ms x-on:click.outside="open = false"
         class="w-full {{ $maxWidth }} rounded-t-3xl bg-white p-6 shadow-xl sm:rounded-3xl sm:p-8">
        <div class="mb-6 flex items-start justify-between gap-4">
            @if ($title)<h2 class="text-xl font-bold text-ink sm:text-2xl">{{ $title }}</h2>@endif
            <button type="button" x-on:click="open = false" class="-m-2 rounded-lg p-2 text-brand-darker hover:bg-ink-light" aria-label="إغلاق">
                <x-lucide-x class="size-6" />
            </button>
        </div>
        {{ $slot }}
    </div>
    </div>
</div>
