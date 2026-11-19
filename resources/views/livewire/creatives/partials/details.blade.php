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
                <p class="mt-1.5 text-xs text-ink-soft">{{ $creative->design->type->label() }}{{ $creative->design->designer ? ' من '.$creative->design->designer->name : '' }}</p>
            @endif
        </dd>
    </div>
    @if ($creative->status === \App\Enums\CreativeStatus::Published && ($posts = $creative->posts()->with('platform:id,name')->get())->isNotEmpty())
        <div>
            <dt class="mb-1 text-xs text-ink-dark">لينكات البوست بعد النشر</dt>
            <dd class="space-y-1.5 rounded-xl border border-brand-light-active bg-brand-light/40 p-3">
                @foreach ($posts as $post)
                    <div class="flex items-center justify-between gap-3">
                        <span class="shrink-0 font-semibold text-ink">{{ $post->platform?->name }}</span>
                        <a href="{{ $post->url }}" target="_blank" rel="noopener noreferrer" class="link ltr min-w-0 truncate text-xs" title="{{ $post->url }}">{{ $post->url }}</a>
                    </div>
                @endforeach
            </dd>
        </div>
    @endif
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
    @if ($creative->content && ($refs = $creative->content->referenceList()))
        <div>
            <dt class="mb-1 text-xs text-ink-dark">الريفرنسات</dt>
            <dd class="space-y-1">
                @foreach ($refs as $ref)
                    <a href="{{ $ref }}" target="_blank" rel="noopener noreferrer" class="link ltr flex max-w-full items-center gap-1 truncate text-xs"><x-lucide-link class="size-3.5 shrink-0" /> <span class="truncate">{{ $ref }}</span></a>
                @endforeach
            </dd>
        </div>
    @endif
    @if ($creative->notes)
        <div>
            <dt class="mb-1 text-xs text-ink-dark">ملاحظات</dt>
            <dd class="whitespace-pre-line">{{ $creative->notes }}</dd>
        </div>
    @endif
</dl>
