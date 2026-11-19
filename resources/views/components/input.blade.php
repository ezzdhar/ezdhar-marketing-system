{{-- Outlined field with the label sitting on the border, as in the Figma forms. --}}
@props(['label', 'name' => null, 'type' => 'text', 'surface' => 'bg-white', 'hint' => null, 'icon' => null])
@php
    $name ??= $attributes->wire('model')->value();
    $id = 'f-'.str_replace('.', '-', $name ?? uniqid());
    $hasError = $name && $errors->has($name);
@endphp
<div {{ $attributes->only('class')->merge(['class' => 'relative']) }} @if($type === 'password') x-data="{ show: false }" @endif>
    <label for="{{ $id }}" class="absolute -top-2.5 right-4 z-10 px-1.5 text-xs {{ $surface }} {{ $hasError ? 'text-danger-dark' : 'text-ink-dark' }}">{{ $label }}</label>
    <input id="{{ $id }}"
        @if($type === 'password') type="password" :type="show ? 'text' : 'password'" @else type="{{ $type }}" @endif
        {{ $attributes->except('class')->merge([
            'class' => 'block h-14 w-full rounded-xl border px-4 text-sm text-ink placeholder:text-ink-muted transition focus:outline-none focus:ring-4 '
                .$surface.' '
                .($hasError ? 'border-danger-dark focus:ring-danger-light-active' : 'border-ink-light-active focus:border-brand focus:ring-brand-light'),
        ]) }}
        @if($type === 'password') style="padding-left: 3rem" @endif
        @if($hasError) aria-invalid="true" aria-describedby="{{ $id }}-error" @endif>
    @if ($type === 'password')
        <button type="button" x-on:click="show = !show" class="absolute left-3 top-4 text-ink-dark hover:text-ink" :aria-label="show ? 'إخفاء كلمة المرور' : 'إظهار كلمة المرور'">
            <x-lucide-eye class="size-5" x-show="!show" />
            <x-lucide-eye-off class="size-5" x-show="show" x-cloak />
        </button>
    @endif
    @if ($hasError)
        <p id="{{ $id }}-error" class="mt-1.5 text-xs text-danger-dark">{{ $errors->first($name) }}</p>
    @elseif ($hint)
        <p class="mt-1.5 text-xs text-ink-soft">{{ $hint }}</p>
    @endif
</div>
