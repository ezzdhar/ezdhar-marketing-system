{{-- One creative in a calendar cell / day list. Expects $creative. --}}
<button type="button" wire:click="$dispatch('open-creative', { id: {{ $creative->id }} })" wire:key="cr-{{ $creative->id }}"
    title="{{ $creative->title }} — {{ $creative->status->label() }}"
    @class([
        'flex w-full items-start gap-1.5 rounded-md px-2 py-1.5 text-start text-xs transition',
        $creative->status->cardClasses(),
        'ring-2 ring-danger' => $creative->isLate(),
        'ring-2 ring-amber-400' => $creative->isAtRisk(),
    ])>
    @if ($creative->isExtra())
        <x-lucide-sparkles class="mt-0.5 size-3.5 shrink-0" />
    @else
        <x-dynamic-component :component="'lucide-'.$creative->status->icon()" class="mt-0.5 size-3.5 shrink-0" />
    @endif
    <span class="line-clamp-2 min-w-0 flex-1 break-words">{{ $creative->title }}</span>
</button>
