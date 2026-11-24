{{-- A content's history (newest first). Expects $events. --}}
@if ($events->isNotEmpty())
    <details class="mt-8 border-t border-ink-light-active pt-5">
        <summary class="cursor-pointer text-sm font-semibold text-ink">السجل ({{ $events->count() }})</summary>
        <ol class="mt-4 space-y-3">
            @foreach ($events as $event)
                <li class="flex gap-3 text-xs" wire:key="tev-{{ $event->id }}">
                    <span @class(['mt-1.5 size-2 shrink-0 rounded-full', 'bg-danger' => $event->type === 'rejected', 'bg-brand' => $event->type !== 'rejected'])></span>
                    <div class="min-w-0">
                        <p class="text-ink"><b>{{ $event->user?->name ?? 'حساب اتمسح' }}</b> {{ $event->label() }}</p>
                        @if ($event->note)<p class="mt-0.5 whitespace-pre-line text-ink-dark">{{ $event->note }}</p>@endif
                        <p class="mt-0.5 text-ink-soft">{{ $event->created_at->timezone(config('app.timezone'))->translatedFormat('j F، g:i a') }}</p>
                    </div>
                </li>
            @endforeach
        </ol>
    </details>
@endif
