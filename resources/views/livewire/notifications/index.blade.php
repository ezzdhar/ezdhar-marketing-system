<div>
    <x-page-header title="الإشعارات">
        <x-slot:actions>
            @if ($unreadCount)
                <x-button variant="neutral" size="sm" wire:click="markAllRead" loading="markAllRead" icon="check-check">علّم الكل كمقروء</x-button>
            @endif
        </x-slot:actions>
    </x-page-header>

    <div class="mb-6 flex gap-2" role="tablist">
        <button type="button" wire:click="$set('unread', false)" role="tab" aria-selected="{{ $unread ? 'false' : 'true' }}" @class(['rounded-lg px-3.5 py-1.5 text-xs transition', 'bg-brand text-white' => ! $unread, 'bg-ink-light text-ink-dark-active hover:bg-ink-light-active' => $unread])>الكل</button>
        <button type="button" wire:click="$set('unread', true)" role="tab" aria-selected="{{ $unread ? 'true' : 'false' }}" @class(['rounded-lg px-3.5 py-1.5 text-xs transition', 'bg-brand text-white' => $unread, 'bg-ink-light text-ink-dark-active hover:bg-ink-light-active' => ! $unread])>غير المقروء ({{ $unreadCount }})</button>
    </div>

    @if ($notes->isEmpty())
        <x-empty-state icon="bell-off" :title="$unread ? 'مفيش إشعارات جديدة' : 'لا توجد إشعارات حاليًا'" description="الإشعارات بتوصلك لما حد يبعت أو يوافق أو يطلب تعديل أو ينشر." />
    @else
        <ul class="card divide-y divide-ink-light overflow-hidden">
            @foreach ($notes as $note)
                <li wire:key="n-{{ $note->id }}">
                    <button type="button" wire:click="open({{ $note->id }})" @class(['flex w-full items-start gap-3 px-5 py-4 text-right transition hover:bg-ink-light/60', 'bg-brand-light/50' => ! $note->read_at])>
                        <span @class(['mt-2 size-2 shrink-0 rounded-full', 'bg-brand' => ! $note->read_at, 'bg-transparent' => $note->read_at])></span>
                        <span class="min-w-0 flex-1">
                            <span class="block text-sm leading-relaxed text-ink">{{ $note->title }}</span>
                            <span class="mt-0.5 block text-xs text-ink-muted" title="{{ $note->created_at->timezone(config('app.timezone'))->format('Y-m-d H:i') }}">{{ $note->created_at->diffForHumans() }}</span>
                        </span>
                        @if ($note->url)<x-lucide-chevron-left class="mt-1.5 size-4 shrink-0 text-ink-muted" />@endif
                    </button>
                </li>
            @endforeach
        </ul>
        @include('livewire.partials.pager', ['paginator' => $notes])
    @endif
</div>
