{{-- One day of month-board: its plan slot, then extra contents and legacy creatives. --}}
@if ($cell['slot'])
    @if ($cell['slot']->content)
        @include('livewire.partials.month-board-item', ['content' => $cell['slot']->content])
    @elseif ($cell['slot']->creative)
        @include('livewire.clients.partials.creative-chip', ['creative' => $cell['slot']->creative])
    @else
        @php($slot = $cell['slot'])
        @php($late = $slot->date->lt($today))
        @php($risk = ! $late && $slot->date->lte($today->addDays(\App\Models\Creative::AT_RISK_DAYS)))
        @if ($canFill && ! $late)
            <button type="button" wire:click="emptySlot({{ $slot->id }})"
                @class([
                    'flex w-full items-center gap-1.5 rounded-md border border-dashed px-2 py-1.5 text-start text-xs transition hover:border-brand hover:bg-brand-light hover:text-brand-dark',
                    'border-amber-400 text-amber-900' => $risk,
                    'border-ink-muted text-ink-dark' => ! $risk,
                ])>
                <x-lucide-plus class="size-3.5 shrink-0" /> <span>{{ $fillLabel ?? 'بوست الخطة' }}</span>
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
    @endif
@endif
@foreach ($cell['contents'] as $content)
    @include('livewire.partials.month-board-item', ['content' => $content])
@endforeach
@foreach ($cell['legacy'] as $extra)
    @include('livewire.clients.partials.creative-chip', ['creative' => $extra])
@endforeach
