{{-- Desktop / tablet: month grid --}}
<div class="hidden overflow-hidden rounded-2xl border border-ink-light-active md:block">
    <div class="grid grid-cols-7 bg-ink-light/70 text-center text-xs font-semibold text-ink-dark-active">
        @foreach (['السبت', 'الأحد', 'الاثنين', 'الثلاثاء', 'الأربعاء', 'الخميس', 'الجمعة'] as $dayName)
            <div class="py-3">{{ $dayName }}</div>
        @endforeach
    </div>
    @foreach ($this->calendar['weeks'] as $week)
        <div class="grid grid-cols-7 border-t border-ink-light-active">
            @foreach ($week as $cell)
                @php($isToday = $cell['date']->equalTo($today))
                <div wire:key="d-{{ $cell['date']->toDateString() }}" @class([
                    'group min-h-28 min-w-0 space-y-1.5 border-l border-ink-light-active p-2 last:border-l-0',
                    'bg-white' => $cell['inMonth'],
                    'bg-ink-light/40' => ! $cell['inMonth'],
                ])>
                    <div class="flex items-center justify-between">
                        <span @class([
                            'inline-grid size-7 place-items-center rounded-full text-xs',
                            'bg-brand font-bold text-white' => $isToday,
                            'text-ink' => ! $isToday && $cell['inMonth'],
                            'text-ink-muted' => ! $cell['inMonth'],
                        ])>{{ $cell['date']->day }}</span>
                        @if ($canCreate && $cell['inMonth'])
                            <button type="button" wire:click="$dispatch('open-creative', { date: '{{ $cell['date']->toDateString() }}' })"
                                class="rounded-md p-1 text-ink-muted opacity-0 transition hover:bg-brand-light hover:text-brand-dark focus:opacity-100 group-hover:opacity-100"
                                title="كرييتف إضافي يوم {{ $cell['date']->translatedFormat('j F') }}" aria-label="كرييتف إضافي يوم {{ $cell['date']->translatedFormat('j F') }}">
                                <x-lucide-plus class="size-4" />
                            </button>
                        @endif
                    </div>
                    @if ($cell['slot'])
                        @if ($cell['slot']->creative)
                            @include('livewire.clients.partials.creative-chip', ['creative' => $cell['slot']->creative])
                        @else
                            @include('livewire.clients.partials.empty-slot', ['slot' => $cell['slot']])
                        @endif
                    @endif
                    @foreach ($cell['extras'] as $extra)
                        @include('livewire.clients.partials.creative-chip', ['creative' => $extra])
                    @endforeach
                </div>
            @endforeach
        </div>
    @endforeach
</div>

{{-- Mobile: list of days that have something --}}
<ul class="card divide-y divide-ink-light md:hidden">
    @foreach ($this->calendar['days'] as $cell)
        <li class="px-4 py-3" wire:key="md-{{ $cell['date']->toDateString() }}">
            <div class="mb-2 flex items-center justify-between">
                <span @class(['text-sm font-semibold', 'text-brand-dark' => $cell['date']->equalTo($today)])>{{ $cell['date']->translatedFormat('l j F') }}</span>
                @if ($canCreate)
                    <button type="button" wire:click="$dispatch('open-creative', { date: '{{ $cell['date']->toDateString() }}' })" class="rounded-md p-1 text-ink-dark hover:bg-brand-light" aria-label="كرييتف إضافي يوم {{ $cell['date']->translatedFormat('j F') }}"><x-lucide-plus class="size-4" /></button>
                @endif
            </div>
            <div class="space-y-1.5">
                @if ($cell['slot'])
                    @if ($cell['slot']->creative)
                        @include('livewire.clients.partials.creative-chip', ['creative' => $cell['slot']->creative])
                    @else
                        @include('livewire.clients.partials.empty-slot', ['slot' => $cell['slot']])
                    @endif
                @endif
                @foreach ($cell['extras'] as $extra)
                    @include('livewire.clients.partials.creative-chip', ['creative' => $extra])
                @endforeach
            </div>
        </li>
    @endforeach
</ul>
