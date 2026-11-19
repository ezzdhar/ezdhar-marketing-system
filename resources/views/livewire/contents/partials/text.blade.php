{{-- A content's text, TOV, references and notes. Expects $content. --}}
<div x-data="{ copied: false }" class="space-y-4 text-sm">
    <div class="flex flex-wrap items-center gap-2 text-xs text-ink-dark">
        <x-lucide-calendar-days class="size-4" />
        <span>{{ $content->slot_id ? 'بوست الخطة' : 'يوم إضافي' }} · <b class="text-ink">{{ $content->date->translatedFormat('l j F') }}</b></span>
    </div>
    @if ($content->brief)
        <div class="rounded-xl bg-cream/70 p-3">
            <p class="mb-1 text-xs font-semibold text-brand-darker">طلب الـ Team Leader{{ $content->requester ? ' ('.$content->requester->name.')' : '' }}</p>
            <p class="whitespace-pre-line">{{ $content->brief }}</p>
        </div>
    @endif
    <div>
        <p class="mb-1 text-xs text-ink-dark">العنوان</p>
        <p class="font-semibold text-ink">{{ $content->title }}</p>
    </div>
    @if (filled($content->body))
        <div>
            <p class="mb-1 flex items-center justify-between text-xs text-ink-dark">
                <span>الكونتنت</span>
                <button type="button" class="link text-xs" x-on:click="navigator.clipboard.writeText($refs.body.innerText); copied = true; setTimeout(() => copied = false, 2000)">
                    <span x-show="!copied">نسخ</span><span x-show="copied" x-cloak>اتنسخ ✓</span>
                </button>
            </p>
            <p x-ref="body" class="whitespace-pre-line rounded-xl bg-ink-light p-3 leading-relaxed">{{ $content->body }}</p>
        </div>
    @endif
    @if ($content->tov)
        <div>
            <p class="mb-1 text-xs text-ink-dark">الـ TOV</p>
            <p class="whitespace-pre-line">{{ $content->tov }}</p>
        </div>
    @endif
    @if ($refs = $content->referenceList())
        <div>
            <p class="mb-1 text-xs text-ink-dark">الريفرنسات</p>
            <ul class="space-y-1">
                @foreach ($refs as $i => $ref)
                    <li><a href="{{ $ref }}" target="_blank" rel="noopener noreferrer" class="link ltr inline-flex max-w-full items-center gap-1 truncate text-xs"><x-lucide-link class="size-3.5 shrink-0" /> <span class="truncate">{{ $ref }}</span></a></li>
                @endforeach
            </ul>
        </div>
    @endif
    @if ($content->notes)
        <div>
            <p class="mb-1 text-xs text-ink-dark">ملاحظات للديزاينر</p>
            <p class="whitespace-pre-line">{{ $content->notes }}</p>
        </div>
    @endif
</div>
