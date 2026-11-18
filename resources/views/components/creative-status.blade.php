{{-- Status badge for a creative, plus the computed "late" / "at risk" flags. --}}
@props(['creative'])
<span class="inline-flex flex-wrap items-center gap-1.5">
    <x-badge :tone="$creative->status->tone()" :icon="$creative->status->icon()">{{ $creative->status->label() }}</x-badge>
    @if ($creative->isLate())
        <x-badge tone="danger" icon="clock-alert">متأخر</x-badge>
    @elseif ($creative->isAtRisk())
        <x-badge tone="warning" icon="triangle-alert">قرّب ولسه</x-badge>
    @endif
</span>
