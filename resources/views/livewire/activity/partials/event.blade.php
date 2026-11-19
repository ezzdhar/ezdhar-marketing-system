{{-- One history row across creatives. Expects $event (with user, creative.client). --}}
@php
    $c = $event->creative;
    $dot = match ($event->type) {
        'approved' => 'bg-blue-500',
        'rejected', 'unpublished' => 'bg-danger',
        'published' => 'bg-brand',
        'submitted', 'resubmitted', 'edited_after_approval' => 'bg-amber-400',
        default => 'bg-ink-muted',
    };
    $time = $event->created_at->timezone(config('app.timezone'));
@endphp
<li class="flex gap-3 py-3 text-sm" wire:key="ev-{{ $event->id }}">
    <span class="mt-2 size-2 shrink-0 rounded-full {{ $dot }}"></span>
    <div class="min-w-0 flex-1">
        <p class="leading-relaxed text-ink">
            <b>{{ $event->user?->name ?? 'حساب اتمسح' }}</b> {{ $event->label() }}
            @if ($c)
                <a href="{{ route('clients.show', ['client' => $c->client_id, 'month' => $c->date->format('Y-m'), 'creative' => $c->id]) }}" wire:navigate.hover class="font-semibold text-brand-dark hover:underline">"{{ $c->title }}"</a>
                <span class="text-ink-soft">({{ $c->client?->name }})</span>
            @endif
        </p>
        @if ($event->note)<p class="mt-0.5 line-clamp-2 whitespace-pre-line text-xs text-ink-dark">{{ $event->note }}</p>@endif
        <p class="mt-0.5 text-xs text-ink-soft" title="{{ $time->format('Y-m-d H:i') }}">{{ $time->translatedFormat('j F، g:i a') }}</p>
    </div>
</li>
