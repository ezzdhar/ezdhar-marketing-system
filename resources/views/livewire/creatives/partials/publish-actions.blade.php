{{-- Moderator's publish confirmation / Lead's undo. Used inside components with PublishesCreatives. Expects $creative (with client.platforms). --}}
@php
    $platforms = $creative->client->platforms;
    $early = $creative->date->gt(\App\Services\PlanScheduler::today());
@endphp
<div class="rounded-2xl border border-ink-light-active bg-cream/60 p-4 sm:p-5">
    @error('status')<p class="mb-3 rounded-lg bg-danger-light p-3 text-sm text-danger-darker" role="alert">{{ $message }}</p>@enderror

    @error('queue')<p class="mb-3 rounded-lg bg-danger-light p-3 text-sm text-danger-darker" role="alert">{{ $message }}</p>@enderror
    @if ($this->publishLocked())
        <p class="flex items-start gap-2 text-sm text-ink-dark"><x-lucide-lock class="mt-0.5 size-4 shrink-0" /> الكرييتف ده لسه مش عليه الدور. انشر اللي قبله الأول حسب الترتيب في "تاسكاتي".</p>
        <a href="{{ route('tasks.index') }}" wire:navigate.hover class="link mt-2 inline-block text-sm">افتح تاسكاتي</a>
    @elseif ($this->canPublish())
        {{-- "تم النشر" works only once every platform has the link of the published post. --}}
        <div x-data="{
                total: {{ $platforms->count() }},
                filled: 0,
                count() { this.filled = [...this.$root.querySelectorAll('input[data-post-url]')].filter(i => /^https?:\/\/\S+\.\S+/i.test(i.value.trim())).length },
             }"
             x-init="$nextTick(() => count())" x-on:input="count()">
            <p class="mb-1 text-sm font-semibold text-ink">انشره على كل منصات العميل، وحط لينك البوست على كل واحدة</p>
            <p class="mb-3 text-xs text-ink-soft">زرار "تم النشر" بيشتغل لما تحط لينك البوست على كل المنصات. الـ Team Leader بيشوف اللينكات دي ويتأكد.</p>

            @if ($platforms->isEmpty())
                <p class="mb-3 rounded-lg bg-amber-50 p-3 text-sm text-amber-900">العميل ده مالوش منصات متحددة. تقدر تأكد النشر على طول.</p>
            @else
                <ul class="mb-4 space-y-2">
                    @foreach ($platforms as $platform)
                        <li wire:key="pp-{{ $creative->id }}-{{ $platform->id }}" class="rounded-xl bg-white px-3 py-2.5 text-sm">
                            <div class="mb-2 flex items-center justify-between gap-3">
                                <span class="font-semibold text-ink">{{ $platform->name }}</span>
                                @if ($platform->pivot->page_url)
                                    <a href="{{ $platform->pivot->page_url }}" target="_blank" rel="noopener noreferrer" class="link inline-flex items-center gap-1 text-xs">صفحة العميل <x-lucide-external-link class="size-3.5" /></a>
                                @endif
                            </div>
                            <input type="url" data-post-url wire:model="postUrls.{{ $platform->id }}" placeholder="لينك البوست على {{ $platform->name }} https://" aria-label="لينك البوست على {{ $platform->name }}"
                                   @class(['h-10 w-full rounded-lg border px-3 text-xs focus:outline-none focus:ring-2', 'border-danger-dark focus:ring-danger-light-active' => $errors->has('postUrls.'.$platform->id), 'border-ink-light-active focus:border-brand focus:ring-brand-light' => ! $errors->has('postUrls.'.$platform->id)])>
                            @error('postUrls.'.$platform->id)<p class="mt-1 text-xs text-danger-dark">{{ $message }}</p>@enderror
                        </li>
                    @endforeach
                </ul>
            @endif

            @if ($early)
                <p class="mb-3 text-xs text-amber-900">يومه {{ $creative->date->translatedFormat('l j F') }}. أكّد النشر بس لو نشرته بالفعل.</p>
            @endif

            <div class="flex flex-wrap items-center gap-3">
                <x-button wire:click="publishCreative" loading="publishCreative" icon="circle-check-big" x-bind:disabled="filled < total">تم النشر</x-button>
                <span x-show="filled < total" class="text-xs text-ink-soft">حطيت <span x-text="filled"></span> من <span x-text="total"></span> لينكات</span>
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
