{{-- Moderator's publish confirmation / Lead's undo. Used inside components with PublishesCreatives. Expects $creative (with client.platforms). --}}
@php
    $platforms = $creative->client->platforms;
    $early = $creative->date->gt(\App\Services\PlanScheduler::today());
@endphp
<div class="rounded-2xl border border-ink-light-active bg-cream/60 p-4 sm:p-5">
    @error('status')<p class="mb-3 rounded-lg bg-danger-light p-3 text-sm text-danger-darker" role="alert">{{ $message }}</p>@enderror

    @if ($this->canPublish())
        <div x-data="{ done: [], total: {{ $platforms->count() }} }">
            <p class="mb-1 text-sm font-semibold text-ink">انشره على كل منصات العميل</p>
            <p class="mb-3 text-xs text-ink-soft">علّم على كل منصة بعد ما تنشر عليها، وبعدين أكّد النشر.</p>

            @if ($platforms->isEmpty())
                <p class="mb-3 rounded-lg bg-amber-50 p-3 text-sm text-amber-900">العميل ده مالوش منصات متحددة. تقدر تأكد النشر على طول.</p>
            @else
                <ul class="mb-4 space-y-2">
                    @foreach ($platforms as $platform)
                        <li wire:key="pp-{{ $creative->id }}-{{ $platform->id }}" class="flex items-center justify-between gap-3 rounded-xl bg-white px-3 py-2.5 text-sm">
                            <label class="flex cursor-pointer items-center gap-2.5">
                                <input type="checkbox" value="{{ $platform->id }}" x-model="done" class="size-4 rounded border-ink-muted text-brand focus:ring-brand-light">
                                <span class="font-semibold text-ink">{{ $platform->name }}</span>
                            </label>
                            @if ($platform->pivot->page_url)
                                <a href="{{ $platform->pivot->page_url }}" target="_blank" rel="noopener noreferrer" class="link inline-flex items-center gap-1 text-xs">الصفحة <x-lucide-external-link class="size-3.5" /></a>
                            @else
                                <span class="text-xs text-ink-soft">مفيش لينك صفحة</span>
                            @endif
                        </li>
                    @endforeach
                </ul>
            @endif

            @if ($early)
                <p class="mb-3 text-xs text-amber-900">يومه {{ $creative->date->translatedFormat('l j F') }}. أكّد النشر بس لو نشرته أو جدولته بالفعل.</p>
            @endif

            <div class="flex flex-wrap items-center gap-3">
                <x-button wire:click="publishCreative" loading="publishCreative" icon="circle-check-big" x-bind:disabled="done.length < total">تم النشر</x-button>
                <span x-show="done.length < total" class="text-xs text-ink-soft"><span x-text="done.length"></span> من <span x-text="total"></span> منصات</span>
            </div>
        </div>
    @elseif ($this->canUnpublish())
        @if (! $unpublishing)
            <p class="mb-1 text-sm font-semibold text-ink">اتنشر</p>
            <p class="mb-3 text-xs text-ink-soft">
                @if ($creative->published_at)
                    {{ $creative->publisher?->name ?? 'المودريتور' }} أكّد النشر {{ $creative->published_at->timezone(config('app.timezone'))->translatedFormat('j F، g:i a') }}.
                @endif
                لو اتأكد غلط، تقدر تلغي النشر ويرجع لقايمة المودريتور.
            </p>
            <x-button variant="danger-outline" size="sm" icon="undo-2" wire:click="$set('unpublishing', true)">إلغاء النشر</x-button>
        @else
            <form wire:submit="unpublishCreative" class="space-y-4" novalidate>
                <x-textarea label="السبب (اختياري)" wire:model="unpublishNote" rows="2" maxlength="2000" hint="بيتسجل في سجل الكرييتف وبيوصل للمودريتور." />
                <div class="flex flex-wrap items-center gap-3">
                    <x-button type="submit" variant="danger" loading="unpublishCreative" icon="undo-2">تأكيد إلغاء النشر</x-button>
                    <button type="button" wire:click="$set('unpublishing', false)" class="link text-sm">رجوع</button>
                </div>
            </form>
        @endif
    @endif
</div>
