{{-- A content's text with a copy button. Expects $content. --}}
<div x-data="{ copied: false }" class="space-y-4 text-sm">
    <div>
        <p class="mb-1 text-xs text-ink-dark">العنوان</p>
        <p class="font-semibold text-ink">{{ $content->title }}</p>
    </div>
    <div>
        <p class="mb-1 flex items-center justify-between text-xs text-ink-dark">
            <span>الكونتنت</span>
            <button type="button" class="link text-xs" x-on:click="navigator.clipboard.writeText($refs.body.innerText); copied = true; setTimeout(() => copied = false, 2000)">
                <span x-show="!copied">نسخ</span><span x-show="copied" x-cloak>اتنسخ ✓</span>
            </button>
        </p>
        <p x-ref="body" class="whitespace-pre-line rounded-xl bg-ink-light p-3 leading-relaxed">{{ $content->body }}</p>
    </div>
    @if ($content->notes)
        <div>
            <p class="mb-1 text-xs text-ink-dark">ملاحظات للديزاينر</p>
            <p class="whitespace-pre-line">{{ $content->notes }}</p>
        </div>
    @endif
</div>
