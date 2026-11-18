@php
    use App\Enums\CreativeStatus as S;
    $c = $this->creative;
    $status = $c?->status;
@endphp
<div>
<x-modal wire:model="show" :title="! $show ? null : ($c ? ($editable ? 'تعديل الكرييتف' : 'تفاصيل الكرييتف') : ($slotId ? 'كرييتف جديد' : 'كرييتف إضافي'))" maxWidth="max-w-2xl">
    @if ($show)
        {{-- Context --}}
        <div class="mb-6 flex flex-wrap items-center gap-2 text-sm">
            <span class="inline-flex items-center gap-1.5 font-semibold text-ink"><x-lucide-calendar class="size-4 text-ink-dark" /> {{ \Carbon\CarbonImmutable::parse($date ?: now())->translatedFormat('l j F Y') }}</span>
            <span class="text-ink-muted">·</span>
            @if ($slotId)
                <span class="chip"><x-lucide-calendar-check class="me-1 size-3.5" /> بوست الخطة</span>
            @else
                <span class="chip bg-cream"><x-lucide-sparkles class="me-1 size-3.5" /> إضافي — مش بيتحسب في الخطة</span>
            @endif
            @if ($c)<x-creative-status :creative="$c" />@endif
        </div>

        @if ($status === S::NeedsEdits && $c->rejection_reason)
            <div class="mb-6 rounded-xl bg-danger-light p-4 text-sm text-danger-darker" role="alert">
                <p class="mb-1 font-semibold">الـ Team Leader طلب تعديل:</p>
                <p class="whitespace-pre-line">{{ $c->rejection_reason }}</p>
            </div>
        @endif
        @if ($editable && $status === S::Approved)
            <p class="mb-6 rounded-xl bg-amber-50 p-3 text-sm text-amber-900">الكرييتف ده اتوافق عليه. لو عدّلت فيه هيرجع للموافقة تاني، ويتشال من قايمة النشر عند المودريتور لحد ما يتوافق عليه.</p>
        @elseif ($editable && $status === S::AwaitingApproval)
            <p class="mb-6 rounded-xl bg-blue-50 p-3 text-sm text-blue-900">مستني موافقة الـ Team Leader. تقدر تعدّل فيه لحد ما يتوافق عليه.</p>
        @endif

        @if ($editable)
            <form wire:submit="save" class="space-y-6" novalidate>
                <x-input label="العنوان / الفكرة" wire:model="title" maxlength="150" />
                @if (! $slotId)
                    <x-input label="اليوم" type="date" wire:model="date" />
                @endif
                <x-input label="لينك الديزاين" type="url" wire:model="design_link" placeholder="https://" hint="مطلوب قبل الإرسال للموافقة." />
                <x-textarea label="الكابشن" wire:model="caption" rows="5" />
                <x-textarea label="الـ TOV" wire:model="tov" rows="2" hint="الافتراضي بتاع العميل، وتقدر تغيّره للكرييتف ده." />
                <x-textarea label="ملاحظات" wire:model="notes" rows="2" />
                @error('status')<p class="text-sm text-danger-dark">{{ $message }}</p>@enderror

                <div class="flex flex-wrap items-center gap-3">
                    @if (! $c || $c->hasStatus(S::Draft, S::NeedsEdits))
                        <x-button wire:click="submit" loading="submit" icon="send">{{ $status === S::NeedsEdits ? 'إرسال للموافقة تاني' : 'إرسال للموافقة' }}</x-button>
                        <x-button type="submit" variant="secondary" loading="save">{{ $status === S::NeedsEdits ? 'حفظ' : 'حفظ كمسودة' }}</x-button>
                    @elseif ($status === S::Approved)
                        <x-button type="submit" loading="save" icon="rotate-ccw">حفظ وإرجاع للموافقة</x-button>
                    @else
                        <x-button type="submit" loading="save">حفظ التعديلات</x-button>
                    @endif
                    <x-button variant="neutral" x-on:click="open = false">إلغاء</x-button>
                    @if ($canDelete)
                        <button type="button" wire:click="$set('confirmDelete', true)" class="ms-auto inline-flex items-center gap-1.5 rounded-lg px-3 py-2 text-sm text-danger-dark hover:bg-danger-light">
                            <x-lucide-trash-2 class="size-4" /> مسح المسودة
                        </button>
                    @endif
                </div>
                @if ($confirmDelete)
                    <div class="flex flex-wrap items-center gap-3 rounded-xl bg-danger-light p-4 text-sm text-danger-darker">
                        <span class="flex-1">متأكد؟ المسودة هتتمسح خالص.</span>
                        <x-button variant="danger" size="sm" wire:click="delete" loading="delete">مسح</x-button>
                        <button type="button" wire:click="$set('confirmDelete', false)" class="link text-sm">لا</button>
                    </div>
                @endif
            </form>
        @else
            <dl class="space-y-5 text-sm">
                <div>
                    <dt class="mb-1 text-xs text-ink-dark">العنوان / الفكرة</dt>
                    <dd class="font-semibold text-ink">{{ $title }}</dd>
                </div>
                <div>
                    <dt class="mb-1 text-xs text-ink-dark">لينك الديزاين</dt>
                    <dd>
                        @if ($design_link)
                            <a href="{{ $design_link }}" target="_blank" rel="noopener noreferrer" class="inline-flex h-9 items-center gap-1.5 rounded-lg bg-brand px-4 text-sm font-semibold text-white hover:bg-brand-hover">فتح الديزاين <x-lucide-external-link class="size-4" /></a>
                        @else
                            <span class="text-ink-soft">لسه مفيش</span>
                        @endif
                    </dd>
                </div>
                <div x-data="{ copied: false }">
                    <dt class="mb-1 flex items-center justify-between text-xs text-ink-dark">
                        <span>الكابشن</span>
                        @if ($caption)
                            <button type="button" class="link text-xs" x-on:click="navigator.clipboard.writeText($refs.caption.innerText); copied = true; setTimeout(() => copied = false, 2000)">
                                <span x-show="!copied">نسخ الكابشن</span><span x-show="copied" x-cloak>اتنسخ ✓</span>
                            </button>
                        @endif
                    </dt>
                    <dd x-ref="caption" class="whitespace-pre-line rounded-xl bg-ink-light p-3 leading-relaxed">{{ $caption ?: '—' }}</dd>
                </div>
                <div>
                    <dt class="mb-1 text-xs text-ink-dark">الـ TOV</dt>
                    <dd class="whitespace-pre-line">{{ $tov ?: '—' }}</dd>
                </div>
                @if ($notes)
                    <div>
                        <dt class="mb-1 text-xs text-ink-dark">ملاحظات</dt>
                        <dd class="whitespace-pre-line">{{ $notes }}</dd>
                    </div>
                @endif
            </dl>
            <div class="mt-6"><x-button variant="neutral" x-on:click="open = false">قفل</x-button></div>
        @endif

        {{-- History --}}
        @if ($c && $c->events->isNotEmpty())
            <details class="mt-8 border-t border-ink-light-active pt-5" @if($status === S::NeedsEdits || ! $editable) open @endif>
                <summary class="cursor-pointer text-sm font-semibold text-ink">السجل ({{ $c->events->count() }})</summary>
                <ol class="mt-4 space-y-3">
                    @foreach ($c->events as $event)
                        <li class="flex gap-3 text-xs" wire:key="ev-{{ $event->id }}">
                            <span class="mt-1.5 size-2 shrink-0 rounded-full bg-brand"></span>
                            <div class="min-w-0">
                                <p class="text-ink"><b>{{ $event->user?->name ?? 'النظام' }}</b> {{ $event->label() }}</p>
                                @if ($event->note)<p class="mt-0.5 whitespace-pre-line text-ink-dark">{{ $event->note }}</p>@endif
                                <p class="mt-0.5 text-ink-soft" title="{{ $event->created_at->timezone(config('app.timezone'))->format('Y-m-d H:i') }}">{{ $event->created_at->timezone(config('app.timezone'))->translatedFormat('j F، g:i a') }}</p>
                            </div>
                        </li>
                    @endforeach
                </ol>
            </details>
        @endif
    @endif
</x-modal>
</div>
