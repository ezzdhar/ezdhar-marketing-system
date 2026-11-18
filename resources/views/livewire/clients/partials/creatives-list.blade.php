@php
    $filters = ['' => 'الكل', 'empty' => 'فاضي', 'late' => 'متأخر'];
    foreach (\App\Enums\CreativeStatus::cases() as $case) { $filters[$case->value] = $case->label(); }
@endphp
<div class="mb-4 flex flex-wrap gap-2" role="tablist" aria-label="فلتر الحالة">
    @foreach ($filters as $value => $label)
        <button type="button" wire:click="setListStatus('{{ $value }}')" role="tab" aria-selected="{{ $listStatus === $value ? 'true' : 'false' }}"
            @class(['rounded-lg px-3 py-1.5 text-xs transition', 'bg-brand text-white' => $listStatus === $value, 'bg-ink-light text-ink-dark-active hover:bg-ink-light-active' => $listStatus !== $value])>{{ $label }}</button>
    @endforeach
</div>

@if (empty($this->rows))
    <x-empty-state icon="search-x" title="مفيش حاجة بالفلتر ده في الشهر ده" />
@else
    <ul class="card divide-y divide-ink-light">
        @foreach ($this->rows as $row)
            @php($cr = $row['creative'])
            <li wire:key="row-{{ $cr ? 'c'.$cr->id : 's'.$row['slot']->id }}" class="flex flex-wrap items-center gap-x-4 gap-y-2 px-4 py-3 sm:flex-nowrap">
                <div class="w-28 shrink-0">
                    <p @class(['text-sm font-semibold', 'text-brand-dark' => $row['date']->equalTo($today)])>{{ $row['date']->translatedFormat('j F') }}</p>
                    <p class="text-xs text-ink-soft">{{ $row['date']->translatedFormat('l') }}</p>
                </div>
                <div class="min-w-0 flex-1">
                    @if ($cr)
                        <button type="button" wire:click="$dispatch('open-creative', { id: {{ $cr->id }} })" class="block max-w-full truncate text-start text-sm font-semibold text-ink hover:text-brand-dark">{{ $cr->title }}</button>
                        <p class="mt-0.5 flex items-center gap-1 text-xs text-ink-soft">
                            @if ($cr->isExtra())<x-lucide-sparkles class="size-3.5" /> إضافي @else بوست الخطة @endif
                            @if ($cr->admin) · {{ $cr->admin->name }} @endif
                        </p>
                    @else
                        <p class="text-sm text-ink-dark">بوست الخطة · <span class="text-ink-soft">لسه فاضي</span></p>
                    @endif
                </div>
                <div class="flex shrink-0 items-center gap-3">
                    @if ($cr)
                        <x-creative-status :creative="$cr" />
                    @elseif ($row['date']->lt($today))
                        <x-badge tone="danger" icon="clock-alert">متأخر</x-badge>
                    @elseif ($row['date']->lte($today->addDays(\App\Models\Creative::AT_RISK_DAYS)))
                        <x-badge tone="warning" icon="triangle-alert">قرّب ولسه</x-badge>
                    @endif
                    @if (! $cr && $canCreate)
                        <x-button size="sm" variant="secondary" icon="plus" wire:click="$dispatch('open-creative', { slotId: {{ $row['slot']->id }} })">أضف</x-button>
                    @endif
                </div>
            </li>
        @endforeach
    </ul>
@endif
