@props(['variant' => 'primary', 'size' => 'md', 'href' => null, 'type' => 'button', 'icon' => null, 'loading' => null])
@php
    $base = 'inline-flex items-center justify-center gap-2 rounded-lg font-semibold transition focus-visible:outline-none focus-visible:ring-4 focus-visible:ring-brand-light-active disabled:cursor-not-allowed disabled:opacity-50 whitespace-nowrap';
    $variants = [
        'primary' => 'bg-brand text-white hover:bg-brand-hover active:bg-brand-active',
        'secondary' => 'border border-brand bg-white text-brand-dark hover:bg-brand-light active:bg-brand-light-active',
        'danger' => 'bg-danger text-white hover:bg-danger-hover active:bg-danger-active',
        'danger-outline' => 'border border-danger-dark bg-white text-danger-dark hover:bg-danger-light',
        'neutral' => 'border border-ink-muted bg-white text-ink-dark-active hover:bg-ink-light',
        'ghost' => 'text-brand-dark hover:bg-brand-light',
    ];
    $sizes = ['sm' => 'h-9 px-3 text-sm', 'md' => 'h-11 px-5 text-sm', 'lg' => 'h-14 px-6 text-base'];
    $classes = $base.' '.($variants[$variant] ?? $variants['primary']).' '.($sizes[$size] ?? $sizes['md']);
@endphp
@if ($href)
    <a href="{{ $href }}" wire:navigate.hover {{ $attributes->merge(['class' => $classes]) }}>
        @if ($icon)<x-dynamic-component :component="'lucide-'.$icon" class="size-5" />@endif
        {{ $slot }}
    </a>
@else
    <button type="{{ $type }}" {{ $attributes->merge(['class' => $classes]) }} @if($loading) wire:loading.attr="disabled" wire:target="{{ $loading }}" @endif>
        @if ($loading)
            <x-lucide-loader-circle class="size-5 animate-spin" wire:loading wire:target="{{ $loading }}" />
        @endif
        @if ($icon)
            <span class="contents" @if($loading) wire:loading.remove wire:target="{{ $loading }}" @endif><x-dynamic-component :component="'lucide-'.$icon" class="size-5" /></span>
        @endif
        {{ $slot }}
    </button>
@endif
