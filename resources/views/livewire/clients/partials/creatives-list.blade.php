<div class="mb-4 flex flex-wrap gap-2" role="tablist" aria-label="فلتر الحالة">
    @foreach (\App\Livewire\Clients\Show::LIST_FILTERS as $value => $label)
        <button type="button" wire:click="setListStatus('{{ $value }}')" role="tab" aria-selected="{{ $listStatus === $value ? 'true' : 'false' }}"
            @class(['rounded-lg px-3 py-1.5 text-xs transition', 'bg-brand text-white' => $listStatus === $value, 'bg-ink-light text-ink-dark-active hover:bg-ink-light-active' => $listStatus !== $value])>{{ $label }}</button>
    @endforeach
</div>

@if (empty($this->rows))
    <x-empty-state icon="search-x" title="مفيش حاجة بالفلتر ده في الشهر ده" />
@else
    <ul class="card divide-y divide-ink-light">
        @foreach ($this->rows as $row)
            @php($ct = $row['content'])
            @php($cr = $row['creative'])
            <li wire:key="row-{{ $ct ? 'n'.$ct->id : ($cr ? 'c'.$cr->id : 's'.$row['slot']->id) }}" class="flex flex-wrap items-center gap-x-4 gap-y-2 px-4 py-3 sm:flex-nowrap">
                <div class="w-28 shrink-0">
                    <p @class(['text-sm font-semibold', 'text-brand-dark' => $row['date']->equalTo($today)])>{{ $row['date']->translatedFormat('j F') }}</p>
                    <p class="text-xs text-ink-soft">{{ $row['date']->translatedFormat('l') }}</p>
                </div>
                <div class="min-w-0 flex-1">
                    @if ($ct)
                        @if ($this->itemClickable($ct))
                            <button type="button" wire:click="openContent({{ $ct->id }})" class="block max-w-full truncate text-start text-sm font-semibold text-ink hover:text-brand-dark">{{ $ct->title }}</button>
                        @else
                            <p class="truncate text-sm font-semibold text-ink">{{ $ct->title }}</p>
                        @endif
                        <p class="mt-0.5 flex flex-wrap items-center gap-1 text-xs text-ink-soft">
                            @if ($ct->isExtra())<x-lucide-sparkles class="size-3.5" /> إضافي @else بوست الخطة @endif
                            · <x-dynamic-component :component="'lucide-'.$ct->type->icon()" class="size-3.5" /> {{ $ct->type->label() }}
                            @if ($ct->writer) · {{ $ct->writer->name }} @endif
                            @if ($ct->designer) · {{ $ct->designer->name }} @endif
                        </p>
                    @elseif ($cr)
                        <button type="button" wire:click="$dispatch('open-creative', { id: {{ $cr->id }} })" class="block max-w-full truncate text-start text-sm font-semibold text-ink hover:text-brand-dark">{{ $cr->title }}</button>
                        <p class="mt-0.5 text-xs text-ink-soft">كرييتف قديم من غير كونتنت</p>
                    @else
                        <p class="text-sm text-ink-dark">بوست الخطة · <span class="text-ink-soft">لسه مفيش كونتنت</span></p>
                    @endif
                </div>
                <div class="flex shrink-0 items-center gap-3">
                    @if ($ct)
                        @php([$stageLabel, $stageTone, $stageIcon] = $ct->stageInfo())
                        @if ($ct->isLate())<x-badge tone="danger" icon="clock-alert">متأخر</x-badge>@endif
                        <x-badge :tone="$stageTone" :icon="$stageIcon">{{ $stageLabel }}</x-badge>
                    @elseif ($cr)
                        <x-creative-status :creative="$cr" />
                    @elseif ($row['date']->lt($today))
                        <x-badge tone="danger" icon="clock-alert">متأخر</x-badge>
                    @elseif ($row['date']->lte($today->addDays(\App\Models\Creative::AT_RISK_DAYS)))
                        <x-badge tone="warning" icon="triangle-alert">قرّب ولسه</x-badge>
                    @endif
                    @if (! $ct && ! $cr && $canPlan && $row['date']->gte($today))
                        <x-button size="sm" variant="secondary" icon="plus" wire:click="emptySlot({{ $row['slot']->id }})">اطلب كونتنت</x-button>
                    @endif
                </div>
            </li>
        @endforeach
    </ul>
@endif
