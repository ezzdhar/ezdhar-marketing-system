{{-- One content in a calendar day. Expects $content, $showClient, $clickable. --}}
@php([$stageLabel, $stageTone, $stageIcon, $stageClasses] = $content->stageInfo())
@php($open = ($clickable ?? fn () => true)($content))
@php($tag = $open ? 'button' : 'div')
<{{ $tag }} @if ($open) type="button" wire:click="openContent({{ $content->id }})" @endif wire:key="ct-{{ $content->id }}"
    title="{{ $content->title }} — {{ $stageLabel }}"
    @class([
        'flex w-full items-start gap-1.5 rounded-md px-2 py-1.5 text-start text-xs transition',
        $stageClasses,
        'ring-2 ring-danger' => $content->isLate(),
        'ring-2 ring-amber-400' => $content->isAtRisk(),
        'cursor-default' => ! $open,
    ])>
    @if ($content->isExtra())
        <x-lucide-sparkles class="mt-0.5 size-3.5 shrink-0" />
    @else
        <x-dynamic-component :component="'lucide-'.$stageIcon" class="mt-0.5 size-3.5 shrink-0" />
    @endif
    <span class="min-w-0 flex-1">
        @if ($showClient ?? false)<span class="block truncate font-semibold opacity-80">{{ $content->client->name }}</span>@endif
        <span class="line-clamp-2 break-words">{{ $content->title }}</span>
        <span class="mt-0.5 block text-[10px] opacity-75">{{ $stageLabel }}</span>
    </span>
</{{ $tag }}>
