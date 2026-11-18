{{-- Multi-line field with the label on the border, matching <x-input>. --}}
@props(['label', 'name' => null, 'rows' => 4, 'hint' => null])
@php
    $name ??= $attributes->wire('model')->value();
    $id = 'f-'.str_replace('.', '-', $name ?? uniqid());
    $hasError = $name && $errors->has($name);
@endphp
<div {{ $attributes->only('class')->merge(['class' => 'relative']) }}>
    <label for="{{ $id }}" class="absolute -top-2.5 right-4 z-10 bg-white px-1.5 text-xs {{ $hasError ? 'text-danger-dark' : 'text-ink-dark' }}">{{ $label }}</label>
    <textarea id="{{ $id }}" rows="{{ $rows }}"
        {{ $attributes->except('class')->merge([
            'class' => 'block w-full resize-y rounded-xl border bg-white px-4 py-3.5 text-sm leading-relaxed text-ink placeholder:text-ink-muted transition focus:outline-none focus:ring-4 '
                .($hasError ? 'border-danger-dark focus:ring-danger-light-active' : 'border-ink-light-active focus:border-brand focus:ring-brand-light'),
        ]) }}
        @if($hasError) aria-invalid="true" aria-describedby="{{ $id }}-error" @endif></textarea>
    @if ($hasError)
        <p id="{{ $id }}-error" class="mt-1.5 text-xs text-danger-dark">{{ $errors->first($name) }}</p>
    @elseif ($hint)
        <p class="mt-1.5 text-xs text-ink-soft">{{ $hint }}</p>
    @endif
</div>
