<div x-data="{ open: false }" class="relative" wire:poll.60s>
    <button type="button" x-on:click="open = !open" class="relative rounded-lg p-2 text-ink-dark-active hover:bg-ink-light lg:grid lg:size-11 lg:place-items-center lg:rounded-lg lg:border lg:border-ink-light-active/70 lg:bg-white lg:p-0 lg:hover:bg-ink-light" aria-label="الإشعارات{{ $this->unread ? ' ('.$this->unread.' جديدة)' : '' }}">
        <x-lucide-bell class="size-6" />
        @if ($this->unread)
            <span class="absolute right-1 top-1 grid min-w-4 place-items-center rounded-full bg-brand px-1 text-[10px] font-bold leading-4 text-white">{{ $this->unread > 9 ? '9+' : $this->unread }}</span>
        @endif
    </button>
    <div x-show="open" x-cloak x-on:click.outside="open = false" x-transition.origin.top.left
         class="absolute left-0 top-12 z-30 w-[min(22rem,calc(100vw-2rem))] overflow-hidden rounded-2xl bg-white shadow-[0_8px_32px_rgba(0,0,0,0.12)]">
        <div class="flex items-center justify-between border-b border-ink-light px-4 py-3">
            <p class="text-sm font-semibold">الإشعارات @if($this->unread)({{ $this->unread }})@endif</p>
            @if ($this->unread)
                <button type="button" wire:click="markAllRead" class="link text-xs">علّم الكل كمقروء</button>
            @endif
        </div>
        <ul class="max-h-96 overflow-y-auto">
            @forelse ($this->items as $note)
                <li wire:key="n-{{ $note->id }}">
                    <button type="button" wire:click="open({{ $note->id }})" @class(['flex w-full items-start gap-3 px-4 py-3 text-right transition hover:bg-ink-light/60', 'bg-brand-light/60' => ! $note->read_at])>
                        <span @class(['mt-1.5 size-2 shrink-0 rounded-full', 'bg-brand' => ! $note->read_at, 'bg-transparent' => $note->read_at])></span>
                        <span class="min-w-0">
                            <span class="block text-sm leading-relaxed text-ink">{{ $note->title }}</span>
                            <span class="mt-0.5 block text-xs text-ink-muted">{{ $note->created_at->diffForHumans() }}</span>
                        </span>
                    </button>
                </li>
            @empty
                <li class="px-4 py-8 text-center text-sm text-ink-soft">لا توجد إشعارات حاليًا</li>
            @endforelse
        </ul>
        <a href="{{ route('notifications.index') }}" wire:navigate.hover x-on:click="open = false" class="block border-t border-ink-light px-4 py-3 text-center text-xs font-semibold text-brand-dark hover:bg-ink-light/60">عرض كل الإشعارات</a>
    </div>
</div>
