@props(['tone' => 'neutral', 'icon' => null])
@php
    $tones = [
        'success' => 'bg-brand-light text-brand-dark',
        'danger' => 'bg-danger-light text-danger-dark',
        'warning' => 'bg-amber-50 text-amber-800',
        'info' => 'bg-blue-50 text-blue-900',
        'neutral' => 'bg-ink-light text-ink-dark-active',
    ];
@endphp
<span {{ $attributes->merge(['class' => 'inline-flex items-center gap-1.5 rounded-lg px-3 py-1 text-xs font-medium '.($tones[$tone] ?? $tones['neutral'])]) }}>
    @if ($icon)<x-dynamic-component :component="'lucide-'.$icon" class="size-3.5" />@endif
    {{ $slot }}
</span>
