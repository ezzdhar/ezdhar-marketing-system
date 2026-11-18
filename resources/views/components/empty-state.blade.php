@props(['icon' => 'inbox', 'title', 'description' => null])
<div {{ $attributes->merge(['class' => 'card flex flex-col items-center justify-center px-6 py-14 text-center']) }}>
    <div class="mb-4 grid size-14 place-items-center rounded-2xl bg-brand-light text-brand-dark">
        <x-dynamic-component :component="'lucide-'.$icon" class="size-7" />
    </div>
    <p class="text-base font-semibold text-ink">{{ $title }}</p>
    @if ($description)<p class="mt-1 max-w-sm text-sm text-ink-soft">{{ $description }}</p>@endif
    @if (! $slot->isEmpty())<div class="mt-5">{{ $slot }}</div>@endif
</div>
