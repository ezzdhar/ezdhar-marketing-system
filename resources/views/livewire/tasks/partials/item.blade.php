{{-- One queue item. Expects $item, $n (1-based), $count, $locked; $lead adds the order buttons, otherwise the employee's open button. --}}
@php([$kindLabel, $kindIcon] = \App\Services\TaskQueue::KINDS[$item['kind']])
<li wire:key="q-{{ $item['key'] }}" @class([
    'card flex flex-wrap items-center gap-4 p-4 sm:flex-nowrap',
    'border-brand ring-2 ring-brand-light' => $n === 1,
    'opacity-70' => $locked,
])>
    <span @class([
        'grid size-10 shrink-0 place-items-center rounded-full text-sm font-bold',
        'bg-brand text-white' => $n === 1,
        'bg-ink-light text-ink-dark-active' => $n !== 1,
    ])>{{ $n }}</span>
    <div class="min-w-0 flex-1">
        <div class="mb-1 flex flex-wrap items-center gap-2 text-xs text-ink-soft">
            <span class="inline-flex items-center gap-1"><x-dynamic-component :component="'lucide-'.$kindIcon" class="size-3.5" /> {{ $kindLabel }}</span>
            @if ($item['client'])<span>·</span><span class="font-semibold text-brand-dark">{{ $item['client'] }}</span>@endif
            @if ($item['date'])<span>·</span><span>{{ $item['date']->translatedFormat('l j F') }}</span>@endif
        </div>
        <p class="truncate text-base font-semibold text-ink">{{ $item['title'] }}</p>
        @if ($item['returned'])
            <p class="mt-1 line-clamp-2 text-sm text-danger-dark"><x-lucide-message-square-warning class="inline size-4" /> رجعلك: {{ $item['reason'] }}</p>
        @else
            <p class="mt-1 text-sm text-ink-dark">{{ $item['action'] }}</p>
        @endif
    </div>
    <div class="flex w-full flex-wrap items-center justify-between gap-2 sm:w-auto sm:justify-end">
        @if ($item['returned'])<x-badge tone="danger" icon="rotate-ccw">رجع تعديل</x-badge>@endif
        @if ($n === 1)<x-badge tone="success" icon="play">عليه الدور</x-badge>@endif
        @if ($lead ?? false)
            <div class="flex items-center gap-1" role="group" aria-label="الترتيب">
                <button type="button" wire:click="move('{{ $item['key'] }}', 'top')" @disabled($n === 1) class="rounded-lg p-2 text-ink-dark hover:bg-brand-light hover:text-brand-dark disabled:opacity-30" title="خليه الأول" aria-label="خليه الأول"><x-lucide-chevrons-up class="size-5" /></button>
                <button type="button" wire:click="move('{{ $item['key'] }}', 'up')" @disabled($n === 1) class="rounded-lg p-2 text-ink-dark hover:bg-ink-light disabled:opacity-30" title="لفوق" aria-label="لفوق"><x-lucide-chevron-up class="size-5" /></button>
                <button type="button" wire:click="move('{{ $item['key'] }}', 'down')" @disabled($n === $count) class="rounded-lg p-2 text-ink-dark hover:bg-ink-light disabled:opacity-30" title="لتحت" aria-label="لتحت"><x-lucide-chevron-down class="size-5" /></button>
            </div>
        @elseif ($locked)
            <span class="inline-flex items-center gap-1 text-xs text-ink-soft"><x-lucide-lock class="size-4" /> مستني اللي قبله</span>
        @elseif ($item['kind'] === 'task')
            <x-button size="sm" icon="play" wire:click="openMine({{ $item['id'] }})">ابدأ</x-button>
        @else
            <x-button size="sm" icon="play" :href="$item['url']">ابدأ</x-button>
        @endif
    </div>
</li>
