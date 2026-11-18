<div>
    <x-page-header title="السجل" subtitle="كل اللي حصل على الكرييتفس: مين عمل إيه وإمتى." />

    <div class="mb-6 grid gap-4 sm:grid-cols-3">
        <x-select label="العميل" wire:model.live="clientFilter">
            <option value="">كل العملاء</option>
            @foreach ($this->clientOptions as $id => $name)
                <option value="{{ $id }}">{{ $name }}</option>
            @endforeach
        </x-select>
        <x-select label="الشخص" wire:model.live="userFilter">
            <option value="">الكل</option>
            @foreach ($this->userOptions as $id => $name)
                <option value="{{ $id }}">{{ $name }}</option>
            @endforeach
        </x-select>
        <x-select label="نوع الحدث" wire:model.live="type">
            <option value="">كل الأحداث</option>
            @foreach (\App\Livewire\Activity\Index::TYPES as $key => [$label])
                <option value="{{ $key }}">{{ $label }}</option>
            @endforeach
        </x-select>
    </div>

    @if ($events->isEmpty())
        <x-empty-state icon="history" title="مفيش أحداث" :description="$clientFilter !== '' || $userFilter !== '' || $type !== '' ? 'جرّب تغيّر الفلتر.' : 'أول ما حد يعمل كرييتف أو يبعته للموافقة هيظهر هنا.'" />
    @else
        <ul class="card divide-y divide-ink-light px-5 sm:px-6">
            @foreach ($events as $event)
                @include('livewire.activity.partials.event', ['event' => $event])
            @endforeach
        </ul>
        @include('livewire.partials.pager', ['paginator' => $events])
    @endif
</div>
