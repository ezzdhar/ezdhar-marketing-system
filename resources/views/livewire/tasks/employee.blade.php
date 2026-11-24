@php($e = $this->employee)
<div>
    <div class="mb-6 flex flex-wrap items-start justify-between gap-4 lg:min-h-11 lg:pl-16">
        <div class="flex items-center gap-3">
            <a href="{{ route('tasks.index') }}" wire:navigate.hover class="grid size-10 shrink-0 place-items-center rounded-full bg-ink-light text-ink-dark-active hover:bg-ink-light-active" aria-label="رجوع للتاسكات"><x-lucide-arrow-right class="size-5" /></a>
            <x-avatar :user="$e" />
            <div>
                <h1 class="text-xl font-bold text-ink sm:text-2xl">تاسكات {{ $e->name }}</h1>
                <p class="text-sm text-ink-soft">{{ $e->roleTitle() }}{{ $e->active ? '' : ' · موقوف' }}</p>
            </div>
        </div>
        <x-button icon="plus" wire:click="newTask({{ $e->id }})">تاسك جديد</x-button>
    </div>

    <p class="mb-4 rounded-xl bg-cream/70 p-3 text-sm text-brand-darker">
        رتّب بالأسهم: {{ $e->name }} مش هيقدر يبدأ غير في رقم 1. أي حاجة ترجع تعديل بتطلع أول القايمة لوحدها.
    </p>

    @if ($this->queue->isEmpty())
        <x-empty-state icon="list-checks" title="مفيش تاسكات عليه دلوقتي" />
    @else
        <ul class="space-y-3">
            @foreach ($this->queue as $i => $item)
                @include('livewire.tasks.partials.item', ['item' => $item, 'n' => $i + 1, 'count' => $this->queue->count(), 'locked' => false, 'lead' => true])
            @endforeach
        </ul>
    @endif

    @if ($this->submitted->isNotEmpty())
        <section class="mt-8">
            <h2 class="mb-3 text-base font-bold text-ink">سلّمها ومستنية مراجعتك</h2>
            <ul class="space-y-2">
                @foreach ($this->submitted as $t)
                    <li wire:key="s-{{ $t->id }}" class="card flex items-center gap-3 p-3 text-sm">
                        <x-lucide-hourglass class="size-4 text-amber-700" />
                        <span class="flex-1 truncate">{{ $t->title }}{{ $t->client ? ' · '.$t->client->name : '' }}</span>
                        <x-button size="sm" icon="eye" wire:click="openTask({{ $t->id }})">مراجعة</x-button>
                    </li>
                @endforeach
            </ul>
        </section>
    @endif

    @if ($this->done->isNotEmpty())
        <details class="card mt-8 p-4">
            <summary class="cursor-pointer text-sm font-semibold text-ink">تاسكات منفصلة خلصت ({{ $this->done->count() }})</summary>
            <ul class="mt-3 space-y-2 text-sm">
                @foreach ($this->done as $t)
                    <li class="flex items-center gap-2" wire:key="d-{{ $t->id }}"><x-lucide-circle-check-big class="size-4 text-brand" /> <button type="button" wire:click="openTask({{ $t->id }})" class="truncate hover:text-brand-dark">{{ $t->title }}</button> <span class="text-xs text-ink-soft">· {{ $t->done_at?->translatedFormat('j F') }}</span></li>
                @endforeach
            </ul>
        </details>
    @endif

    @include('livewire.tasks.partials.task-form')
    @include('livewire.tasks.partials.task-review')
</div>
