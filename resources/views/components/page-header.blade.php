@props(['title', 'subtitle' => null])
<div class="mb-6 flex flex-wrap items-center justify-between gap-4">
    <div>
        <h1 class="text-xl font-bold text-ink sm:text-2xl">{{ $title }}</h1>
        @if ($subtitle)<p class="mt-1 text-sm text-ink-soft">{{ $subtitle }}</p>@endif
    </div>
    @if (isset($actions))<div class="flex items-center gap-3">{{ $actions }}</div>@endif
</div>
