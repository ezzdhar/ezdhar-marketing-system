{{-- Read-only fields of a creative. Expects $creative. --}}
<dl class="space-y-5 text-sm">
    <div>
        <dt class="mb-1 text-xs text-ink-dark">العنوان / الفكرة</dt>
        <dd class="font-semibold text-ink">{{ $creative->title }}</dd>
    </div>
    <div>
        <dt class="mb-1 text-xs text-ink-dark">لينك الديزاين</dt>
        <dd>
            @if ($creative->design_link)
                <a href="{{ $creative->design_link }}" target="_blank" rel="noopener noreferrer" class="inline-flex h-9 items-center gap-1.5 rounded-lg bg-brand px-4 text-sm font-semibold text-white hover:bg-brand-hover">فتح الديزاين <x-lucide-external-link class="size-4" /></a>
            @else
                <span class="text-ink-soft">لسه مفيش</span>
            @endif
            @if ($creative->design_id && $creative->design)
                <p class="mt-1.5 text-xs text-ink-soft">ديزاين {{ $creative->design->type->label() }}{{ $creative->design->designer ? ' من '.$creative->design->designer->name : '' }}، اتوافق عليه قبل كده.</p>
            @endif
        </dd>
    </div>
    <div x-data="{ copied: false }">
        <dt class="mb-1 flex items-center justify-between text-xs text-ink-dark">
            <span>الكابشن</span>
            @if ($creative->caption)
                <button type="button" class="link text-xs" x-on:click="navigator.clipboard.writeText($refs.caption.innerText); copied = true; setTimeout(() => copied = false, 2000)">
                    <span x-show="!copied">نسخ الكابشن</span><span x-show="copied" x-cloak>اتنسخ ✓</span>
                </button>
            @endif
        </dt>
        <dd x-ref="caption" class="whitespace-pre-line rounded-xl bg-ink-light p-3 leading-relaxed">{{ $creative->caption ?: '—' }}</dd>
    </div>
    <div>
        <dt class="mb-1 text-xs text-ink-dark">الـ TOV</dt>
        <dd class="whitespace-pre-line">{{ $creative->tov ?: '—' }}</dd>
    </div>
    @if ($creative->notes)
        <div>
            <dt class="mb-1 text-xs text-ink-dark">ملاحظات</dt>
            <dd class="whitespace-pre-line">{{ $creative->notes }}</dd>
        </div>
    @endif
</dl>
