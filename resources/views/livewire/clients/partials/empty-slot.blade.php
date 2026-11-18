{{-- A plan day with no creative yet. Expects $slot, $canCreate, $today. --}}
@php($late = $slot->date->lt($today))
@php($risk = ! $late && $slot->date->lte($today->addDays(\App\Models\Creative::AT_RISK_DAYS)))
@if ($canCreate)
    <button type="button" wire:click="$dispatch('open-creative', { slotId: {{ $slot->id }} })"
        @class([
            'flex w-full items-center gap-1.5 rounded-md border border-dashed px-2 py-1.5 text-start text-xs transition hover:border-brand hover:bg-brand-light hover:text-brand-dark',
            'border-danger text-danger-dark' => $late,
            'border-amber-400 text-amber-900' => $risk,
            'border-ink-muted text-ink-dark' => ! $late && ! $risk,
        ])>
        <x-lucide-plus class="size-3.5 shrink-0" /> <span>بوست الخطة</span>
        @if ($late)<span class="ms-auto font-semibold">متأخر</span>@endif
    </button>
@else
    <div @class([
        'flex items-center gap-1.5 rounded-md border border-dashed px-2 py-1.5 text-xs',
        'border-danger text-danger-dark' => $late,
        'border-amber-400 text-amber-900' => $risk,
        'border-ink-light-active text-ink-dark-active' => ! $late && ! $risk,
    ])>
        <x-lucide-circle-dashed class="size-3.5 shrink-0" /> <span>بوست الخطة · فاضي</span>
        @if ($late)<span class="ms-auto font-semibold">متأخر</span>@endif
    </div>
@endif
