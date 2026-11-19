{{-- Previous / month select / next. Expects $options (list of CarbonImmutable) and $month ('Y-m'); calls goToMonth(). --}}
@php($idx = collect($options)->search(fn ($m) => $m->format('Y-m') === $month))
@php($idx = $idx === false ? 0 : $idx)
<div class="flex items-center gap-1">
    <button type="button" data-page-loader wire:click="goToMonth('{{ ($options[$idx - 1] ?? null)?->format('Y-m') ?? $month }}')" @disabled($idx === 0) class="rounded-lg p-2 text-ink-dark hover:bg-ink-light disabled:opacity-30" aria-label="الشهر السابق"><x-lucide-chevron-right class="size-5" /></button>
    <select wire:change="goToMonth($event.target.value)" class="h-10 rounded-lg border-0 bg-transparent pl-8 text-base font-bold text-brand-dark focus:ring-2 focus:ring-brand-light" aria-label="اختيار الشهر">
        @foreach ($options as $opt)
            <option value="{{ $opt->format('Y-m') }}" @selected($opt->format('Y-m') === $month)>{{ $opt->translatedFormat('F Y') }}</option>
        @endforeach
    </select>
    <button type="button" data-page-loader wire:click="goToMonth('{{ ($options[$idx + 1] ?? null)?->format('Y-m') ?? $month }}')" @disabled($idx === count($options) - 1) class="rounded-lg p-2 text-ink-dark hover:bg-ink-light disabled:opacity-30" aria-label="الشهر التالي"><x-lucide-chevron-left class="size-5" /></button>
</div>
