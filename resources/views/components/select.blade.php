@props(['label', 'name' => null, 'surface' => 'bg-white'])
@php
    $name ??= $attributes->wire('model')->value();
    $id = 'f-'.str_replace('.', '-', $name ?? uniqid());
    $hasError = $name && $errors->has($name);
@endphp
<div {{ $attributes->only('class')->merge(['class' => 'relative']) }}>
    <label for="{{ $id }}" class="absolute -top-2.5 right-4 z-10 px-1.5 text-xs {{ $surface }} {{ $hasError ? 'text-danger-dark' : 'text-ink-dark' }}">{{ $label }}</label>
    <select id="{{ $id }}" {{ $attributes->except('class')->merge([
        'class' => 'block h-14 w-full appearance-none rounded-xl border bg-white px-4 text-sm text-ink focus:outline-none focus:ring-4 '
            .($hasError ? 'border-danger-dark focus:ring-danger-light-active' : 'border-ink-light-active focus:border-brand focus:ring-brand-light'),
    ]) }}>
        {{ $slot }}
    </select>
    <x-lucide-chevron-down class="pointer-events-none absolute left-4 top-4.5 size-5 text-ink-dark" />
    @if ($hasError)
        <p class="mt-1.5 text-xs text-danger-dark">{{ $errors->first($name) }}</p>
    @endif
</div>
